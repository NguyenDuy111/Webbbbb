<?php
require_once 'config.php';

// 1. Kiểm tra đăng nhập
if (!is_logged_in()) {
    $redirect_url = urlencode($_SERVER['REQUEST_URI']);
    redirect("login.php?error=require_login&redirect_to=$redirect_url");
}

// 2. Lấy mã đặt vé
$booking_code = escape_string(trim($_GET['booking_code'] ?? ''));
if (empty($booking_code)) {
    die("Mã đặt vé không hợp lệ.");
}

// 3. Lấy thông tin vé
$booking = null;
try {
    $stmt = $conn->prepare("
        SELECT b.*, s.departure_time, s.arrival_time, r.from_city, r.to_city, s.bus_type,
               s.id as schedule_id 
        FROM bookings b
        JOIN schedules s ON b.schedule_id = s.id
        JOIN routes r ON s.route_id = r.id
        WHERE b.booking_code = ? AND b.user_id = ?
    ");

    $stmt->bind_param("si", $booking_code, $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        die("Không tìm thấy thông tin đặt vé của bạn.");
    }

    $booking = $result->fetch_assoc();

    // Sửa lỗi logic: Chỉ chuyển hướng khi ĐÃ THANH TOÁN
    if ($booking['payment_status'] === 'paid') {
        redirect("dat-ve-thanh-cong.php?booking_code=" . $booking_code);
    }

    // Nếu vé đã bị hủy (do hết giờ) thì đá về trang chọn ghế
    if ($booking['status'] === 'cancelled') {
        redirect("chon-ghe.php?schedule_id=" . $booking['schedule_id'] . "&error=timeout");
    }
} catch (Exception $e) {
    die("Lỗi truy vấn: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh toán - EoVi Bus Lines</title>
    <link rel="stylesheet" href="./css/booking-process.css">
    <style>
        .payment-option {
            margin-bottom: 15px;
            padding: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            transition: all 0.3s;
            cursor: pointer;
        }

        .payment-option:has(input:checked) {
            border-color: #ee0033;
            background-color: #fff5f5;
        }

        .payment-option label {
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
        }

        .payment-option input[type="radio"] {
            cursor: pointer;
            width: 20px;
            height: 20px;
        }

        .payment-option b {
            display: block;
            margin-bottom: 5px;
            font-size: 1.05em;
        }

        .payment-option span {
            display: block;
            color: #666;
            font-size: 0.9em;
        }

        .momo-logo {
            width: 28px;
            height: 28px;
            vertical-align: middle;
            margin-right: 5px;
        }

        #qr-container {
            display: none;
            margin-top: 20px;
            padding: 25px;
            background: #fff;
            border-radius: 12px;
            text-align: center;
            border: 2px dashed #ee0033;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        #qr-container.show {
            display: block;
            animation: slideDown 0.3s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        #qr-container h3 {
            color: #ee0033;
            margin-bottom: 15px;
        }

        #qr-container img.qr-code {
            max-width: 280px;
            margin: 15px auto;
            display: block;
            border: 3px solid #f0f0f0;
            border-radius: 8px;
            padding: 10px;
            background: white;
        }

        .qr-instructions {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
        }

        .qr-instructions ol {
            text-align: left;
            margin: 10px auto;
            max-width: 350px;
        }

        .qr-instructions li {
            margin: 8px 0;
            color: #333;
        }

        .transfer-info {
            background: #fff9e6;
            border: 1px solid #ffd700;
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
            font-size: 0.95em;
        }

        .transfer-info strong {
            color: #ee0033;
        }

        .transfer-info p {
            margin: 5px 0;
        }

        /* CSS cho phần upload ảnh */
        .upload-section {
            margin-top: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #ccc;
        }

        .upload-section h4 {
            color: #333;
            margin-bottom: 10px;
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper input[type="file"] {
            display: none;
        }

        .file-input-label {
            display: block;
            padding: 12px 20px;
            background: #ee0033;
            color: white;
            text-align: center;
            border-radius: 5px;
            cursor: pointer;
            transition: background 0.3s;
            font-weight: 500;
        }

        .file-input-label:hover {
            background: #d00030;
        }

        .preview-container {
            margin-top: 15px;
            display: none;
        }

        .preview-container.show {
            display: block;
        }

        .preview-container img {
            max-width: 100%;
            max-height: 300px;
            border-radius: 8px;
            border: 2px solid #ddd;
            display: block;
            margin: 0 auto;
        }

        .file-info {
            margin-top: 10px;
            padding: 10px;
            background: white;
            border-radius: 5px;
            font-size: 0.9em;
        }

        .file-info span {
            display: block;
            margin: 5px 0;
        }

        .remove-file {
            display: inline-block;
            margin-top: 10px;
            padding: 8px 15px;
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
        }

        .remove-file:hover {
            background: #c82333;
        }

        .warning-note {
            background: #ffe6e6;
            border: 1px solid #ff6b6b;
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
            color: #d63031;
            font-size: 0.95em;
        }
    </style>
</head>

<body>
    <div class="header-mini">
        <a href="index.php" class="logo-mini">🚍 EoVi Bus Lines</a>

        <a href="javascript:void(0);" onclick="cancelAndGoBack(<?= $booking['id'] ?>, <?= $booking['schedule_id'] ?>)"
            class="back-home">← Quay lại
        </a>
    </div>

    <div class="main-container">
        <div class="booking-process-container">
            <div class="container-header">
                <h1>Xác nhận thanh toán</h1>
                <p>Kiểm tra thông tin và hoàn tất đặt vé</p>
            </div>

            <div class="form-wrapper">

                <div class="booking-steps">
                    <div class="step complete">1. Chọn ghế</div>
                    <div class="step active">2. Thanh toán</div>
                    <div class="step">3. Hoàn tất</div>
                </div>

                <div class="content-wrapper">
                    <div class="payment-summary">
                        <h2>Tóm tắt chuyến đi</h2>
                        <div class="summary-item">
                            <span>Tuyến đường:</span>
                            <strong><?= htmlspecialchars($booking['from_city']) ?> →
                                <?= htmlspecialchars($booking['to_city']) ?></strong>
                        </div>
                        <div class="summary-item">
                            <span>Thời gian:</span>
                            <strong><?= format_time($booking['departure_time']) ?> -
                                <?= format_date($booking['booking_date']) ?></strong>
                        </div>
                        <div class="summary-item">
                            <span>Hành khách:</span>
                            <strong><?= htmlspecialchars($booking['passenger_name']) ?></strong>
                        </div>
                        <div class="summary-item">
                            <span>Số điện thoại:</span>
                            <strong><?= htmlspecialchars($booking['passenger_phone']) ?></strong>
                        </div>
                        <div class="summary-item">
                            <span>Số ghế:</span>
                            <strong><?= htmlspecialchars($booking['seat_numbers']) ?> (<?= $booking['num_tickets'] ?>
                                vé)</strong>
                        </div>
                        <div class="summary-item total">
                            <span>Tổng tiền:</span>
                            <strong><?= format_currency($booking['total_price']) ?></strong>
                        </div>
                        <div class="payment-note">
                            Vé của bạn đang được tạm giữ. Vui lòng hoàn tất thanh toán trong <strong
                                id="countdown-timer">15:00</strong>.
                        </div>
                    </div>

                    <div class="payment-methods">
                        <h2>Hình thức thanh toán</h2>

                        <div class="payment-option">
                            <input type="radio" id="pay-counter" name="payment_method" value="counter" checked>
                            <label for="pay-counter">
                                <div>
                                    <b>💵 Thanh toán bằng Tiền mặt</b>
                                    <span>Giữ vé, thanh toán tại văn phòng EoVi</span>
                                </div>
                            </label>
                        </div>

                        <div class="payment-option">
                            <input type="radio" id="pay-momo" name="payment_method" value="momo">
                            <label for="pay-momo">
                                <div>
                                    <b><img src="https://upload.wikimedia.org/wikipedia/vi/f/fe/MoMo_Logo.png"
                                            alt="MoMo" class="momo-logo"> Chuyển khoản MoMo</b>
                                    <span>Quét mã QR và gửi ảnh xác nhận</span>
                                </div>
                            </label>
                        </div>

                        <div id="qr-container">
                            <h3>🎯 Quét mã QR để chuyển khoản</h3>

                            <img src="./images/qr.png" alt="MoMo QR Code" class="qr-code">

                            <div class="transfer-info">
                                <p><strong>Số điện thoại:</strong> 0377765513</p>
                                <p><strong>Tên:</strong> NGUYEN TAN LOC</p>
                                <p><strong>Số tiền:</strong> <?= format_currency($booking['total_price']) ?></p>
                                <p><strong>Nội dung CK:</strong> <span
                                        style="color: #ee0033; font-weight: bold;"><?= $booking_code ?></span></p>
                            </div>

                            <div class="qr-instructions">
                                <p><strong>📱 Hướng dẫn thanh toán:</strong></p>
                                <ol>
                                    <li>Mở ứng dụng MoMo trên điện thoại</li>
                                    <li>Chọn "Quét mã QR"</li>
                                    <li>Quét mã QR bên trên</li>
                                    <li><strong>Quan trọng:</strong> Nhập nội dung:
                                        <strong><?= $booking_code ?></strong>
                                    </li>
                                    <li>Xác nhận chuyển tiền</li>
                                    <li><strong style="color: #ee0033;">Chụp màn hình xác nhận và tải lên bên
                                            dưới</strong></li>
                                </ol>
                            </div>

                            <div class="upload-section">
                                <h4>📸 Tải lên ảnh xác nhận chuyển khoản</h4>
                                <p style="font-size: 0.9em; color: #666; margin-bottom: 15px;">
                                    Chụp màn hình kết quả chuyển khoản thành công từ app MoMo
                                </p>

                                <div class="file-input-wrapper">
                                    <input type="file" id="payment-proof" accept="image/*"
                                        onchange="previewImage(this)">
                                    <label for="payment-proof" class="file-input-label">
                                        <span>📁 Chọn ảnh từ thiết bị</span>
                                    </label>
                                </div>

                                <div class="preview-container" id="preview-container">
                                    <img id="preview-image" src="" alt="Preview">
                                    <div class="file-info" id="file-info"></div>
                                    <button type="button" class="remove-file" onclick="removeImage()">
                                        🗑️ Xóa ảnh
                                    </button>
                                </div>
                            </div>

                            <div class="warning-note">
                                <strong>⚠️ LƯU Ý QUAN TRỌNG:</strong><br>
                                - Bắt buộc phải ghi đúng nội dung: <strong><?= $booking_code ?></strong><br>
                                - Bắt buộc phải tải lên ảnh chứng từ chuyển khoản<br>
                                - Ảnh phải rõ ràng, đầy đủ thông tin giao dịch<br>
                                - Nhân viên sẽ xác minh thanh toán trong vòng 15 phút
                            </div>
                        </div>

                        <br>
                        <button class="btn-submit" id="btn-confirm-payment">Xác nhận</button>
                        <div id="form-message" class="form-message" style="display: none;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let selectedFile = null;
        let countdownInterval = null;

        // Chuyển đổi phương thức thanh toán
        document.querySelectorAll('input[name="payment_method"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const qrContainer = document.getElementById('qr-container');
                const btnConfirm = document.getElementById('btn-confirm-payment');

                if (this.value === 'momo') {
                    qrContainer.classList.add('show');
                    btnConfirm.textContent = 'Xác nhận đã chuyển khoản';
                } else {
                    qrContainer.classList.remove('show');
                    btnConfirm.textContent = 'Xác nhận';
                    removeImage();
                }
            });
        });

        // Xem trước ảnh
        function previewImage(input) {
            if (input.files && input.files[0]) {
                const file = input.files[0];
                selectedFile = file;

                if (!file.type.match('image.*')) {
                    alert('Vui lòng chọn file ảnh!');
                    input.value = '';
                    return;
                }
                if (file.size > 5 * 1024 * 1024) {
                    alert('Ảnh không được vượt quá 5MB!');
                    input.value = '';
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('preview-image').src = e.target.result;
                    document.getElementById('preview-container').classList.add('show');
                    const fileSize = (file.size / 1024).toFixed(2);
                    document.getElementById('file-info').innerHTML = `
                        <span><strong>Tên file:</strong> ${file.name}</span>
                        <span><strong>Kích thước:</strong> ${fileSize} KB</span>
                        <span style="color: green;">✅ Ảnh hợp lệ, sẵn sàng tải lên</span>
                    `;
                };
                reader.readAsDataURL(file);
            }
        }

        // Xóa ảnh
        function removeImage() {
            document.getElementById('payment-proof').value = '';
            document.getElementById('preview-container').classList.remove('show');
            document.getElementById('preview-image').src = '';
            document.getElementById('file-info').innerHTML = '';
            selectedFile = null;
        }

        // ===============================================
        // <<< SỬA LỖI LOGIC: XÁC NHẬN THANH TOÁN
        // ===============================================
        document.getElementById('btn-confirm-payment').addEventListener('click', async function() {
            const btn = this;
            const formMessage = document.getElementById('form-message');
            const bookingCode = '<?= $booking_code ?>';
            const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;

            if (paymentMethod === 'momo' && !selectedFile) {
                formMessage.textContent = '⚠️ Vui lòng tải lên ảnh xác nhận chuyển khoản';
                formMessage.className = 'form-message error';
                formMessage.style.display = 'block';
                return;
            }

            btn.disabled = true;
            btn.textContent = 'Đang xử lý...';
            formMessage.textContent = '';
            formMessage.style.display = 'none';

            try {
                const formData = new FormData();
                formData.append('action', 'confirm_payment');
                formData.append('booking_code', bookingCode);
                formData.append('payment_method', paymentMethod);

                if (paymentMethod === 'momo' && selectedFile) {
                    formData.append('payment_proof', selectedFile);
                }

                const response = await fetch('booking.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    formMessage.textContent = '✅ ' + data.message;
                    formMessage.className = 'form-message success';
                    formMessage.style.display = 'block';

                    if (countdownInterval) {
                        clearInterval(countdownInterval);
                    }

                    // Lấy URL redirect từ PHP trả về
                    const redirectUrl = data.data.redirect_url;

                    // Chuyển hướng đến URL mà PHP đã quyết định
                    setTimeout(() => {
                        window.location.href = redirectUrl; // Sẽ là dat-ve-thanh-cong.php
                    }, 1000);

                } else {
                    formMessage.textContent = `❌ ${data.message || 'Có lỗi xảy ra'}`;
                    formMessage.className = 'form-message error';
                    formMessage.style.display = 'block';
                    btn.textContent = paymentMethod === 'momo' ? 'Xác nhận đã chuyển khoản' : 'Xác nhận';
                    btn.disabled = false;
                }
            } catch (error) {
                formMessage.textContent = '❌ Lỗi kết nối. Vui lòng thử lại.';
                formMessage.className = 'form-message error';
                formMessage.style.display = 'block';
                btn.textContent = paymentMethod === 'momo' ? 'Xác nhận đã chuyển khoản' : 'Xác nhận';
                btn.disabled = false;
            }
        });

        // ===============================================
        // <<< SỬA LỖI LOGIC: HÀM HỦY VÉ VÀ ĐẾM NGƯỢC
        // ===============================================

        // Sửa hàm: Thêm 'auto = false' để khi hết giờ, nó không hỏi confirm
        async function cancelAndGoBack(bookingId, scheduleId, auto = false) {
            if (!auto && !confirm('Bạn có chắc muốn quay lại?\nVé đang giữ của bạn sẽ bị hủy.')) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'cancel_booking');
            formData.append('booking_id', bookingId);

            try {
                const response = await fetch('booking.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();

                if (data.success) {
                    if (countdownInterval) {
                        clearInterval(countdownInterval);
                    }
                    window.location.href = `chon-ghe.php?schedule_id=${scheduleId}`;
                } else {
                    if (!auto) alert('Lỗi khi hủy vé: ' + (data.message || 'Lỗi không xác định'));
                    else window.location.href = `chon-ghe.php?schedule_id=${scheduleId}`;
                }
            } catch (error) {
                if (!auto) alert('Lỗi kết nối. Vui lòng thử lại.');
                else window.location.href = `chon-ghe.php?schedule_id=${scheduleId}`;
            }
        }

        // Đếm ngược 15 phút
        function startCountdown(durationMinutes) {
            const display = document.getElementById('countdown-timer');
            let timer = durationMinutes * 60; // 15 phút

            countdownInterval = setInterval(() => {
                const minutes = Math.floor(timer / 60);
                const seconds = timer % 60;
                display.textContent = `${minutes.toString().padStart(2,'0')}:${seconds.toString().padStart(2,'0')}`;

                if (--timer < 0) {
                    clearInterval(countdownInterval);
                    display.textContent = "Hết giờ!";

                    // Tự động gọi hàm hủy vé khi hết giờ
                    alert("Thời gian giữ vé đã hết. Vé của bạn sẽ tự động bị hủy.");
                    cancelAndGoBack(<?= $booking['id'] ?>, <?= $booking['schedule_id'] ?>, true); // true = auto
                }
            }, 1000);
        }

        startCountdown(15);
    </script>
</body>

</html>