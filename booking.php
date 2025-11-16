<?php
// booking.php - Xử lý tìm kiếm chuyến xe và đặt vé
require_once 'config.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'data' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'get_all_schedules':
            getAllSchedules();
            break;
        case 'book_ticket':
            bookTicket();
            break;
        case 'confirm_payment':
            confirmPayment(); // <<< HÀM NÀY ĐÃ ĐƯỢC SỬA
            break;
        case 'get_my_bookings':
            getMyBookings();
            break;
        case 'cancel_booking':
            cancelBooking();
            break;
        default:
            $response['message'] = 'Action không hợp lệ';
            echo json_encode($response);
    }
}

// ============================================
// LẤY TẤT CẢ LỊCH TRÌNH
// ============================================
function getAllSchedules()
{
    global $conn, $response;
    $keyword = escape_string(trim($_POST['keyword'] ?? ''));
    $bus_type = escape_string($_POST['bus_type'] ?? '');
    $sort_by = $_POST['sort_by'] ?? 'time';

    $sql = "
        SELECT s.*, r.from_city, r.to_city, r.distance,
               TIMESTAMPDIFF(MINUTE, s.departure_time, s.arrival_time) AS duration_minutes
        FROM schedules s
        INNER JOIN routes r ON s.route_id = r.id
        WHERE s.status = 'active' AND s.departure_time > NOW()
    ";

    $params = [];
    $types = '';

    if (!empty($keyword)) {
        $sql .= " AND (r.from_city LIKE ? OR r.to_city LIKE ?)";
        $keyword_param = '%' . $keyword . '%';
        $params[] = $keyword_param;
        $params[] = $keyword_param;
        $types .= 'ss';
    }

    if (!empty($bus_type) && $bus_type !== 'all') {
        $sql .= " AND s.bus_type = ?";
        $params[] = $bus_type;
        $types .= 's';
    }

    switch ($sort_by) {
        case 'price-asc':
            $sql .= " ORDER BY s.price ASC";
            break;
        case 'price-desc':
            $sql .= " ORDER BY s.price DESC";
            break;
        case 'duration':
            $sql .= " ORDER BY duration_minutes ASC";
            break;
        default:
            $sql .= " ORDER BY s.departure_time ASC";
    }

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $schedules = [];
    while ($row = $result->fetch_assoc()) {
        $schedules[] = formatScheduleData($row);
    }

    $response['success'] = true;
    $response['data'] = $schedules;
    $response['message'] = 'Tìm thấy ' . count($schedules) . ' chuyến xe';
    echo json_encode($response);
}

// ============================================
// FORMAT DỮ LIỆU LỊCH TRÌNH
// ============================================
function formatScheduleData($row)
{
    $bus_type_names = [
        'standard' => 'Ghế ngồi',
        'vip' => 'Giường nằm VIP',
        'limousine' => 'Limousine'
    ];

    $duration_minutes = $row['duration_minutes'] ?? 0;
    $hours = floor($duration_minutes / 60);
    $minutes = $duration_minutes % 60;
    $duration_formatted = '';

    if ($hours > 0) {
        $duration_formatted .= $hours . ' giờ ';
    }
    $duration_formatted .= $minutes . ' phút';

    if ($duration_minutes <= 0) {
        $duration_formatted = 'N/A';
    }

    return [
        'id' => $row['id'],
        'route' => $row['from_city'] . ' → ' . $row['to_city'],
        'from' => $row['from_city'],
        'to' => $row['to_city'],
        'time' => format_time($row['departure_time']),
        'departure_date' => format_date($row['departure_time']),
        'arrival_time' => format_time($row['arrival_time']),
        'duration' => trim($duration_formatted),
        'price' => floatval($row['price']),
        'price_formatted' => format_currency($row['price']),
        'type' => $bus_type_names[$row['bus_type']] ?? $row['bus_type'],
        'type_class' => $row['bus_type'],
        'seats' => $row['available_seats'],
        'total_seats' => $row['total_seats']
    ];
}

// ============================================
// ĐẶT VÉ (Tự động hủy vé pending cũ)
// ============================================
function bookTicket()
{
    global $conn, $response;

    if (!is_logged_in()) {
        $response['message'] = 'Vui lòng đăng nhập để đặt vé';
        echo json_encode($response);
        return;
    }

    $conn->begin_transaction();
    try {
        // Lấy thông tin POST
        $schedule_id = intval($_POST['schedule_id'] ?? 0);
        $num_tickets = intval($_POST['num_tickets'] ?? 0);
        $total_price = floatval($_POST['total_price'] ?? 0);
        $seat_numbers = escape_string(trim($_POST['seat_numbers'] ?? ''));
        $passenger_name = escape_string(trim($_POST['passenger_name'] ?? $_SESSION['full_name']));
        $passenger_phone = escape_string(trim($_POST['passenger_phone'] ?? $_SESSION['phone']));
        $booking_date = date('Y-m-d');
        $user_id = $_SESSION['user_id'];

        if ($schedule_id === 0 || $num_tickets < 1 || $total_price <= 0) {
            throw new Exception('Thông tin đặt vé không hợp lệ (ID, số vé, hoặc giá vé). Vui lòng thử lại.');
        }

        // Tự động hủy vé "pending" cũ của user này
        $stmt_find_old = $conn->prepare("SELECT id, num_tickets FROM bookings WHERE user_id = ? AND schedule_id = ? AND status = 'pending' FOR UPDATE");
        $stmt_find_old->bind_param("ii", $user_id, $schedule_id);
        $stmt_find_old->execute();
        $result_old = $stmt_find_old->get_result();

        $total_refund_seats = 0;
        $old_booking_ids = [];
        while ($row_old = $result_old->fetch_assoc()) {
            $total_refund_seats += $row_old['num_tickets'];
            $old_booking_ids[] = $row_old['id'];
        }

        // Nếu có vé cũ, hủy vé và hoàn ghế
        if ($total_refund_seats > 0) {
            $ids_placeholder = implode(',', array_fill(0, count($old_booking_ids), '?'));
            $stmt_cancel_old = $conn->prepare("UPDATE bookings SET status = 'cancelled' WHERE id IN ($ids_placeholder)");
            $stmt_cancel_old->bind_param(str_repeat('i', count($old_booking_ids)), ...$old_booking_ids);
            $stmt_cancel_old->execute();

            $stmt_refund_old = $conn->prepare("UPDATE schedules SET available_seats = available_seats + ? WHERE id = ?");
            $stmt_refund_old->bind_param("ii", $total_refund_seats, $schedule_id);
            $stmt_refund_old->execute();
        }

        // Tiếp tục quy trình đặt vé MỚI
        if (empty($seat_numbers)) {
            $seats_to_book_arr = [];
            for ($i = 1; $i <= $num_tickets; $i++) {
                $seats_to_book_arr[] = 'A' . str_pad($i, 2, '0', STR_PAD_LEFT);
            }
            $seat_numbers = implode(',', $seats_to_book_arr);
        }

        // Lấy thông tin lịch trình (đã được hoàn ghế nếu có)
        $stmt = $conn->prepare("SELECT * FROM schedules WHERE id = ? AND status = 'active' FOR UPDATE");
        $stmt->bind_param("i", $schedule_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            throw new Exception('Lịch trình không tồn tại hoặc đã hết hạn');
        }
        $schedule = $result->fetch_assoc();

        // Kiểm tra lại số ghế trống
        if ($schedule['available_seats'] < $num_tickets) {
            throw new Exception('Không đủ ghế trống. Chỉ còn ' . $schedule['available_seats'] . ' ghế');
        }

        // Kiểm tra ghế sắp đặt có bị trùng không
        $seats_to_book = explode(',', $seat_numbers);
        $stmt_check_seats = $conn->prepare("SELECT seat_numbers FROM bookings WHERE schedule_id = ? AND status != 'cancelled' FOR UPDATE");
        $stmt_check_seats->bind_param("i", $schedule_id);
        $stmt_check_seats->execute();
        $result_seats = $stmt_check_seats->get_result();
        $all_booked_seats = [];
        while ($row_seats = $result_seats->fetch_assoc()) {
            if (!empty($row_seats['seat_numbers'])) {
                $all_booked_seats = array_merge($all_booked_seats, explode(',', $row_seats['seat_numbers']));
            }
        }
        foreach ($seats_to_book as $seat) {
            if (in_array($seat, $all_booked_seats)) {
                throw new Exception('Ghế ' . $seat . ' vừa có người khác đặt. Vui lòng chọn ghế khác.');
            }
        }

        // Tạo vé MỚI
        $booking_code = 'EOVI' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 10));
        $stmt_insert = $conn->prepare("
            INSERT INTO bookings (user_id, schedule_id, booking_date, num_tickets, total_price, passenger_name, passenger_phone, seat_numbers, booking_code, status, payment_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'unpaid')
        ");
        $stmt_insert->bind_param("iisidssss", $user_id, $schedule_id, $booking_date, $num_tickets, $total_price, $passenger_name, $passenger_phone, $seat_numbers, $booking_code);

        if (!$stmt_insert->execute()) {
            throw new Exception("Lỗi khi tạo vé: " . $stmt_insert->error);
        }
        $booking_id = $conn->insert_id;

        // Trừ số ghế cho vé MỚI
        $new_available_seats = $schedule['available_seats'] - $num_tickets;
        $stmt_update = $conn->prepare("UPDATE schedules SET available_seats = ? WHERE id = ?");
        $stmt_update->bind_param("ii", $new_available_seats, $schedule_id);

        if (!$stmt_update->execute()) {
            throw new Exception("Lỗi khi cập nhật ghế: " . $stmt_update->error);
        }

        // Hoàn tất
        $conn->commit();
        $response['success'] = true;
        $response['message'] = 'Tạo vé thành công! Vui lòng thanh toán.';
        $response['data'] = [
            'booking_id' => $booking_id,
            'booking_code' => $booking_code,
            'total_price' => $total_price,
            'total_price_formatted' => format_currency($total_price)
        ];
    } catch (Exception $e) {
        $conn->rollback();
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
}


// ============================================
// XÁC NHẬN THANH TOÁN (ĐÃ SỬA LOGIC REDIRECT)
// ============================================
function confirmPayment()
{
    global $conn, $response;

    if (!is_logged_in()) {
        $response['message'] = 'Vui lòng đăng nhập';
        echo json_encode($response);
        return;
    }

    $booking_code = escape_string(trim($_POST['booking_code'] ?? ''));
    $payment_method = escape_string(trim($_POST['payment_method'] ?? 'counter'));
    $user_id = $_SESSION['user_id'];

    if (empty($booking_code)) {
        $response['message'] = 'Mã đặt vé không hợp lệ';
        echo json_encode($response);
        return;
    }

    // Lấy thông tin booking
    $stmt = $conn->prepare("SELECT * FROM bookings WHERE booking_code = ? AND user_id = ?");
    $stmt->bind_param("si", $booking_code, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $response['message'] = 'Không tìm thấy vé';
        echo json_encode($response);
        return;
    }

    $booking = $result->fetch_assoc();

    // Nếu vé đã xác nhận VÀ thanh toán
    if ($booking['status'] === 'confirmed' && $booking['payment_status'] === 'paid') {
        $response['success'] = true;
        $response['message'] = 'Vé đã được xác nhận trước đó';
        // Gửi URL redirect về
        $response['data']['redirect_url'] = 'dat-ve-thanh-cong.php?booking_code=' . $booking_code;
        echo json_encode($response);
        return;
    }

    // Xử lý upload ảnh nếu thanh toán MoMo
    $payment_proof_path = null;
    if ($payment_method === 'momo') {
        if (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK) {
            $response['message'] = 'Lỗi: Vui lòng tải lên ảnh xác nhận chuyển khoản.';
            echo json_encode($response);
            return;
        }

        $file = $_FILES['payment_proof'];

        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $file_mime = mime_content_type($file['tmp_name']);
        if (!in_array($file_mime, $allowed_types)) {
            $response['message'] = 'Chỉ chấp nhận file ảnh (JPG, PNG)';
            echo json_encode($response);
            return;
        }

        if ($file['size'] > 5 * 1024 * 1024) { // 5MB
            $response['message'] = 'Ảnh không được vượt quá 5MB';
            echo json_encode($response);
            return;
        }

        $upload_dir = 'uploads/payment_proofs/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (empty($file_extension) || !in_array($file_extension, ['jpg', 'jpeg', 'png'])) {
            $file_extension = 'jpg';
        }

        $new_filename = $booking_code . '_' . time() . '.' . $file_extension;
        $upload_path = $upload_dir . $new_filename;

        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            $payment_proof_path = $upload_path;
        } else {
            $response['message'] = 'Lỗi khi lưu ảnh vào server';
            echo json_encode($response);
            return;
        }
    }

    // Bắt đầu transaction
    $conn->begin_transaction();
    try {

        // ===============================================
        // <<< SỬA LỖI LOGIC: LUÔN LUÔN CONFIRMED
        // ===============================================

        $new_status = 'confirmed'; // <<< SỬA: Luôn luôn confirmed
        $new_payment_status = 'unpaid'; // Luôn luôn unpaid (chờ nhân viên duyệt)
        $redirect_url = 'dat-ve-thanh-cong.php?booking_code=' . $booking_code; // <<< SỬA: Luôn luôn là trang success

        if ($payment_method === 'counter') {
            $response['message'] = 'Giữ vé thành công! Vui lòng thanh toán tại quầy.';
        } else {
            // Là MoMo, vé VẪN LÀ PENDING
            $response['message'] = 'Tải ảnh thành công! Vé của bạn đã được xác nhận (chờ thanh toán).';
        }

        // Cập nhật booking
        // Cập nhật CẢ 2 trường hợp (counter VÀ momo)
        $stmt_confirm = $conn->prepare("
            UPDATE bookings 
            SET status = ?, 
                payment_status = ?,
                payment_method = ?,
                payment_proof = ?
            WHERE id = ? AND status = 'pending' 
        ");
        $stmt_confirm->bind_param(
            "ssssi",
            $new_status,
            $new_payment_status,
            $payment_method,
            $payment_proof_path,
            $booking['id']
        );

        if (!$stmt_confirm->execute()) {
            // Nếu update thất bại (ví dụ vé đã bị admin/nhân viên khác hủy)
            if ($booking['status'] != 'pending') {
                throw new Exception('Vé này đã được xử lý hoặc hủy trước đó.');
            }
            throw new Exception('Không thể cập nhật trạng thái booking');
        }

        $conn->commit();

        $response['success'] = true;
        $response['data'] = [
            'booking_code' => $booking_code,
            'payment_method' => $payment_method,
            'redirect_url' => $redirect_url // <<< Gửi URL về cho JavaScript
        ];
    } catch (Exception $e) {
        $conn->rollback();

        if ($payment_proof_path && file_exists($payment_proof_path)) {
            unlink($payment_proof_path);
        }

        $response['message'] = 'Lỗi: ' . $e->getMessage();
    }

    echo json_encode($response);
}

// ============================================
// LẤY DANH SÁCH VÉ ĐÃ ĐẶT
// ============================================
function getMyBookings()
{
    global $conn, $response;
    if (!is_logged_in()) {
        $response['message'] = 'Vui lòng đăng nhập';
        echo json_encode($response);
        return;
    }

    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("
        SELECT b.*, s.departure_time, s.arrival_time, r.from_city, r.to_city
        FROM bookings b
        INNER JOIN schedules s ON b.schedule_id = s.id
        INNER JOIN routes r ON s.route_id = r.id
        WHERE b.user_id = ?
        ORDER BY b.created_at DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $bookings = [];
    while ($row = $result->fetch_assoc()) {
        $bookings[] = [
            'id' => $row['id'],
            'booking_code' => $row['booking_code'],
            'route' => $row['from_city'] . ' → ' . $row['to_city'],
            'booking_date' => format_date($row['booking_date']),
            'departure_time' => format_time($row['departure_time']),
            'num_tickets' => $row['num_tickets'],
            'total_price' => format_currency($row['total_price']),
            'status' => $row['status'],
            'payment_status' => $row['payment_status'],
            'created_at' => format_date($row['created_at'])
        ];
    }

    $response['success'] = true;
    $response['data'] = $bookings;
    echo json_encode($response);
}

// ============================================
// HỦY VÉ (ĐÃ SỬA LOGIC HOÀN TIỀN)
// ============================================
function cancelBooking()
{
    global $conn, $response;
    if (!is_logged_in()) {
        $response['message'] = 'Vui lòng đăng nhập';
        echo json_encode($response);
        return;
    }

    $booking_id = intval($_POST['booking_id'] ?? 0);
    $user_id = $_SESSION['user_id'];

    $conn->begin_transaction();
    try {
        $stmt_get = $conn->prepare("SELECT schedule_id, num_tickets, status, payment_status FROM bookings WHERE id = ? AND user_id = ? FOR UPDATE");
        $stmt_get->bind_param("ii", $booking_id, $user_id);
        $stmt_get->execute();
        $booking = $stmt_get->get_result()->fetch_assoc();

        if ($booking && $booking['status'] != 'cancelled') {

            $new_payment_status = $booking['payment_status'];

            if ($booking['payment_status'] == 'paid') {
                $new_payment_status = 'refunded';
                $response['message'] = 'Hủy vé thành công. Yêu cầu hoàn tiền của bạn đã được gửi. Nhân viên sẽ liên hệ với bạn.';
            } else {
                $response['message'] = 'Hủy vé (chưa thanh toán) thành công.';
            }

            $stmt_cancel = $conn->prepare("UPDATE bookings SET status = 'cancelled', payment_status = ? WHERE id = ?");
            $stmt_cancel->bind_param("si", $new_payment_status, $booking_id);
            $stmt_cancel->execute();

            if ($booking['status'] == 'pending' || $booking['status'] == 'confirmed') {
                $stmt_restore = $conn->prepare("UPDATE schedules SET available_seats = available_seats + ? WHERE id = ?");
                $stmt_restore->bind_param("ii", $booking['num_tickets'], $booking['schedule_id']);
                $stmt_restore->execute();
            }

            $conn->commit();
            $response['success'] = true;
        } else {
            $conn->rollback();
            $response['message'] = 'Vé này đã được hủy trước đó hoặc không tồn tại.';
        }
    } catch (Exception $e) {
        $conn->rollback();
        $response['message'] = 'Lỗi giao dịch: ' . $e->getMessage();
    }

    echo json_encode($response);
}
