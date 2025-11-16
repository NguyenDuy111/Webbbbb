<?php
// 1. Nhúng Config và Bắt đầu Session
require_once 'config.php';

// 2. Kiểm tra Xác thực
if (!is_logged_in()) {
    header("Location: login.php");
    exit;
}

// Lấy ID người dùng và khởi tạo biến trạng thái
$user = get_user_info();
$user_id = $user['id'] ?? null;
$message = $_SESSION['update_status'] ?? '';
unset($_SESSION['update_status']); // Xóa trạng thái sau khi hiển thị

if (!$user_id) {
    header("Location: login.php?error=no_user_id");
    exit;
}

// Khởi tạo mảng dữ liệu người dùng
$profile_info = [
    'full_name' => '',
    'email' => '',
    'phone' => ''
];

// =============================================
// LOGIC XỬ LÝ CẬP NHẬT (POST)
// =============================================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // --- KHỐI 1: XỬ LÝ ĐỔI MẬT KHẨU ---
    if (isset($_POST['current_password'], $_POST['new_password'], $_POST['confirm_new_password'])) {

        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_new_password = $_POST['confirm_new_password'];

        // Validation
        if (empty($current_password) || empty($new_password) || empty($confirm_new_password)) {
            $message = "error|Vui lòng điền đầy đủ tất cả các trường mật khẩu.";
        } elseif ($new_password !== $confirm_new_password) {
            $message = "error|Mật khẩu mới và xác nhận mật khẩu không khớp.";
        } elseif (strlen($new_password) < 6) { // Minimum length check
            $message = "error|Mật khẩu mới phải có ít nhất 6 ký tự.";
        } else {
            try {
                // 1. Lấy mật khẩu cũ (hash) từ DB để xác minh
                $sql_get_hash = "SELECT password FROM users WHERE id = ?";
                $stmt_get_hash = $conn->prepare($sql_get_hash);
                $stmt_get_hash->bind_param("i", $user_id);
                $stmt_get_hash->execute();
                $result_hash = $stmt_get_hash->get_result();
                $user_data = $result_hash->fetch_assoc();
                $stmt_get_hash->close();

                if ($user_data && password_verify($current_password, $user_data['password'])) {
                    // 2. Hash mật khẩu mới
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

                    // 3. Cập nhật mật khẩu mới
                    $sql_update_pass = "UPDATE users SET password = ? WHERE id = ?";
                    $stmt_update_pass = $conn->prepare($sql_update_pass);
                    $stmt_update_pass->bind_param("si", $hashed_password, $user_id);

                    if ($stmt_update_pass->execute()) {
                        $_SESSION['update_status'] = "success|Đổi mật khẩu thành công! Vui lòng sử dụng mật khẩu mới cho lần đăng nhập tiếp theo.";
                        header("Location: edit_profile.php"); // Chuyển hướng để hiển thị thông báo
                        exit;
                    } else {
                        $message = "error|Đổi mật khẩu thất bại. Vui lòng thử lại.";
                    }
                    $stmt_update_pass->close();
                } else {
                    $message = "error|Mật khẩu hiện tại không đúng.";
                }
            } catch (Exception $e) {
                $message = "error|Đã xảy ra lỗi hệ thống khi đổi mật khẩu: " . $e->getMessage();
            }
        }
    }

    // --- KHỐI 2: XỬ LÝ CẬP NHẬT THÔNG TIN CƠ BẢN ---
    elseif (isset($_POST['full_name'], $_POST['email'], $_POST['phone'])) {
        $new_full_name = trim($_POST['full_name'] ?? '');
        $new_phone = trim($_POST['phone'] ?? '');
        $new_email = trim($_POST['email'] ?? '');

        // 1. Kiểm tra dữ liệu hợp lệ
        if (empty($new_full_name) || empty($new_email) || empty($new_phone)) {
            $message = "error|Vui lòng điền đầy đủ Họ tên, Email và Số điện thoại.";
        } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $message = "error|Địa chỉ Email không hợp lệ.";
        } else {
            // 2. Cập nhật vào Cơ sở dữ liệu
            try {
                // Dùng Prepared Statement an toàn
                $sql = "UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssi", $new_full_name, $new_email, $new_phone, $user_id);

                if ($stmt->execute()) {
                    // Cập nhật lại tên trong session nếu thành công
                    $_SESSION['user_info']['full_name'] = $new_full_name;

                    // Lưu thông báo thành công và chuyển hướng về trang profile
                    $_SESSION['update_status'] = "success|Cập nhật thông tin cá nhân thành công!";
                    header("Location: edit_profile.php"); // Chuyển hướng để hiển thị thông báo
                    exit;
                } else {
                    $message = "error|Cập nhật thất bại. Vui lòng thử lại.";
                }
                $stmt->close();
            } catch (Exception $e) {
                $message = "error|Đã xảy ra lỗi hệ thống: " . $e->getMessage();
            }
        }

        // Nếu có lỗi, giữ lại dữ liệu POST để người dùng không phải nhập lại
        $profile_info['full_name'] = $new_full_name;
        $profile_info['email'] = $new_email;
        $profile_info['phone'] = $new_phone;
    }
}
// =============================================
// LOGIC TẢI DỮ LIỆU CŨ (GET)
// =============================================
else {
    $sql = "SELECT full_name, email, phone FROM users WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $current_info = $result->fetch_assoc();
    $stmt->close();

    if ($current_info) {
        $profile_info = $current_info;
    }
}

// Tách thông báo thành loại (error/success) và nội dung
$status_type = '';
$status_content = '';
if (!empty($message)) {
    list($status_type, $status_content) = explode('|', $message, 2);
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cập nhật tài khoản - EoVi Bus Lines</title>
    <link rel="stylesheet" href="./css/index.css?v=1.0">
    <style>
        /* CSS riêng cho trang Edit Profile */
        .edit-profile-section {
            background-color: #f4f7f9;
            padding: 40px 0;
            min-height: 70vh;
        }

        .edit-profile-container {
            max-width: 600px;
            margin: 0 auto 30px auto;
            /* Thêm margin-bottom cho các khối */
            padding: 30px;
            background-color: #fff;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
        }

        .edit-profile-container h2 {
            text-align: center;
            color: #ff5722;
            margin-bottom: 30px;
            border-bottom: 3px solid #ff5722;
            padding-bottom: 15px;
            font-size: 1.8em;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 16px;
        }

        .submit-btn {
            width: 100%;
            padding: 15px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 30px;
            font-size: 1.1em;
            font-weight: bold;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .submit-btn:hover {
            background-color: #0056b3;
        }

        /* Màu cho nút đổi mật khẩu */
        .password-change-card .submit-btn {
            background-color: #ff5722;
        }

        .password-change-card .submit-btn:hover {
            background-color: #e64a19;
        }

        .status-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: bold;
            text-align: center;
        }

        .status-message.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-message.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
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

    <section class="edit-profile-section">

        <?php if (!empty($status_content)): ?>
            <div class="edit-profile-container">
                <div class="status-message <?php echo htmlspecialchars($status_type); ?>">
                    <?php echo htmlspecialchars($status_content); ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- KHỐI 1: CẬP NHẬT THÔNG TIN CÁ NHÂN -->
        <div class="edit-profile-container profile-update-card">
            <h2>CẬP NHẬT THÔNG TIN CÁ NHÂN</h2>

            <form action="edit_profile.php" method="POST">
                <div class="form-group">
                    <label for="full_name">Họ và Tên</label>
                    <input type="text" id="full_name" name="full_name"
                        value="<?php echo htmlspecialchars($profile_info['full_name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email"
                        value="<?php echo htmlspecialchars($profile_info['email']); ?>" required>
                    <small style="color: gray;">Email là tên đăng nhập của bạn.</small>
                </div>

                <div class="form-group">
                    <label for="phone">Số điện thoại</label>
                    <input type="tel" id="phone" name="phone"
                        value="<?php echo htmlspecialchars($profile_info['phone']); ?>" required>
                </div>

                <button type="submit" class="submit-btn">Lưu Cập Nhật</button>
            </form>
        </div>

        <!-- KHỐI 2: ĐỔI MẬT KHẨU -->
        <div class="edit-profile-container password-change-card">
            <h2>ĐỔI MẬT KHẨU</h2>

            <form action="edit_profile.php" method="POST">
                <div class="form-group">
                    <label for="current_password">Mật khẩu hiện tại</label>
                    <input type="password" id="current_password" name="current_password" required>
                </div>

                <div class="form-group">
                    <label for="new_password">Mật khẩu mới (ít nhất 6 ký tự)</label>
                    <input type="password" id="new_password" name="new_password" required>
                </div>

                <div class="form-group">
                    <label for="confirm_new_password">Xác nhận mật khẩu mới</label>
                    <input type="password" id="confirm_new_password" name="confirm_new_password" required>
                </div>

                <button type="submit" class="submit-btn">Đổi Mật Khẩu</button>
            </form>
        </div>

        <center style="margin-top: -10px;">
            <a href="profile.php" style="color: #007bff; font-weight: 600;">&larr; Quay lại trang tài khoản</a>
        </center>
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
            // Không dùng confirm() hoặc alert() trong môi trường này
            if (!window.confirm('Bạn có chắc muốn đăng xuất?')) return;

            const formData = new FormData();
            formData.append('action', 'logout');

            const response = await fetch('auth.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.success) {
                window.location.href = 'index.php';
            } else {
                // Dùng console.error thay vì alert
                console.error('Lỗi đăng xuất. Vui lòng thử lại.');
            }
        }
    </script>
</body>

</html>