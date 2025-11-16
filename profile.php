<?php
// 1. Nhúng Config
// **LƯU Ý QUAN TRỌNG:** config.php PHẢI chứa logic session_start() sau khi kiểm tra.
require_once 'config.php'; 

// 2. Kiểm tra Xác thực
if (!is_logged_in()) {
    // Nếu chưa đăng nhập, chuyển hướng về trang đăng nhập
    header("Location: login.php");
    exit;
}

// 3. Lấy Thông tin Người dùng
$user = get_user_info();
$user_id = $user['id'] ?? null;

if (!$user_id) {
    // Xử lý lỗi nếu không lấy được ID người dùng
    header("Location: login.php?error=no_user_id");
    exit;
}

// 4. Truy vấn Cơ sở dữ liệu (ĐÃ SỬA LỖI: Bỏ cột 'address' không tồn tại)
// Chúng ta chỉ truy vấn các cột có trong bảng users của bạn: full_name, email, phone, created_at (giả sử cột này tồn tại, nếu không, vui lòng bỏ nó đi)
$sql = "SELECT full_name, email, phone, created_at 
        FROM users 
        WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$profile_info = $result->fetch_assoc();
$stmt->close();
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thông tin tài khoản - EoVi Bus Lines</title>
    <link rel="stylesheet" href="./css/index.css?v=1.0"> 
    <style>
        /* CSS riêng cho trang Profile */
        .profile-section {
            background-color: #f4f7f9;
            padding: 40px 0;
            min-height: 70vh; /* Giúp trang profile không quá ngắn */
        }
        .profile-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 30px;
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
        }
        .profile-container h2 {
            text-align: center;
            color: #ff5722; 
            margin-bottom: 30px;
            border-bottom: 3px solid #ff5722;
            padding-bottom: 15px;
            font-size: 1.8em;
        }
        .profile-detail {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding: 10px 15px;
            background-color: #f9f9f9;
            border-radius: 6px;
            border-left: 5px solid #007bff; 
        }
        .profile-detail strong {
            width: 150px;
            font-weight: 600;
            color: #333;
            flex-shrink: 0;
        }
        .profile-detail span {
            flex-grow: 1;
            color: #555;
        }
        .profile-actions {
            text-align: center;
            margin-top: 40px;
            display: flex;
            justify-content: center;
            gap: 20px;
        }
        .profile-actions a {
            padding: 12px 25px;
            background-color: #ffc107;
            color: #333;
            text-decoration: none;
            border-radius: 30px;
            font-weight: bold;
            transition: background-color 0.3s, transform 0.2s;
            display: inline-block;
        }
        .profile-actions a:hover {
            background-color: #e0a800;
            transform: translateY(-2px);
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
                        <a href="profile.php" class="profile-link active">
                            👤 <?php echo htmlspecialchars(get_user_info()['full_name']); ?>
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
                <li><a href="cancel_ticket.php">TRA CỨU VÉ</a></li>
                <li><a href="#">TIN TỨC</a></li>
                <li><a href="#">LIÊN HỆ</a></li>
            </ul>
        </nav>
    </header>

    <section class="profile-section">
        <div class="profile-container">
            <h2>THÔNG TIN TÀI KHOẢN</h2>
            
            <?php if ($profile_info): ?>
                <div class="profile-detail">
                    <strong>Họ và Tên:</strong>
                    <span><?php echo htmlspecialchars($profile_info['full_name']); ?></span>
                </div>
                <div class="profile-detail">
                    <strong>Email:</strong>
                    <span><?php echo htmlspecialchars($profile_info['email']); ?></span>
                </div>
                <div class="profile-detail">
                    <strong>Số điện thoại:</strong>
                    <span><?php echo htmlspecialchars($profile_info['phone'] ?? 'Chưa cập nhật'); ?></span>
                </div>
                <div class="profile-detail">
                    <strong>Ngày tham gia:</strong>
                    <span><?php echo isset($profile_info['created_at']) ? format_date($profile_info['created_at']) : 'N/A'; ?></span>
                </div>

                <div class="profile-actions">
                    <a href="edit_profile.php">Cập nhật thông tin cá nhân</a>
                    <!-- <a href="booking_history.php">🗓️ Xem lịch sử đặt vé</a> -->
                </div>
            <?php else: ?>
                <p style="text-align: center; color: red; font-weight: bold;">Không tìm thấy thông tin người dùng. Vui lòng thử đăng nhập lại.</p>
            <?php endif; ?>
        </div>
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
                <a href="#">Về chúng tôi</a>
                <a href="lichtrinh.php">Lịch trình</a>
                <a href="#">Tuyển dụng</a>
                <a href="#">Tin tức</a>
            </div>
            <div class="footer-column">
                <h3>Hỗ trợ</h3>
                <a href="#">Tra cứu đặt vé</a>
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
        // Hàm logout cần có để nút đăng xuất hoạt động
        async function logout() {
            if (!confirm('Bạn có chắc muốn đăng xuất?')) return;

            const formData = new FormData();
            formData.append('action', 'logout');

            // Gửi yêu cầu POST đến auth.php để xử lý đăng xuất
            const response = await fetch('auth.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.success) {
                window.location.href = 'index.php'; 
            } else {
                 alert('Lỗi đăng xuất. Vui lòng thử lại.');
            }
        }
    </script>
</body>

</html>