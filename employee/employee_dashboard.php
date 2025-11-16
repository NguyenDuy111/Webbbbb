<?php
// employee_dashboard.php - Trang quản lý cho nhân viên
require_once '../config.php';
require_once '../roles.php';

// YÊU CẦU QUYỀN EMPLOYEE (Admin cũng sẽ có quyền)
requireRole('employee');

$user = get_user_info(); // Giả sử hàm này tồn tại trong config.php

// Lấy thống kê cho nhân viên
$stats = [
    'total_bookings_today' => 0,
    'total_pending_bookings' => 0,
    'total_schedules_today' => 0,
    'total_active_schedules' => 0
];

// Đặt vé hôm nay
$result = $conn->query("SELECT COUNT(*) as count FROM bookings WHERE DATE(created_at) = CURDATE() AND status != 'cancelled'");
$stats['total_bookings_today'] = $result->fetch_assoc()['count'];

// Vé đang chờ xử lý
$result = $conn->query("SELECT COUNT(*) as count FROM bookings WHERE status = 'pending'");
$stats['total_pending_bookings'] = $result->fetch_assoc()['count'];

// Lịch trình chạy hôm nay
$today = date('Y-m-d');
$result = $conn->query("SELECT COUNT(*) as count FROM schedules WHERE DATE(departure_time) = '$today' AND status = 'active'");
$stats['total_schedules_today'] = $result->fetch_assoc()['count'];

// Tổng lịch trình đang hoạt động
$result = $conn->query("SELECT COUNT(*) as count FROM schedules WHERE status = 'active'");
$stats['total_active_schedules'] = $result->fetch_assoc()['count'];

// Lấy danh sách booking gần đây (Nghiệp vụ chính của nhân viên)
$recent_bookings = [];
$result = $conn->query("
    SELECT b.*, u.full_name, u.phone, s.departure_time, r.from_city, r.to_city
    FROM bookings b
    INNER JOIN users u ON b.user_id = u.id
    INNER JOIN schedules s ON b.schedule_id = s.id
    INNER JOIN routes r ON s.route_id = r.id
    ORDER BY b.created_at DESC
    LIMIT 10
");
while ($row = $result->fetch_assoc()) {
    $recent_bookings[] = $row;
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bảng điều khiển Nhân viên - FUTA Bus Lines</title>

    <link rel="stylesheet" href="../css/admin_dashboard.css">

    <style>
    /* Thêm style riêng cho nhân viên nếu cần */
    .role-badge.employee {
        background: #28a745;
        /* Màu xanh lá như trong roles.php */
    }

    .header.employee {
        /* Bạn có thể đổi màu header cho nhân viên nếu muốn
              background: linear-gradient(135deg, #28a745 0%, #218838 100%); 
            */
    }
    </style>
</head>

<body>
    <div class="header">
        <div class="header-left">
            <h1>
                <span>💼</span> BẢNG ĐIỀU KHIỂN
            </h1>
            <span class="role-badge employee">EMPLOYEE</span>
        </div>
        <div class="user-info">
            <span class="user-name">👤 <?= htmlspecialchars($user['full_name']) ?></span>
            <a href="../index.php" class="btn-logout">Về trang chủ</a>
        </div>
    </div>

    <div class="container">
        <div class="sidebar">
            <ul class="sidebar-menu">
                <li>
                    <a href="./employee_dashboard.php" class="active">
                        <span class="menu-icon">📊</span>
                        <span>Tổng quan</span>
                    </a>
                </li>
                <li>
                    <a href="./employee_routes.php">
                        <span class="menu-icon">🛣️</span>
                        <span>Quản lý tuyến đường</span>
                    </a>
                </li>
                <li>
                    <a href="./employee_schedules.php">
                        <span class="menu-icon">🕐</span>
                        <span>Quản lý lịch trình</span>
                    </a>
                </li>
                <li>
                    <a href="./employee_bookings.php">
                        <span class="menu-icon">🎫</span>
                        <span>Quản lý đặt vé</span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="main-content">
            <h1 class="page-title">Dashboard Tổng Quan</h1>
            <p class="page-subtitle">Xin chào, <?= htmlspecialchars($user['full_name']) ?>! Chúc bạn một ngày làm việc
                hiệu quả.</p>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Đặt vé hôm nay</h3>
                        <div class="stat-icon">🎫</div>
                    </div>
                    <div class="stat-number"><?= number_format($stats['total_bookings_today']) ?></div>
                    <div class="stat-change">Vé mới trong ngày</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Vé chờ xử lý</h3>
                        <div class="stat-icon">⏳</div>
                    </div>
                    <div class="stat-number"><?= number_format($stats['total_pending_bookings']) ?></div>
                    <div class="stat-change" style="color: #dc3545;">Cần được xác nhận</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Lịch trình hôm nay</h3>
                        <div class="stat-icon">🚌</div>
                    </div>
                    <div class="stat-number"><?= number_format($stats['total_schedules_today']) ?></div>
                    <div class="stat-change">Tổng số chuyến chạy</div>
                </div>

                <div class="stat-card">
                    <div class="stat-card-header">
                        <h3>Lịch trình (Active)</h3>
                        <div class="stat-icon">🛣️</div>
                    </div>
                    <div class="stat-number"><?= number_format($stats['total_active_schedules']) ?></div>
                    <div class="stat-change">Tổng lịch trình đang mở bán</div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>📋 Đặt vé gần đây</h2>
                    <a href="employee_bookings.php" class="btn-primary">Xem tất cả</a>
                </div>

                <?php if (empty($recent_bookings)): ?>
                <div class="empty-state">
                    <div class="empty-icon">🎫</div>
                    <p>Chưa có đặt vé nào</p>
                </div>
                <?php else: ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Mã vé</th>
                                <th>Khách hàng</th>
                                <th>Tuyến đường</th>
                                <th>Số vé</th>
                                <th>Tổng tiền</th>
                                <th>Trạng thái</th>
                                <th>Thanh toán</th>
                                <th>Ngày đặt</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_bookings as $booking): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($booking['booking_code']) ?></strong></td>
                                <td>
                                    <?= htmlspecialchars($booking['full_name']) ?><br>
                                    <small style="color: #999;"><?= htmlspecialchars($booking['phone']) ?></small>
                                </td>
                                <td><?= htmlspecialchars($booking['from_city']) ?> →
                                    <?= htmlspecialchars($booking['to_city']) ?></td>
                                <td><?= $booking['num_tickets'] ?></td>
                                <td><strong><?= format_currency($booking['total_price']) ?></strong></td>
                                <td>
                                    <?php
                                            $status_badges = [
                                                'pending' => 'warning',
                                                'confirmed' => 'success',
                                                'cancelled' => 'danger'
                                            ];
                                            $status_labels = [
                                                'pending' => 'Chờ xác nhận',
                                                'confirmed' => 'Đã xác nhận',
                                                'cancelled' => 'Đã hủy'
                                            ];
                                            ?>
                                    <span class="badge badge-<?= $status_badges[$booking['status']] ?? 'warning' ?>">
                                        <?= $status_labels[$booking['status']] ?? 'N/A' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                            $payment_badges = [
                                                'unpaid' => 'warning',
                                                'paid' => 'success'
                                            ];
                                            $payment_labels = [
                                                'unpaid' => 'Chưa TT',
                                                'paid' => 'Đã TT'
                                            ];
                                            ?>
                                    <span
                                        class="badge badge-<?= $payment_badges[$booking['payment_status']] ?? 'warning' ?>">
                                        <?= $payment_labels[$booking['payment_status']] ?? 'N/A' ?>
                                    </span>
                                </td>
                                <td><?= format_date($booking['created_at']) ?></td>
                                <td>
                                    <button class="btn btn-info btn-sm" onclick="viewBooking(<?= $booking['id'] ?>)">Chi
                                        tiết</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <script>
    function viewBooking(id) {
        // Chuyển hướng đến trang chi tiết vé của nhân viên
        window.location.href = 'employee_booking_detail.php?id=' + id;
    }
    </script>
</body>

</html>