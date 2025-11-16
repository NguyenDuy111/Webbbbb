<?php
// config.php - Cấu hình kết nối database
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Cấu hình database
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'futa_bus');

// Kết nối database
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset("utf8mb4");

    if ($conn->connect_error) {
        throw new Exception("Kết nối thất bại: " . $conn->connect_error);
    }
} catch (Exception $e) {
    die("Lỗi database: " . $e->getMessage());
}

// Hàm helper
function escape_string($string)
{
    global $conn;
    return $conn->real_escape_string($string);
}

function redirect($url)
{
    header("Location: $url");
    exit();
}

function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

function get_user_info()
{
    if (!is_logged_in()) {
        return null;
    }

    global $conn;
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

function format_currency($amount)
{
    return number_format($amount, 0, ',', '.') . 'đ';
}

function format_date($date)
{
    return date('d/m/Y', strtotime($date));
}

function format_time($time)
{
    return date('H:i', strtotime($time));
}

// Tạo bảng database nếu chưa có
function create_database_tables()
{
    global $conn;

    // Bảng users
    $sql_users = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(100) NOT NULL,
        phone VARCHAR(15) UNIQUE NOT NULL,
        email VARCHAR(100),
        password VARCHAR(255) NOT NULL,
        role ENUM('user', 'admin', 'employee') DEFAULT 'user',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    // Bảng routes (tuyến đường)
    $sql_routes = "CREATE TABLE IF NOT EXISTS routes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        from_city VARCHAR(100) NOT NULL,
        to_city VARCHAR(100) NOT NULL,
        distance INT NOT NULL,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    // Bảng schedules (lịch trình)
    $sql_schedules = "CREATE TABLE IF NOT EXISTS schedules (
        id INT AUTO_INCREMENT PRIMARY KEY,
        route_id INT NOT NULL,
        bus_number VARCHAR(20) NOT NULL,
        departure_time DATETIME NOT NULL,
        arrival_time DATETIME NOT NULL,
        price INT NOT NULL,
        bus_type ENUM('standard', 'vip', 'limousine') DEFAULT 'standard',
        total_seats INT NOT NULL DEFAULT 40,
        available_seats INT NOT NULL DEFAULT 40,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    // Bảng bookings (đặt vé)
    $sql_bookings = "CREATE TABLE IF NOT EXISTS bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        schedule_id INT NOT NULL,
        booking_date DATE NOT NULL,
        num_tickets INT NOT NULL,
        total_price DECIMAL(10,2) NOT NULL,
        passenger_name VARCHAR(100) NOT NULL,
        passenger_phone VARCHAR(15) NOT NULL,
        seat_numbers VARCHAR(255),
        status ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'pending',
        
        -- ===============================================
        -- <<< CẬP NHẬT: THÊM 'refund_completed'
        -- ===============================================
        payment_status ENUM('unpaid', 'paid', 'refunded', 'refund_completed') DEFAULT 'unpaid', 
        
        payment_method VARCHAR(50) NULL,
        payment_proof VARCHAR(255) NULL, 
        booking_code VARCHAR(25) UNIQUE NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    // Thực thi các câu lệnh tạo bảng
    $conn->query($sql_users);
    $conn->query($sql_routes);
    $conn->query($sql_schedules);
    $conn->query($sql_bookings);
}

// Khởi tạo database
create_database_tables();

// (Code insert_sample_data giữ nguyên)
function insert_sample_data()
{
    global $conn;
    $result = $conn->query("SELECT COUNT(*) as count FROM routes");
    $row = $result->fetch_assoc();
    if ($row['count'] == 0) {
        // ... (code thêm dữ liệu mẫu của bạn) ...
    }
}
insert_sample_data();
