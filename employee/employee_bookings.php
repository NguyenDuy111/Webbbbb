<?php
// employee/employee_bookings.php - Quản lý Đặt vé cho Nhân viên

require_once '../config.php';
require_once '../roles.php';

// YÊU CẦU QUYỀN NHÂN VIÊN (Admin cũng có quyền)
requireRole('employee');

$user = get_user_info();

// XỬ LÝ CÁC ACTION
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $booking_id = intval($_POST['booking_id'] ?? 0);

    if ($booking_id > 0) {
        switch ($action) {

            case 'confirm_booking': // HÀNH ĐỘNG 1: Duyệt vé (Pending -> Confirmed)
                $stmt = $conn->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = ? AND status = 'pending'");
                $stmt->bind_param("i", $booking_id);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    $message = 'Xác nhận vé thành công! (Trạng thái: Đã xác nhận)';
                    $message_type = 'success';
                } else {
                    $message = 'Lỗi! Không thể xác nhận vé.';
                    $message_type = 'error';
                }
                break;

            case 'mark_as_paid': // HÀNH ĐỘNG 2: Nhận tiền (Unpaid -> Paid)
                $stmt = $conn->prepare("UPDATE bookings SET payment_status = 'paid' WHERE id = ? AND payment_status = 'unpaid'");
                $stmt->bind_param("i", $booking_id);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    $message = 'Đánh dấu đã thanh toán thành công!';
                    $message_type = 'success';
                } else {
                    $message = 'Lỗi! Không thể cập nhật (có thể đã được thanh toán).';
                    $message_type = 'error';
                }
                break;

            // ===============================================
            // <<< THÊM MỚI: HÀNH ĐỘNG 3
            // ===============================================
            case 'mark_refund_complete':
                // Đánh dấu đã xử lý hoàn tiền (Refunded -> Refund_Completed)
                $stmt = $conn->prepare("UPDATE bookings SET payment_status = 'refund_completed' WHERE id = ? AND payment_status = 'refunded'");
                $stmt->bind_param("i", $booking_id);
                if ($stmt->execute() && $stmt->affected_rows > 0) {
                    $message = 'Đã xác nhận hoàn tiền xong!';
                    $message_type = 'success';
                } else {
                    $message = 'Lỗi! Không thể cập nhật.';
                    $message_type = 'error';
                }
                break;
            // ===============================================

            case 'cancel_booking':
                $conn->begin_transaction();
                try {
                    $stmt_get = $conn->prepare("SELECT schedule_id, num_tickets, status, payment_status FROM bookings WHERE id = ?");
                    $stmt_get->bind_param("i", $booking_id);
                    $stmt_get->execute();
                    $booking = $stmt_get->get_result()->fetch_assoc();

                    if ($booking && $booking['status'] != 'cancelled') {

                        $new_payment_status = $booking['payment_status'];

                        if ($booking['payment_status'] == 'paid') {
                            $new_payment_status = 'refunded'; // <<<< Sửa thành 'refunded' (Chờ hoàn)
                            $message = 'Hủy vé thành công. VÉ ĐÃ THANH TOÁN, vui lòng hoàn tiền cho khách!';
                            $message_type = 'warning';
                        } else {
                            $message = 'Hủy vé (chưa thanh toán) thành công.';
                            $message_type = 'success';
                        }

                        $stmt_cancel = $conn->prepare("UPDATE bookings SET status = 'cancelled', payment_status = ? WHERE id = ?");
                        $stmt_cancel->bind_param("si", $new_payment_status, $booking_id);
                        $stmt_cancel->execute();

                        if ($booking['status'] == 'pending' || $booking['status'] == 'confirmed') {
                            $stmt_restore = $conn->prepare("UPDATE schedules SET available_seats = available_seats + ? WHERE id = ?");
                            $stmt_restore->bind_param("ii", $booking['num_tickets'], $booking['schedule_id']);
                            $stmt_restore->execute();
                            $message .= " Đã hoàn " . $booking['num_tickets'] . " ghế.";
                        }

                        $conn->commit();
                    } else {
                        $conn->rollback();
                        $message = 'Vé này đã được hủy trước đó hoặc không tồn tại.';
                        $message_type = 'error';
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $message = 'Lỗi giao dịch: ' . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }

    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    $redirect_url = strtok($_SERVER["REQUEST_URI"], '?') . '?' . http_build_query($_GET);
    header("Location: " . $redirect_url);
    exit();
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message'], $_SESSION['message_type']);
}

// LẤY DANH SÁCH ROUTES (CHO BỘ LỌC)
$routes = [];
$routes_result = $conn->query("SELECT id, from_city, to_city FROM routes ORDER BY from_city, to_city");
while ($route = $routes_result->fetch_assoc()) {
    $routes[] = $route;
}

// LẤY DANH SÁCH BOOKINGS
$search = $_GET['search'] ?? '';
$route_filter = intval($_GET['route'] ?? 0);
$status_filter = $_GET['status'] ?? '';
$payment_filter = $_GET['payment'] ?? '';
$date_filter = $_GET['date'] ?? '';

$sql = "SELECT b.*, 
               u.full_name as user_full_name, 
               r.from_city, r.to_city,
               s.departure_time, s.bus_number,
               b.payment_method, b.payment_proof 
        FROM bookings b
        JOIN users u ON b.user_id = u.id
        JOIN schedules s ON b.schedule_id = s.id
        JOIN routes r ON s.route_id = r.id
        WHERE 1=1";

$params = [];
$types = '';

if (!empty($search)) {
    $sql .= " AND (b.booking_code LIKE ? OR b.passenger_phone LIKE ? OR b.passenger_name LIKE ? OR u.full_name LIKE ?)";
    $search_param = '%' . $search . '%';
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= 'ssss';
}
if ($route_filter > 0) {
    $sql .= " AND r.id = ?";
    $params[] = $route_filter;
    $types .= 'i';
}
if (!empty($status_filter) && $status_filter !== 'all') {
    $sql .= " AND b.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}
if (!empty($payment_filter) && $payment_filter !== 'all') {
    $sql .= " AND b.payment_status = ?";
    $params[] = $payment_filter;
    $types .= 's';
}
if (!empty($date_filter)) {
    $sql .= " AND b.booking_date = ?";
    $params[] = $date_filter;
    $types .= 's';
}

$sql .= " ORDER BY b.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$bookings = [];
while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}

// THỐNG KÊ (Bỏ doanh thu)
$stats = [
    'total' => $conn->query("SELECT COUNT(*) as count FROM bookings")->fetch_assoc()['count'],
    'pending' => $conn->query("SELECT COUNT(*) as count FROM bookings WHERE status = 'pending'")->fetch_assoc()['count'],
    'confirmed' => $conn->query("SELECT COUNT(*) as count FROM bookings WHERE status = 'confirmed'")->fetch_assoc()['count']
];

// ===============================================
// <<< CẬP NHẬT: MẢNG HELPER
// ===============================================
$status_labels = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'cancelled' => 'Đã hủy'];
$status_badges = ['pending' => 'badge-warning', 'confirmed' => 'badge-success', 'cancelled' => 'badge-danger'];
$payment_labels = [
    'unpaid' => 'Chưa TT',
    'paid' => 'Đã TT',
    'refunded' => 'Chờ hoàn tiền', // Đổi tên cho rõ
    'refund_completed' => 'Đã hoàn tiền'
];
$payment_badges = [
    'unpaid' => 'badge-warning',
    'paid' => 'badge-success',
    'refunded' => 'badge-warning', // Chờ hoàn tiền (màu cam)
    'refund_completed' => 'badge-danger' // Đã hoàn tiền (màu đỏ)
];
$method_labels = ['counter' => 'Tiền mặt', 'momo' => 'MoMo'];

?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Đặt vé - Nhân viên</title>
    <link rel="stylesheet" href="../css/admin_bookings.css">
    <style>
        .detail-item label {
            color: #777;
            font-size: 13px;
            margin-bottom: 4px;
            text-transform: uppercase;
        }

        .detail-item span {
            font-weight: 600;
            color: #333;
            word-break: break-word;
        }

        .proof-image-container {
            margin-top: 10px;
        }

        .proof-image {
            max-width: 100%;
            height: auto;
            max-height: 400px;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: zoom-in;
            display: block;
        }

        .no-proof {
            font-style: italic;
            color: #999;
        }

        .btn-paid {
            background: #17a2b8;
            color: white;
        }

        .btn-paid:hover {
            background: #138496;
        }

        .btn-confirm {
            background: #28a745;
            color: white;
        }

        .btn-confirm:hover {
            background: #218838;
        }

        /* <<< THÊM CSS: Style cho nút xử lý hoàn tiền */
        .btn-refund {
            background: #ffc107;
            color: #212529;
        }

        .btn-refund:hover {
            background: #e0a800;
        }

        .badge-danger {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-warning {
            background: #fff3cd;
            color: #856404;
        }

        .badge-success {
            background: #d4edda;
            color: #155724;
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="header-left">
            <h1><span>💼</span> NHÂN VIÊN</h1>
            <span class="role-badge">EMPLOYEE</span>
        </div>
        <div class="user-info">
            <span class="user-name">👤 <?= htmlspecialchars($user['full_name']) ?></span>
            <a href="#" onclick="event.preventDefault(); handleLogout();" class="btn-logout">Đăng xuất</a>
        </div>
    </div>

    <div class="container">
        <div class="sidebar">
            <ul class="sidebar-menu">
                <li><a href="./employee_dashboard.php"><span class="menu-icon">📊</span><span>Tổng quan</span></a></li>
                <li><a href="./employee_routes.php"><span class="menu-icon">🛣️</span><span>Quản lý tuyến
                            đường</span></a></li>
                <li><a href="./employee_schedules.php"><span class="menu-icon">🕐</span><span>Quản lý lịch
                            trình</span></a></li>
                <li><a href="./employee_bookings.php" class="active"><span class="menu-icon">🎫</span><span>Quản lý đặt
                            vé</span></a></li>
            </ul>
        </div>

        <div class="main-content">
            <div class="page-header">
                <h1 class="page-title">🎫 Quản lý Đặt vé</h1>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?>"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Tổng số vé</h3>
                    <div class="number"><?= number_format($stats['total']) ?></div>
                </div>
                <div class="stat-card">
                    <h3>Chờ xác nhận</h3>
                    <div class="number"><?= number_format($stats['pending']) ?></div>
                </div>
                <div class="stat-card">
                    <h3>Đã xác nhận</h3>
                    <div class="number"><?= number_format($stats['confirmed']) ?></div>
                </div>
            </div>

            <div class="card">
                <form class="filter-section" method="GET" action="employee_bookings.php">
                    <input type="text" name="search" placeholder="🔍 Tìm mã vé, SĐT, tên..."
                        value="<?= htmlspecialchars($search) ?>">
                    <select name="route">
                        <option value="all">🛣️ Tất cả tuyến</option>
                        <?php foreach ($routes as $r): ?>
                            <option value="<?= $r['id'] ?>" <?= $route_filter == $r['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($r['from_city']) ?> → <?= htmlspecialchars($r['to_city']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status">
                        <option value="all">Vé: Tất cả</option>
                        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Chờ xác nhận
                        </option>
                        <option value="confirmed" <?= $status_filter === 'confirmed' ? 'selected' : '' ?>>Đã xác nhận
                        </option>
                        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Đã hủy
                        </option>
                    </select>
                    <select name="payment">
                        <option value="all">TT: Tất cả</option>
                        <option value="unpaid" <?= $payment_filter === 'unpaid' ? 'selected' : '' ?>>Chưa thanh toán
                        </option>
                        <option value="paid" <?= $payment_filter === 'paid' ? 'selected' : '' ?>>Đã thanh toán</option>
                        <option value="refunded" <?= $payment_filter === 'refunded' ? 'selected' : '' ?>>Chờ hoàn tiền
                        </option>
                        <option value="refund_completed"
                            <?= $payment_filter === 'refund_completed' ? 'selected' : '' ?>>Đã hoàn tiền</option>
                    </select>
                    <input type="date" name="date" title="Lọc theo ngày đi"
                        value="<?= htmlspecialchars($date_filter) ?>">
                    <button type="submit" class="btn-add">Tìm</button>
                </form>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Mã vé</th>
                                <th>Hành khách</th>
                                <th>Tuyến</th>
                                <th>Ngày đi / Giờ đi</th>
                                <th>Ghế</th>
                                <th>Tổng tiền</th>
                                <th>Trạng thái vé</th>
                                <th>Thanh toán</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($bookings)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; padding: 50px;">
                                        <div class="empty-state">
                                            <div class="empty-icon">🎫</div>
                                            <h3>Không tìm thấy vé nào</h3>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($bookings as $b): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($b['booking_code']) ?></strong>
                                        <br><small
                                            style="color: #667eea;"><?= $method_labels[$b['payment_method']] ?? 'N/A' ?></small>
                                    </td>
                                    <td>
                                        <div><?= htmlspecialchars($b['passenger_name']) ?></div>
                                        <small style="color: #777;"><?= htmlspecialchars($b['passenger_phone']) ?></small>
                                    </td>
                                    <td>
                                        <div class="route-info">
                                            <span><?= htmlspecialchars($b['from_city']) ?></span>
                                            <span class="route-arrow">→</span>
                                            <span><?= htmlspecialchars($b['to_city']) ?></span>
                                        </div>
                                        <small style="color: #777;">Xe: <?= htmlspecialchars(@$b['bus_number']) ?></small>
                                    </td>
                                    <td>
                                        <div><?= format_date($b['booking_date']) ?></div>
                                        <small style="color: #777;"><?= format_time($b['departure_time']) ?></small>
                                    </td>
                                    <td>
                                        <strong><?= $b['num_tickets'] ?> vé</strong>
                                        <div style="font-size: 12px; color: #777; max-width: 150px; word-wrap: break-word;">
                                            <?= htmlspecialchars($b['seat_numbers']) ?>
                                        </div>
                                    </td>
                                    <td><strong style="color: #28a745;"><?= format_currency($b['total_price']) ?></strong>
                                    </td>
                                    <td>
                                        <span class="badge <?= $status_badges[$b['status']] ?>">
                                            <?= $status_labels[$b['status']] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= $payment_badges[$b['payment_status']] ?>">
                                            <?= $payment_labels[$b['payment_status']] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-view"
                                            onclick='openDetailModal(<?= htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8') ?>)'>Xem</button>

                                        <?php // 1. Nút "Xác nhận Vé"
                                        if ($b['status'] == 'pending' && $b['payment_method'] == 'momo'): ?>
                                            <button class="btn btn-sm btn-confirm" onclick="confirmBooking(<?= $b['id'] ?>)">
                                                ✅ Xác nhận Vé
                                            </button>
                                        <?php endif; ?>

                                        <?php // 2. Nút "Đã Thanh Toán"
                                        if ($b['payment_status'] == 'unpaid' && $b['status'] != 'cancelled'): ?>
                                            <button class="btn btn-sm btn-paid"
                                                onclick="markAsPaid(<?= $b['id'] ?>, '<?= $b['payment_method'] ?>')">
                                                💰 Đã Thanh Toán
                                            </button>
                                        <?php endif; ?>

                                        <?php // 3. Nút "Hủy vé"
                                        if ($b['status'] != 'cancelled'): ?>
                                            <button class="btn btn-sm btn-cancel"
                                                onclick="cancelBooking(<?= $b['id'] ?>, '<?= $b['payment_status'] ?>')">Hủy
                                                vé</button>
                                        <?php endif; ?>

                                        <?php // 4. Nút "Đã xử lý Hoàn tiền"
                                        if ($b['payment_status'] == 'refunded'): ?>
                                            <button class="btn btn-sm btn-refund" onclick="markRefundComplete(<?= $b['id'] ?>)">
                                                ✅ Đã xử lý HT
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="detailModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Chi tiết Vé #<span id="detail_booking_code"></span></h2>
                <span class="close-modal" onclick="closeDetailModal()">×</span>
            </div>
            <div class="detail-grid">
                <div class="detail-item full-width"><label>Tuyến</label><span id="detail_route"></span></div>
                <div class="detail-item"><label>Ngày đi</label><span id="detail_booking_date"></span></div>
                <div class="detail-item"><label>Giờ khởi hành</label><span id="detail_departure_time"></span></div>
                <div class="detail-item"><label>Hành khách</label><span id="detail_passenger_name"></span></div>
                <div class="detail-item"><label>Số điện thoại</label><span id="detail_passenger_phone"></span></div>
                <div class="detail-item"><label>Số lượng vé</label><span id="detail_num_tickets"></span></div>
                <div class="detail-item"><label>Tổng tiền</label><span id="detail_total_price"></span></div>
                <div class="detail-item full-width"><label>Số ghế</label><span id="detail_seat_numbers"></span></div>
                <div class="detail-item"><label>Trạng thái vé</label><span id="detail_status"></span></div>
                <div class="detail-item"><label>Trạng thái thanh toán</label><span id="detail_payment_status"></span>
                </div>
                <div class="detail-item"><label>Người đặt (TK)</label><span id="detail_user_full_name"></span></div>
                <div class="detail-item"><label>Ngày đặt</label><span id="detail_created_at"></span></div>

                <div class="detail-item full-width" id="proof-container" style="display: none;">
                    <label>Minh chứng thanh toán (MoMo)</label>
                    <div id="proof-content" class="proof-image-container">
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        // --- Helpers cho Actions ---
        function submitAction(action, bookingId) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'employee_bookings.php'; // Gửi về chính nó
            form.innerHTML = `
                <input type="hidden" name="action" value="${action}">
                <input type="hidden" name="booking_id" value="${bookingId}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        function confirmBooking(id) {
            if (confirm(
                    'Bạn có chắc muốn XÁC NHẬN VÉ này? (Chuyển từ "Chờ" sang "Đã xác nhận")\n\nLưu ý: Bạn vẫn cần bấm "Đã Thanh Toán" sau khi vé được xác nhận.'
                )) {
                submitAction('confirm_booking', id);
            }
        }

        function markAsPaid(id, method) {
            let confirmMessage = (method === 'momo') ?
                'Xác nhận bạn đã thấy ảnh MoMo và muốn đánh dấu vé này là ĐÃ THANH TOÁN?' :
                'Xác nhận khách đã thanh toán TIỀN MẶT?';

            if (confirm(confirmMessage)) {
                submitAction('mark_as_paid', id);
            }
        }

        function cancelBooking(id, payment_status) {
            let confirmMessage =
                '!!! CẢNH BÁO !!!\nBạn có chắc muốn HỦY VÉ này?\n\nHành động này sẽ hoàn trả ghế trống về hệ thống.';

            if (payment_status === 'paid') {
                confirmMessage +=
                    '\n\n⚠️ VÉ NÀY ĐÃ THANH TOÁN! \nVé sẽ được chuyển sang trạng thái "Chờ hoàn tiền". Vui lòng xử lý hoàn tiền cho khách.';
            }

            if (confirm(confirmMessage)) {
                submitAction('cancel_booking', id);
            }
        }

        // <<< THÊM MỚI: HÀM XỬ LÝ HOÀN TIỀN
        function markRefundComplete(id) {
            if (confirm('Xác nhận bạn đã CHUYỂN KHOẢN HOÀN TIỀN xong cho khách này?')) {
                submitAction('mark_refund_complete', id);
            }
        }

        // --- Modal Detail ---
        const statusLabels = {
            pending: 'Chờ xác nhận',
            confirmed: 'Đã xác nhận',
            cancelled: 'Đã hủy'
        };
        // <<< CẬP NHẬT: Thêm 'refund_completed'
        const paymentLabels = {
            unpaid: 'Chưa thanh toán',
            paid: 'Đã thanh toán',
            refunded: 'Chờ hoàn tiền',
            refund_completed: 'Đã hoàn tiền'
        };

        function formatCurrencyJS(amount) {
            return new Intl.NumberFormat('vi-VN', {
                style: 'currency',
                currency: 'VND'
            }).format(amount);
        }

        function formatDateJS(dateString) {
            const options = {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            };
            return new Date(dateString).toLocaleDateString('vi-VN', options);
        }

        function formatTimeJS(timeString) {
            const options = {
                hour: '2-digit',
                minute: '2-digit'
            };
            return new Date(timeString).toLocaleTimeString('vi-VN', options);
        }

        function openDetailModal(booking) {
            document.getElementById('detail_booking_code').innerText = booking.booking_code;
            document.getElementById('detail_route').innerText = `${booking.from_city} → ${booking.to_city}`;
            document.getElementById('detail_booking_date').innerText = formatDateJS(booking.booking_date);
            document.getElementById('detail_departure_time').innerText = formatTimeJS(booking.departure_time);
            document.getElementById('detail_passenger_name').innerText = booking.passenger_name;
            document.getElementById('detail_passenger_phone').innerText = booking.passenger_phone;
            document.getElementById('detail_num_tickets').innerText = booking.num_tickets;
            document.getElementById('detail_total_price').innerText = formatCurrencyJS(booking.total_price);
            document.getElementById('detail_seat_numbers').innerText = booking.seat_numbers || '(Chưa chọn)';
            document.getElementById('detail_status').innerText = statusLabels[booking.status] || booking.status;
            document.getElementById('detail_payment_status').innerText = paymentLabels[booking.payment_status] || booking
                .payment_status;
            document.getElementById('detail_user_full_name').innerText = booking.user_full_name;
            document.getElementById('detail_created_at').innerText = new Date(booking.created_at).toLocaleString('vi-VN');

            const proofContainer = document.getElementById('proof-container');
            const proofContent = document.getElementById('proof-content');

            if (booking.payment_proof) {
                const imageUrl = `../${booking.payment_proof}`;
                proofContent.innerHTML =
                    `<a href="${imageUrl}" target="_blank"><img src="${imageUrl}" alt="Ảnh C.Khoản" class="proof-image"></a>`;
                proofContainer.style.display = 'block';
            } else {
                if (booking.payment_method === 'momo') {
                    proofContent.innerHTML = `<span class="no-proof">Khách chưa tải ảnh lên.</span>`;
                } else {
                    proofContent.innerHTML =
                        `<span class"no-proof" style="font-style: italic; color: #999;">Thanh toán tại quầy (Không có ảnh).</span>`;
                }
                proofContainer.style.display = 'block';
            }

            document.getElementById('detailModal').classList.add('show');
        }

        function closeDetailModal() {
            document.getElementById('detailModal').classList.remove('show');
        }

        // --- JS Chung (Giữ nguyên) ---
        window.onclick = function(event) {
            const modal = document.getElementById('detailModal');
            if (event.target === modal) {
                closeDetailModal();
            }
        }
        setTimeout(() => {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            }
        }, 5000);

        async function handleLogout() {
            if (!confirm('Bạn có chắc muốn đăng xuất?')) return;
            const formData = new FormData();
            formData.append('action', 'logout');
            try {
                const response = await fetch('../auth.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    alert('Đăng xuất thành công!');
                    window.location.href = '../login.php';
                } else {
                    alert('Có lỗi xảy ra khi đăng xuất.');
                }
            } catch (error) {
                alert('Lỗi kết nối. Vui lòng thử lại.');
            }
        }
    </script>
</body>

</html>