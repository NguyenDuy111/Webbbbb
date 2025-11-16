<?php
// cancel_ticket.php - Trang tra cứu và hủy vé
require_once 'config.php'; // Đảm bảo file này có $conn, session_start(), is_logged_in(), get_user_info(), format_time(), format_date(), format_currency()

// ===============================================
// KHỞI TẠO BIẾN
// ===============================================
$bookings = [];
$message = '';
$message_type = ''; // 'success', 'error', 'info'
$MAX_CANCELLATION_DAYS_BEFORE = 3; // Số ngày tối thiểu trước giờ khởi hành để có thể hủy

// Lấy thông tin user cho Header
$user_full_name = is_logged_in() ? (get_user_info()['full_name'] ?? '') : '';


// =================================================================
// LOGIC HỦY VÉ (ĐÃ CẬP NHẬT LOGIC HOÀN TIỀN)
// =================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'confirm_cancel') {
    $booking_id = intval($_POST['booking_id'] ?? 0);
    $schedule_id = intval($_POST['schedule_id'] ?? 0);

    // Lấy lại thông tin tra cứu ban đầu để refresh trang
    $original_search_query = $_POST['original_search_query'] ?? '';

    if ($booking_id > 0 && $schedule_id > 0) {

        // BẮT ĐẦU TRANSACTION ĐỂ ĐẢM BẢO DỮ LIỆU
        $conn->begin_transaction();

        try {
            // 1. LẤY SỐ VÉ, TRẠNG THÁI VÉ, TRẠNG THÁI THANH TOÁN
            $stmt_get = $conn->prepare("SELECT num_tickets, status, payment_status FROM bookings WHERE id = ? FOR UPDATE");
            $stmt_get->bind_param("i", $booking_id);
            $stmt_get->execute();
            $result_get = $stmt_get->get_result();

            if ($result_get->num_rows == 0) {
                throw new Exception("Không tìm thấy vé (ID: $booking_id) để hủy.");
            }

            $booking_to_cancel = $result_get->fetch_assoc();
            $num_tickets_to_refund = intval($booking_to_cancel['num_tickets']);
            $current_status = $booking_to_cancel['status'];
            $current_payment_status = $booking_to_cancel['payment_status']; // <<< LẤY TRẠNG THÁI TT

            // 2. Kiểm tra trạng thái vé
            if ($current_status == 'cancelled') {
                throw new Exception("Vé này đã được hủy trước đó rồi.");
            }
            // <<< SỬA: Cho phép hủy cả vé 'pending' (nếu là tiền mặt) và 'confirmed'
            if ($current_status != 'confirmed' && $current_status != 'pending') {
                throw new Exception("Không thể hủy vé với trạng thái '$current_status'.");
            }

            // Kiểm tra điều kiện hủy (ví dụ: vé MoMo pending không cho tự hủy)
            if ($current_status == 'pending' && $booking_to_cancel['payment_method'] != 'counter') {
                throw new Exception("Không thể hủy: Vé đang chờ xác nhận thanh toán (MoMo).");
            }


            if ($num_tickets_to_refund <= 0) {
                $num_tickets_to_refund = 1;
            }

            // 3. XỬ LÝ TRẠNG THÁI THANH TOÁN KHI HỦY
            $new_payment_status = $current_payment_status; // Giữ nguyên

            // Nếu vé ĐÃ THANH TOÁN (paid), thì chuyển thành CHỜ HOÀN TIỀN (refunded)
            if ($current_payment_status == 'paid') {
                $new_payment_status = 'refunded';
                $message = '✅ Hủy vé thành công! Yêu cầu hoàn tiền đã được gửi. Nhân viên sẽ sớm liên hệ với bạn.';
                $message_type = 'success'; // Dùng success (vì khách đã hủy thành công)
            } else {
                // Vé chưa thanh toán (unpaid)
                $message = '✅ Hủy vé (chưa thanh toán) thành công!';
                $message_type = 'success';
            }

            // 4. Cập nhật trạng thái vé -> 'cancelled' VÀ payment_status mới
            $stmt_book = $conn->prepare("UPDATE bookings SET status = 'cancelled', payment_status = ? WHERE id = ?");
            $stmt_book->bind_param("si", $new_payment_status, $booking_id);
            $stmt_book->execute();

            // 5. Cộng lại ĐÚNG SỐ GHẾ
            $stmt_sched = $conn->prepare("UPDATE schedules SET available_seats = available_seats + ? WHERE id = ?");
            $stmt_sched->bind_param("ii", $num_tickets_to_refund, $schedule_id);
            $stmt_sched->execute();

            // 6. Commit transaction
            $conn->commit();
            $message .= ' Đã hoàn trả ' . $num_tickets_to_refund . ' ghế vào hệ thống.';

            // Redirect để cập nhật URL và tránh POST lại
            header("Location: cancel_ticket.php?search_query=" . urlencode($original_search_query) . "&msg=" . urlencode($message) . "&type=" . urlencode($message_type));
            exit();
        } catch (Exception $e) {
            // Có lỗi xảy ra, rollback
            $conn->rollback();
            $message = 'Lỗi! ' . $e->getMessage();
            $message_type = 'error';
        }
    } else {
        $message = 'Thông tin hủy vé không hợp lệ.';
        $message_type = 'error';
    }
}
// Xử lý thông báo sau khi Redirect
if (isset($_GET['msg']) && isset($_GET['type'])) {
    $message = htmlspecialchars(urldecode($_GET['msg']));
    $message_type = htmlspecialchars(urldecode($_GET['type']));
}

// ===============================================
// LOGIC TÌM VÉ
// ===============================================
$search_query = trim($_GET['search_query'] ?? '');

if ($_SERVER['REQUEST_METHOD'] == 'GET' && !empty($search_query)) {

    // ===============================================
    // <<< CẬP NHẬT: Thêm s.bus_number vào SELECT
    // ===============================================
    $sql = "SELECT b.*, 
                   s.departure_time, s.arrival_time, s.id as schedule_id, s.bus_number,
                   r.from_city, r.to_city
           FROM bookings b
           JOIN schedules s ON b.schedule_id = s.id
           JOIN routes r ON s.route_id = r.id
           WHERE 1=1";

    $params = [];
    $types = '';

    // Thêm điều kiện tìm kiếm (Mã vé HOẶC Số điện thoại)
    $sql .= " AND (b.booking_code = ? OR b.passenger_phone = ?)";
    $params[] = $search_query;
    $params[] = $search_query;
    $types .= 'ss';


    // Thêm sắp xếp để vé mới nhất (ID cao nhất) có thể hiện trước
    $sql .= " ORDER BY b.id DESC";

    $stmt = $conn->prepare($sql);

    // Bind tham số linh hoạt
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    // Lấy TẤT CẢ các vé vào mảng $bookings
    $bookings = [];
    while ($row = $result->fetch_assoc()) {
        $bookings[] = $row;
    }

    $stmt->close();

    if (!empty($bookings)) {
        $count = 0;
        // XỬ LÝ LOGIC KIỂM TRA HỦY CHO TỪNG VÉ
        foreach ($bookings as &$booking_item) {

            // Mặc định là không đủ điều kiện
            $booking_item['is_eligible'] = false;
            $booking_item['display_message'] = '';

            $departure_timestamp = strtotime($booking_item['departure_time']);
            $now_timestamp = time();
            $cancellation_deadline = $departure_timestamp - ($MAX_CANCELLATION_DAYS_BEFORE * 86400);

            if ($booking_item['status'] == 'cancelled') {
                $booking_item['display_message'] = 'Thông tin vé: Vé này đã bị hủy trước đó.';
            } else if ($departure_timestamp <= $now_timestamp) {
                $booking_item['display_message'] = 'Không thể hủy: Chuyến xe này đã khởi hành.';
            } else if ($booking_item['status'] == 'pending') {
                // CẬP NHẬT: Cho phép hủy vé pending (nếu là tiền mặt)
                if ($booking_item['payment_method'] == 'counter') {
                    $booking_item['display_message'] = 'Vé giữ chỗ (tiền mặt) chưa thanh toán. Bạn có thể hủy.';
                    $booking_item['is_eligible'] = true; // Cho phép hủy vé tiền mặt
                    $count++;
                } else {
                    $booking_item['display_message'] = 'Không thể hủy: Vé đang chờ xác nhận thanh toán MoMo.';
                }
            } else if ($now_timestamp >= $cancellation_deadline) {
                // Định dạng thời hạn hủy
                $deadline_text = format_time(date('Y-m-d H:i:s', $cancellation_deadline)) . ' ngày ' . format_date(date('Y-m-d H:i:s', $cancellation_deadline));
                $booking_item['display_message'] = 'Không thể hủy: Đã quá hạn hủy vé (Thời hạn: ' . $deadline_text . ' - phải hủy trước ' . $MAX_CANCELLATION_DAYS_BEFORE . ' ngày).';
            } else if ($booking_item['status'] == 'confirmed') {
                $booking_item['display_message'] = 'Vé đủ điều kiện hủy. Bạn sẽ được hoàn lại tiền (nếu áp dụng chính sách).';
                $booking_item['is_eligible'] = true;
                $count++;
            } else {
                $booking_item['display_message'] = 'Không thể hủy vé với trạng thái: ' . $booking_item['status'];
            }
        }
        // Kết thúc vòng lặp foreach, hủy tham chiếu
        unset($booking_item);

        // Chỉ đặt thông báo chung nếu không có thông báo lỗi từ POST/redirect
        if (empty($message)) {
            $message = 'Đã tìm thấy ' . count($bookings) . ' vé theo thông tin tra cứu.';
            $message_type = 'info';
            if ($count > 0) {
                // Nếu có vé đủ điều kiện, highlight thông báo này
                $message_type = 'success';
            }
        }
    } else {
        if (empty($message)) {
            $message = 'Không tìm thấy thông tin vé. Vui lòng kiểm tra lại Mã vé hoặc Số điện thoại.';
            $message_type = 'error';
        }
    }
} else if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['search_query'])) {
    // Trường hợp người dùng bấm tìm mà không nhập gì
    if (empty($message)) {
        $message = 'Vui lòng nhập Mã vé hoặc Số điện thoại để tra cứu.';
        $message_type = 'error';
    }
}
// Lấy danh sách thành phố
if (isset($conn) && $conn) {
    $stmt_cities = $conn->query("SELECT DISTINCT from_city FROM routes UNION SELECT DISTINCT to_city FROM routes ORDER BY from_city");
    $cities = [];
    while ($row = $stmt_cities->fetch_assoc()) {
        $cities[] = $row['from_city'];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tra cứu & Hủy vé - EoVi Bus Lines</title>
    <link rel="stylesheet" href="./css/index.css?v=1.1">

    <style>
        /* CSS cho form tra cứu và kết quả */
        .cancel-section {
            max-width: 900px;
            margin: 40px auto;
            padding: 40px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        }

        .cancel-section h2 {
            text-align: center;
            font-size: 32px;
            margin-bottom: 30px;
            color: #333;
        }

        /* Form tra cứu */
        .cancel-form {
            display: grid;
            grid-template-columns: 1fr 150px;
            gap: 20px;
            align-items: end;
            margin-bottom: 30px;
        }

        /* Responsive cho form trên mobile */
        @media (max-width: 768px) {
            .cancel-form {
                grid-template-columns: 1fr;
            }
        }

        /* Nút "Tìm vé" */
        .btn-find-ticket {
            background: linear-gradient(135deg, #ff6b35, #ff8c5a);
            color: white;
            border: none;
            padding: 14px 20px;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 5px 15px rgba(255, 107, 53, 0.3);
            text-transform: uppercase;
        }

        .btn-find-ticket:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255, 107, 53, 0.4);
        }

        /* Vùng thông báo (Alert) */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 500;
            border: 1px solid transparent;
        }

        .alert.success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }

        .alert.error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }

        .alert.info {
            background-color: #d1ecf1;
            color: #0c5460;
            border-color: #bee5eb;
        }

        .alert.warning {
            background-color: #fff3cd;
            color: #856404;
            border-color: #ffeeba;
        }


        /* Containers cho nhiều vé */
        .ticket-list {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        /* Vùng chi tiết vé */
        .ticket-details {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 25px;
            background: #fdfdfd;
            position: relative;
        }

        .ticket-details h3 {
            font-size: 24px;
            color: #ff6b35;
            margin-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
            padding-bottom: 15px;
        }

        .ticket-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px 30px;
            font-size: 16px;
        }

        .ticket-info div {
            line-height: 1.6;
        }

        .ticket-info div strong {
            display: block;
            color: #555;
            font-size: 14px;
            margin-bottom: 2px;
        }

        /* CSS cho Trạng thái */
        .status-badge {
            font-weight: bold;
            padding: 4px 8px;
            border-radius: 4px;
            display: inline-block;
            font-size: 0.9em;
        }

        .status-confirmed {
            background-color: #e6ffe0;
            color: #28a745;
        }

        .status-cancelled {
            background-color: #ffe6e6;
            color: #dc3545;
        }

        .status-pending {
            background-color: #fff8e1;
            color: #ffc107;
        }

        /* Nút Hủy vé (màu đỏ) */
        .btn-cancel-confirm {
            background: #dc3545;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 25px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 25px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .btn-cancel-confirm:hover {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
    </style>
</head>

<body>
    <header class="header">
        <div class="header-top">
            <div class="left">
                <span class="flag">🇻🇳</span> VI
                <button class="app-btn">📱 Tải ứng dụng</button>
            </div>
            <div class="right" id="auth-section">
                <?php if (is_logged_in()): ?>
                    <div class="user-info">
                        <a href="profile.php" class="profile-link">
                            👤 <?php echo htmlspecialchars($user_full_name); ?>
                        </a>
                        <button class="logout-btn" onclick="logout()">Đăng xuất</button>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="login-btn">Đăng nhập / Đăng ký</a>
                <?php endif; ?>
            </div>
        </div>

        <nav class="navbar">
            <div class="logo">🚍 EoVi Bus Lines</div>
            <ul class="nav-links">
                <li><a href="index.php">TRANG CHỦ</a></li>
                <li><a href="lichtrinh.php">LỊCH TRÌNH</a></li>
                <li><a href="cancel_ticket.php" class="active">TRA CỨU VÉ</a></li>
                <li><a href="gioi-thieu.php">GIỚI THIỆU</a></li>
                <li><a href="#">LIÊN HỆ</a></li>
            </ul>
        </nav>
    </header>

    <section class="cancel-section">
        <h2>Tra cứu & Hủy vé</h2>
        <p style="text-align: center; color: #666; margin-bottom: 30px;">
            Vui lòng nhập mã vé hoặc số điện thoại đã dùng để đặt vé để tra cứu.
        </p>

        <form class="cancel-form" action="cancel_ticket.php" method="GET">
            <div class="form-group">
                <label for="search_query">Mã vé / Số điện thoại</label>
                <input type="text" id="search_query" name="search_query"
                    value="<?php echo htmlspecialchars($search_query); ?>" placeholder="Nhập mã vé hoặc SĐT">
            </div>
            <button type="submit" class="btn-find-ticket">Tìm vé</button>
        </form>

        <?php if ($message): ?>
            <div class="alert <?= $message_type ?>"><?= $message ?></div>
        <?php endif; ?>

        <?php if (!empty($bookings)): ?>
            <div class="ticket-list">
                <?php
                // Lặp qua TẤT CẢ các vé tìm được
                foreach ($bookings as $booking): ?>
                    <div class="ticket-details">
                        <h3>Vé số: #<?= htmlspecialchars($booking['booking_code']) ?></h3>
                        <div class="ticket-info">
                            <div>
                                <strong>Khách hàng</strong>
                                <?= htmlspecialchars($booking['passenger_name']) ?>
                            </div>
                            <div>
                                <strong>Số điện thoại</strong>
                                <?= htmlspecialchars($booking['passenger_phone']) ?>
                            </div>
                            <div>
                                <strong>Tuyến đường</strong>
                                <?= htmlspecialchars($booking['from_city']) ?> &rarr;
                                <?= htmlspecialchars($booking['to_city']) ?>
                            </div>
                            <div>
                                <strong>Ghế ngồi</strong>
                                <?= htmlspecialchars($booking['seat_numbers']) ?> (Tổng:
                                <?= htmlspecialchars($booking['num_tickets']) ?> ghế)
                            </div>
                            <div>
                                <strong>Giờ khởi hành</strong>
                                <?= format_time($booking['departure_time']) ?> - <?= format_date($booking['departure_time']) ?>
                            </div>
                            <div>
                                <strong>Giờ đến (dự kiến)</strong>
                                <?= format_time($booking['arrival_time']) ?> - <?= format_date($booking['arrival_time']) ?>
                            </div>

                            <div>
                                <strong>Biển số xe</strong>
                                <?= htmlspecialchars($booking['bus_number']) ?>
                            </div>

                            <div>
                                <strong>Giá vé</strong>
                                <span class="price"
                                    style="font-size: 1em;"><?= format_currency($booking['total_price']) ?></span>
                            </div>
                            <div>
                                <strong>Trạng thái</strong>
                                <?php
                                $status_text = '';
                                $status_class = '';
                                switch ($booking['status']) {
                                    case 'confirmed':
                                        $status_text = '✅ Đã xác nhận';
                                        $status_class = 'status-confirmed';
                                        break;
                                    case 'cancelled':
                                        $status_text = '❌ Đã hủy';
                                        $status_class = 'status-cancelled';
                                        break;
                                    case 'pending':
                                        $status_text = '⏳ Đang chờ TT';
                                        $status_class = 'status-pending';
                                        break;
                                    default:
                                        $status_text = 'Đang chờ';
                                        $status_class = 'status-pending';
                                }
                                ?>
                                <span class="status-badge <?= $status_class ?>">
                                    <?= $status_text ?>
                                </span>
                            </div>
                        </div>

                        <?php if (!empty($booking['display_message'])): ?>
                            <hr style="border: 0; border-top: 1px solid #eee; margin: 25px 0 15px 0;">
                            <p style="color: <?= $booking['is_eligible'] ? '#155724' : '#721c24'; ?>; font-weight: 500;">
                                ℹ️ **<?= htmlspecialchars($booking['display_message']) ?>**
                            </p>
                        <?php endif; ?>

                        <?php if ($booking['is_eligible']): // Chỉ hiển thị nút khi đủ điều kiện 
                        ?>
                            <form action="cancel_ticket.php" method="POST">

                                <input type="hidden" name="action" value="confirm_cancel">
                                <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                <input type="hidden" name="schedule_id" value="<?= $booking['schedule_id'] ?>">

                                <input type="hidden" name="original_search_query" value="<?= htmlspecialchars($search_query) ?>">

                                <button type="submit" class="btn-cancel-confirm"
                                    onclick="return confirm('Bạn có chắc chắn muốn hủy vé #<?= htmlspecialchars($booking['booking_code']) ?>? Hành động này không thể hoàn tác và sẽ hoàn trả <?= htmlspecialchars($booking['num_tickets']) ?> ghế.');">
                                    ❌ Xác nhận hủy vé này
                                </button>
                            </form>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>

    <footer class="footer">
        <div class="footer-container">
            <div class="footer-column">
                <h3>TRUNG TÂM TỔNG ĐÀI</h3>
                <p class="hotline">1900 9999</p>
                <p><strong>CÔNG TY CỔ PHẦN XE KHÁCH LỘC VĨNH</strong></p>
                <p>Địa chỉ: đường 3/2, TP Cần Thơ</p>
                <p>Email: hotro@EoVi.vn</p>
            </div>
            <div class="footer-column">
                <h3>EoVi Bus Lines</h3>
                <a href="gioi-thieu.php">Về chúng tôi</a>
                <a href="lichtrinh.php">Lịch trình</a>
                <a href="#">Tuyển dụng</a>
                <a href="#">Tin tức</a>
            </div>
            <div class="footer-column">
                <h3>Hỗ trợ</h3>
                <a href="cancel_ticket.php">Tra cứu đặt vé</a>
                <a href="#">Điều khoản</a>
                <a href="#">Câu hỏi thường gặp</a>
                <a href="#">Hướng dẫn đặt vé</a>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© 2025 EoVi Bus Lines - Chất lượng là danh dự</p>
        </div>
    </footer>

    <script>
        // Đăng xuất (Giữ nguyên)
        async function logout() {
            if (!confirm('Bạn có chắc muốn đăng xuất?')) return;
            const formData = new FormData();
            formData.append('action', 'logout');

            const response = await fetch('auth.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.success) {
                // Chuyển về login.php sau khi đăng xuất
                window.location.href = 'login.php';
            }
        }
    </script>
</body>

</html>