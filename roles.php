<?php

/**
 * ROLES.PHP - Hệ thống phân quyền Futa Bus / EoVi Bus Lines
 *
 * Các role trong hệ thống:
 * - admin: Quản trị viên - Toàn quyền
 * - customer: Khách hàng - Đặt vé, xem lịch sử
 * - employee: Nhân viên - Quản lý vé, lịch trình
 */

// Load config nếu chưa có
if (!isset($conn)) {
    require_once __DIR__ . '/config.php';
}

/* ===========================
   KIỂM TRA ĐĂNG NHẬP
   =========================== */
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/* ===========================
   LẤY ROLE CỦA USER HIỆN TẠI
   =========================== */
function getCurrentRole()
{
    if (!isLoggedIn()) {
        return 'customer';
    }

    global $conn;
    $user_id = $_SESSION['user_id'];

    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    // Trường hợp rỗng hoặc 'user' => map thành 'customer'
    $role = $user['role'] ?? 'customer';
    if (empty($role) || $role === 'user') {
        $role = 'customer';
    }

    return $role;
}

/* ===========================
   KIỂM TRA ROLE CỤ THỂ
   =========================== */
function hasRole($role)
{
    if (!isLoggedIn()) return false;

    $current_role = getCurrentRole();

    // 'customer' bao gồm: customer / user / rỗng
    if (
        $role === 'customer' &&
        ($current_role === 'customer' || $current_role === 'user' || empty($current_role))
    ) {
        return true;
    }

    return $current_role === $role;
}

/* ===========================
   KIỂM TRA 1 TRONG NHIỀU ROLE
   =========================== */
function hasAnyRole($roles)
{
    if (!isLoggedIn()) return false;

    $current_role = getCurrentRole();

    // Chuẩn hóa trường hợp 'user'
    if ($current_role === 'user') {
        $current_role = 'customer';
    }

    return in_array($current_role, $roles);
}

/* ===========================
   HÀM TIỆN ÍCH
   =========================== */
function isAdmin()
{
    return hasRole('admin');
}
function isCustomer()
{
    return hasRole('customer');
}
function isEmployee()
{
    return hasRole('employee');
}

/* ===========================
   YÊU CẦU ĐĂNG NHẬP
   =========================== */
function requireLogin()
{
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header('Location: ' . getBaseUrl() . 'login.php?error=require_login');
        exit();
    }
}

/* ===========================
   YÊU CẦU ROLE CỤ THỂ
   =========================== */
function requireRole($required_role)
{
    requireLogin();

    $current_role = getCurrentRole();

    // Admin toàn quyền
    if ($current_role === 'admin') return true;

    if (!hasRole($required_role)) {
        showAccessDenied();
    }

    return true;
}

/* ===========================
   YÊU CẦU 1 TRONG CÁC ROLE
   =========================== */
function requireAnyRole($required_roles)
{
    requireLogin();

    if (isAdmin()) return true;

    if (!hasAnyRole($required_roles)) {
        showAccessDenied();
    }
}

/* ===========================
   HIỂN THỊ TRANG ACCESS DENIED
   =========================== */
function showAccessDenied()
{
    http_response_code(403);
?>
    <!DOCTYPE html>
    <html lang="vi">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Không có quyền truy cập - EoVi Bus Lines</title>

        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            }

            .error-container {
                background: white;
                padding: 60px 40px;
                border-radius: 20px;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
                text-align: center;
                max-width: 500px;
            }

            .error-icon {
                font-size: 100px;
                margin-bottom: 30px;
            }

            h1 {
                color: #dc3545;
                font-size: 32px;
                margin-bottom: 15px;
            }

            p {
                color: #666;
                font-size: 16px;
                margin-bottom: 30px;
                line-height: 1.6;
            }

            .btn {
                display: inline-block;
                padding: 14px 30px;
                background: #667eea;
                color: white;
                text-decoration: none;
                border-radius: 8px;
                font-weight: 600;
            }

            .btn:hover {
                background: #5568d3;
            }
        </style>
    </head>

    <body>
        <div class="error-container">
            <div class="error-icon">🚫</div>
            <h1>Không có quyền truy cập</h1>
            <p>Bạn không có quyền truy cập vào trang này.</p>
            <a href="<?= getBaseUrl() ?>index.php" class="btn">🏠 Về trang chủ</a>
        </div>
    </body>

    </html>
<?php
    exit();
}

/* ===========================
   BUILD BASE URL
   =========================== */
function getBaseUrl()
{
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $path = dirname($_SERVER['SCRIPT_NAME']);

    // Xóa /admin hoặc /employee nếu đang trong các folder đó
    $path = str_replace(['/admin', '/employee'], '', $path);

    return $protocol . '://' . $host . rtrim($path, '/') . '/';
}

/* ===========================
   TÊN + ICON + MÀU CỦA ROLE
   =========================== */
function getRoleName($role = null)
{
    if ($role === null) $role = getCurrentRole();

    $role_names = [
        'admin' => 'Quản trị viên',
        'customer' => 'Khách hàng',
        'user' => 'Khách hàng',
        'employee' => 'Nhân viên'
    ];

    return $role_names[$role] ?? 'Khách hàng';
}

function getRoleIcon($role = null)
{
    if ($role === null) $role = getCurrentRole();

    $icons = [
        'admin' => '👑',
        'customer' => '👤',
        'user' => '👤',
        'employee' => '💼'
    ];

    return $icons[$role] ?? '👤';
}

function getRoleColor($role = null)
{
    if ($role === null) $role = getCurrentRole();

    $colors = [
        'admin' => '#dc3545',
        'customer' => '#007bff',
        'user' => '#007bff',
        'employee' => '#28a745'
    ];

    return $colors[$role] ?? '#007bff';
}

/* ===========================
   LINK DASHBOARD THEO ROLE
   =========================== */
function getDashboardUrl($role = null)
{
    if ($role === null) $role = getCurrentRole();

    $dashboards = [
        'admin' => 'admin/admin_dashboard.php',
        'employee' => 'employee/employee_dashboard.php',
        'customer' => 'index.php',
        'user' => 'index.php'
    ];

    return $dashboards[$role] ?? 'index.php';
}
?>