<?php
// Nhúng file cấu hình. Giả định các hàm tiện ích và kết nối DB nằm ở đây.
require_once 'config.php';

// Lưu ý: Đã xóa định nghĩa hàm get_user_info() giả định
// vì nó có thể gây lỗi "Cannot redeclare" nếu đã được định nghĩa trong config.php
// Đảm bảo rằng hàm is_logged_in() và get_user_info() đã được định nghĩa
// MỘT LẦN DUY NHẤT trong config.php hoặc utilities.php

// Hàm giả định cho mục đích hiển thị cấu trúc trang nếu chưa có trong config.php
// NẾU CÓ LỖI TƯƠNG TỰ LỖI TRƯỚC, HÃY XÓA ĐOẠN NÀY
if (!function_exists('is_logged_in')) {
    function is_logged_in() {
        // Đây là hàm giả lập, thay thế bằng logic kiểm tra session thực tế
        return false; 
    }
}

if (!function_exists('get_user_info')) {
    function get_user_info() {
        // Đây là hàm giả lập, thay thế bằng logic lấy thông tin người dùng thực tế
        return ['full_name' => 'Khách hàng'];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giới Thiệu - EoVi Bus Lines</title>
    <link rel="stylesheet" href="./css/index.css?v=1.0"> 
    <style>
        /* CSS cho trang Giới Thiệu (Giữ nguyên) */
        .introduction-section {
            padding: 40px 15%;
            text-align: left;
            background-color: #f8f8f8;
            min-height: 50vh; /* Giúp nội dung không quá ngắn */
        }
        .introduction-section h1 {
            color: #004d99;
            margin-bottom: 20px;
            text-align: center;
        }
        .introduction-section h3 {
            color: #007bff;
            border-bottom: 2px solid #007bff;
            padding-bottom: 5px;
            margin-top: 30px;
        }
        .introduction-section p {
            line-height: 1.6;
            margin-bottom: 15px;
        }
        .introduction-section ul {
            list-style-type: disc;
            margin-left: 40px;
            margin-bottom: 15px;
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
                <li><a href="gioi-thieu.php" class="active">GIỚI THIỆU</a></li> 
                <li><a href="#">LIÊN HỆ</a></li>
            </ul>
        </nav>
    </header>

    <main class="introduction-section">
        <h1>Giới Thiệu Về EoVi Bus Lines</h1>
        
        <p><strong>Công ty Cổ phần Xe Khách Lộc Vĩnh (EoVi Bus Lines)</strong> tự hào là một trong những đơn vị vận tải hành khách hàng đầu tại Việt Nam, với hơn **24 năm kinh nghiệm** hoạt động trong ngành. Chúng tôi cam kết mang đến những chuyến đi an toàn, tiện nghi và đáng nhớ cho mọi hành khách.</p>
        
        <h3>Tầm Nhìn & Sứ Mệnh</h3>
        
        * **Tầm nhìn:** Trở thành thương hiệu xe khách được yêu thích nhất, dẫn đầu về chất lượng dịch vụ và đổi mới công nghệ trong lĩnh vực vận tải hành khách đường dài tại Việt Nam.
        * **Sứ mệnh:** Cung cấp các giải pháp di chuyển **an toàn, đúng giờ, và thoải mái**, góp phần kết nối mọi miền đất nước và nâng cao chất lượng cuộc sống.

        <h3>Đội Ngũ Và Cơ Sở Vật Chất</h3>
        <p>Chúng tôi sở hữu đội xe **hiện đại, đa dạng** về chủng loại, từ xe giường nằm cao cấp, xe Limousine sang trọng, đến các dòng xe ghế ngồi tiêu chuẩn. Tất cả phương tiện đều được bảo dưỡng định kỳ theo tiêu chuẩn nghiêm ngặt. Đội ngũ lái xe và nhân viên phục vụ của chúng tôi được đào tạo bài bản, chuyên nghiệp, luôn tận tâm và thân thiện.</p>

        <h3>Giá Trị Cốt Lõi</h3>
        <ul>
            <li>**An toàn là trên hết:** Đặt sự an toàn của hành khách và phương tiện lên ưu tiên hàng đầu.</li>
            <li>**Chất lượng dịch vụ:** Luôn vượt qua mong đợi của khách hàng bằng dịch vụ chu đáo và tận tâm.</li>
            <li>**Đổi mới:** Không ngừng cải tiến, ứng dụng công nghệ để nâng cao hiệu quả và trải nghiệm.</li>
        </ul>
        
        <p>Cảm ơn quý khách đã tin tưởng và đồng hành cùng EoVi Bus Lines!</p>
    </main>
    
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
                <a href="#">Liên hệ</a>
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
        // Hàm đăng xuất (Giữ nguyên)
        async function logout() {
            if (!confirm('Bạn có chắc muốn đăng xuất?')) return;

            const formData = new FormData();
            formData.append('action', 'logout');

            // Giả sử bạn có file auth.php
            const response = await fetch('auth.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.success) {
                window.location.reload();
            }
        }
    </script>
</body>
</html>