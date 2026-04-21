<?php
session_start();
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'penjual') {
    header("Location: /NexusFigure/admin/dashboard.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$username = $_SESSION['full_name'] ?? $_SESSION['username'] ?? '';
$userEmail = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['role'] ?? '';

// ==================== KONEKSI DATABASE ====================
$conn = get_db_connection();

// Handle notification actions
if (isset($_GET['mark_notification_read'])) {
    $notifId = intval($_GET['mark_notification_read']);
    $conn->query("UPDATE customer_notifications SET is_read = 1 WHERE id = $notifId AND user_id = $userId");
    
    // Hapus dari session juga
    if (isset($_SESSION['customer_notifications'][$userId])) {
        foreach ($_SESSION['customer_notifications'][$userId] as $key => $notif) {
            if ($notif['order_id'] == $_GET['order_id']) {
                unset($_SESSION['customer_notifications'][$userId][$key]);
            }
        }
    }
    
    header("Location: purchase-history.php");
    exit;
}

if (isset($_GET['mark_all_read'])) {
    $conn->query("UPDATE customer_notifications SET is_read = 1 WHERE user_id = $userId");
    unset($_SESSION['customer_notifications'][$userId]);
    header("Location: purchase-history.php");
    exit;
}

// Load shared order helpers (contains returnStockOnCancel)
require_once __DIR__ . '/../inc/order_helpers.php';
// Safely ensure `expiry_time` column exists (avoid duplicate ALTERs and undefined variables)
$checkExpiry = $conn->query("SHOW COLUMNS FROM orders LIKE 'expiry_time'");
$checkWpdrtv = $conn->query("SHOW COLUMNS FROM orders LIKE 'wpdrtv_time'");

if ($checkExpiry !== false) {
    if ($checkExpiry->num_rows == 0) {
        // If legacy column 'wpdrtv_time' exists, rename it
        if ($checkWpdrtv !== false && $checkWpdrtv->num_rows > 0) {
            if ($conn->query("ALTER TABLE orders CHANGE wpdrtv_time expiry_time DATETIME NULL") === TRUE) {
                error_log("✅ Kolom 'wpdrtv_time' diubah menjadi 'expiry_time'");
            } else {
                error_log("❌ Gagal mengubah kolom 'wpdrtv_time' menjadi 'expiry_time': " . $conn->error);
            }
        } else {
            // Otherwise add the column if it's really missing
            if ($conn->query("ALTER TABLE orders ADD COLUMN expiry_time DATETIME NULL AFTER created_at") === TRUE) {
                error_log("✅ Kolom 'expiry_time' ditambahkan ke tabel orders");
            } else {
                // Log but don't fatal: duplicate or other error may happen on concurrent runs
                error_log("❌ Gagal menambahkan kolom 'expiry_time': " . $conn->error);
            }
        }
    }
} else {
    error_log("❌ Gagal memeriksa kolom 'expiry_time': " . $conn->error);
}

// Cek kolom cancel_approved_at
$checkCancelApproved = $conn->query("SHOW COLUMNS FROM orders LIKE 'cancel_approved_at'");
if ($checkCancelApproved->num_rows == 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN cancel_approved_at DATETIME NULL AFTER cancel_request_at");
    error_log("✅ Kolom 'cancel_approved_at' ditambahkan ke tabel orders");
}

// Include Midtrans config
$midtransEnabled = false;
$midtransClientKey = '';
$midtransEnvironment = 'sandbox';

if (file_exists('../midtrans_config.php')) {
    require_once '../midtrans_config.php';
    $midtransEnabled = true;
    $midtransClientKey = MIDTRANS_CLIENT_KEY;
    $midtransEnvironment = MIDTRANS_IS_PRODUCTION ? 'production' : 'sandbox';
}

// ==================== HANDLE CANCEL REQUEST (FITUR BARU) ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_cancel'])) {
    $orderId = $_POST['order_id'];
    $cancelReason = trim($_POST['cancel_reason'] ?? '');
    // detect AJAX (used by client-side fetch)
    $isAjax = isset($_POST['ajax']) || isset($_POST['ajax_request']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
    
    // ========== VALIDASI INPUT ==========
    if (empty($cancelReason)) {
        $_SESSION['error_message'] = "Alasan pembatalan wajib diisi.";
        header("Location: /NexusFigure/pages/purchase-history.php");
        exit;
    }
    
    if (strlen($cancelReason) < 10) {
        $_SESSION['error_message'] = "Alasan pembatalan minimal 10 karakter.";
        header("Location: /NexusFigure/pages/purchase-history.php");
        exit;
    }
    
    if (strlen($cancelReason) > 500) {
        $_SESSION['error_message'] = "Alasan pembatalan maksimal 500 karakter.";
        header("Location: /NexusFigure/pages/purchase-history.php");
        exit;
    }
    
    // Cek status order
    $checkStmt = $conn->prepare("
        SELECT id_order, order_number, order_status, payment_status, cancel_request 
        FROM orders 
        WHERE id_order = ? AND id_account = ?
    ");
    $checkStmt->bind_param("ii", $orderId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $order = $checkResult->fetch_assoc();

        // Early guard: if order already shipped/completed, disallow sending cancel request
        $currentStatus = strtolower($order['order_status'] ?? '');
        $blocked = ['shipped','dikirim','delivered','completed','selesai'];
        if (in_array($currentStatus, $blocked)) {
            $_SESSION['error_message'] = "Pesanan sedang dikirim atau sudah selesai. Tidak dapat meminta pembatalan.";
            if (!empty($isAjax)) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $_SESSION['error_message']]);
                exit;
            }
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Cek apakah sudah ada permintaan pembatalan
        if ($order['cancel_request'] == 1) {
            $_SESSION['error_message'] = "Permintaan pembatalan sudah dikirim sebelumnya.";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Cek apakah order sudah dibayar
        $paymentStatus = strtolower($order['payment_status']);
        $orderStatus = strtolower($order['order_status']);
        
        $isPaid = in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed']);
        $isProcessing = in_array($orderStatus, ['processing', 'shipped', 'delivered', 'diproses', 'dikirim']);
        $isCompleted = ($orderStatus == 'completed' || $orderStatus == 'delivered');
        
        if ($isPaid && ($isCompleted || !$isProcessing)) {
            // Hanya bisa request cancel jika sudah dibayar dan status completed/belum diproses
            $updateStmt = $conn->prepare("
                UPDATE orders 
                SET cancel_request = TRUE, 
                    cancel_request_reason = ?, 
                    cancel_request_at = NOW(),
                    order_status = 'cancel_requested'
                WHERE id_order = ?
            ");
            $updateStmt->bind_param("si", $cancelReason, $orderId);
            
            if ($updateStmt->execute()) {
                $_SESSION['success_message'] = "Permintaan pembatalan telah dikirim ke admin. Menunggu konfirmasi.";
                
                // Tambah notifikasi untuk admin
                $notificationMessage = "Permintaan pembatalan untuk Order #{$order['order_number']} dari " . htmlspecialchars($username);
                $notificationType = "cancel_request";
                
                if (!isset($_SESSION['admin_notifications'])) {
                    $_SESSION['admin_notifications'] = [];
                }
                
                $_SESSION['admin_notifications'][] = [
                    'message' => $notificationMessage,
                    'type' => $notificationType,
                    'timestamp' => date('Y-m-d H:i:s'),
                    'order_id' => $orderId,
                    'order_number' => $order['order_number'],
                    'customer_name' => $username,
                    'reason' => $cancelReason
                ];
                
                // Log aktivitas
                error_log("✅ Cancel request sent for order #{$order['order_number']} by user $userId");
            } else {
                // Log detailed DB error to help debugging
                $dbErr = $updateStmt->error ?: $conn->error;
                error_log("❌ Failed to save cancel_request for order {$order['order_number']}: " . $dbErr);
                $_SESSION['error_message'] = "Gagal mengirim permintaan pembatalan. (Silakan coba lagi)";
            }
            $updateStmt->close();
        } elseif ($isProcessing) {
            $_SESSION['error_message'] = "Pesanan sedang diproses/dikirim. Tidak dapat dibatalkan.";
        } elseif (!$isPaid) {
            $_SESSION['error_message'] = "Pesanan belum dibayar. Gunakan tombol batalkan biasa.";
        } else {
            $_SESSION['error_message'] = "Pesanan tidak dapat dibatalkan karena status tidak sesuai.";
        }
    } else {
        $_SESSION['error_message'] = "Pesanan tidak ditemukan.";
    }
    
    $checkStmt->close();

    if (!empty($isAjax)) {
        $success = !empty($_SESSION['success_message']);
        $message = $success ? $_SESSION['success_message'] : ($_SESSION['error_message'] ?? 'Terjadi kesalahan.');
        header('Content-Type: application/json');
        echo json_encode(['success' => $success, 'message' => $message]);
        exit;
    }

    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

// Handle cancel request withdrawal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_cancel'])) {
    $orderId = $_POST['order_id'];
    
    $checkStmt = $conn->prepare("
        SELECT id_order, order_status, cancel_request, cancel_approved_at
        FROM orders 
        WHERE id_order = ? AND id_account = ?
    ");
    $checkStmt->bind_param("ii", $orderId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $order = $checkResult->fetch_assoc();
        
        // Cek apakah sudah disetujui/ditolak admin
        if ($order['cancel_approved_at']) {
            $_SESSION['error_message'] = "Permintaan pembatalan sudah diproses admin. Tidak dapat ditarik kembali.";
        } elseif ($order['cancel_request'] == 1 && $order['order_status'] == 'cancel_requested') {
            $updateStmt = $conn->prepare("
                UPDATE orders 
                SET cancel_request = FALSE, 
                    cancel_request_reason = NULL, 
                    cancel_request_at = NULL,
                    order_status = 'completed'
                WHERE id_order = ?
            ");
            $updateStmt->bind_param("i", $orderId);
            
            if ($updateStmt->execute()) {
                $_SESSION['success_message'] = "Permintaan pembatalan telah dibatalkan.";
                error_log("✅ Cancel request withdrawn for order #{$orderId} by user $userId");
            } else {
                $_SESSION['error_message'] = "Gagal membatalkan permintaan.";
            }
            $updateStmt->close();
        } else {
            $_SESSION['error_message'] = "Tidak ada permintaan pembatalan yang aktif.";
        }
    } else {
        $_SESSION['error_message'] = "Pesanan tidak ditemukan.";
    }
    
    $checkStmt->close();
    
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

// Handle pay now redirect to Midtrans payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_now'])) {
    $orderId = $_POST['order_id'];
    
    // Check if order exists and belongs to user
    $stmt = $conn->prepare("SELECT id_order, snap_token, order_number, total_price, payment_status, expiry_time, created_at FROM orders WHERE id_order = ? AND id_account = ?");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $order = $result->fetch_assoc();
        
        // Check if order is already paid
        $paymentStatus = strtolower($order['payment_status']);
        if (in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed'])) {
            $_SESSION['error_message'] = "Pesanan ini sudah dibayar.";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Check if order is expired
        if (in_array($paymentStatus, ['expired', 'cancel', 'deny', 'failure'])) {
            $_SESSION['error_message'] = "Pesanan ini sudah kadaluarsa atau gagal.";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Cek timer 24 jam
        $isExpired = false;
        if (!empty($order['expiry_time'])) {
            $expiryTime = strtotime($order['expiry_time']);
            $currentTime = time();
            if ($currentTime > $expiryTime) {
                $isExpired = true;
            }
        } else {
            // Fallback: cek jika order lebih dari 24 jam
            $orderTime = strtotime($order['created_at'] ?? 'now');
            $currentTime = time();
            if (($currentTime - $orderTime) > (24 * 3600)) {
                $isExpired = true;
            }
        }
        
        if ($isExpired) {
            $_SESSION['error_message'] = "Pesanan ini sudah kadaluarsa (lebih dari 24 jam).";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Check if snap_token exists
        if (!empty($order['snap_token'])) {
            $snapToken = $order['snap_token'];
            
            // Return JSON response for AJAX
            if (isset($_POST['ajax_request'])) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'snap_token' => $snapToken,
                    'order_id' => $orderId,
                    'order_number' => $order['order_number']
                ]);
                exit;
            } else {
                ?>
                <!DOCTYPE html>
                <html lang="id">
                <head>
                    <meta charset="UTF-8">
                    <meta name="viewport" content="width=device-width, initial-scale=1.0">
                    <title>Pembayaran - Nexus Figura Shop</title>
                    <!-- Font Awesome -->
                    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
                    <script type="text/javascript" 
                            src="https://app.sandbox.midtrans.com/snap/snap.js" 
                            data-client-key="<?php echo $midtransClientKey; ?>"></script>
                    <style>
                        body {
                            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
                            min-height: 100vh;
                            display: flex;
                            justify-content: center;
                            align-items: center;
                            margin: 0;
                            padding: 20px;
                        }
                        .container {
                            background: white;
                            border-radius: 15px;
                            padding: 40px;
                            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
                            text-align: center;
                            max-width: 500px;
                            width: 100%;
                        }
                        .loading {
                            font-size: 18px;
                            color: #2c3e50;
                            margin-bottom: 20px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            gap: 10px;
                        }
                        .spinner {
                            width: 50px;
                            height: 50px;
                            border: 5px solid #f0f0f0;
                            border-top-color: #8b6f47;
                            border-radius: 50%;
                            animation: spin 1s linear infinite;
                        }
                        /* ========== NOTIFICATION STYLES ========== */
                        .notification-wrapper {
                            position: relative;
                            margin-right: 15px;
                        }

                        .notification-bell {
                            position: relative;
                            background: #8b6f47;
                            color: white;
                            width: 45px;
                            height: 45px;
                            border-radius: 50%;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 20px;
                            cursor: pointer;
                            transition: all 0.3s ease;
                            box-shadow: 0 4px 12px rgba(139, 111, 71, 0.3);
                        }

                        .notification-bell:hover {
                            background: #a68968;
                            transform: scale(1.1);
                            box-shadow: 0 6px 20px rgba(139, 111, 71, 0.4);
                        }

                        .notification-badge {
                            position: absolute;
                            top: -5px;
                            right: -5px;
                            background: #ff4757;
                            color: white;
                            border-radius: 50%;
                            width: 20px;
                            height: 20px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 11px;
                            font-weight: bold;
                            animation: pulse 2s infinite;
                        }

                        @keyframes pulse {
                            0% { transform: scale(1); }
                            50% { transform: scale(1.1); }
                            100% { transform: scale(1); }
                        }

                        /* Notification Panel */
                        .notification-panel {
                            display: none;
                            position: absolute;
                            top: 60px;
                            right: 0;
                            width: 400px;
                            max-width: 90vw;
                            background: white;
                            border-radius: 15px;
                            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
                            z-index: 1001;
                            overflow: hidden;
                        }

                        .notification-panel.active {
                            display: block;
                            animation: slideDown 0.3s ease;
                        }

                        @keyframes slideDown {
                            from {
                                opacity: 0;
                                transform: translateY(-20px);
                            }
                            to {
                                opacity: 1;
                                transform: translateY(0);
                            }
                        }

                        .notification-header {
                            padding: 20px;
                            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
                            color: white;
                            display: flex;
                            justify-content: space-between;
                            align-items: center;
                        }

                        .notification-header h3 {
                            margin: 0;
                            font-size: 18px;
                            display: flex;
                            align-items: center;
                            gap: 10px;
                        }

                        .notification-list {
                            max-height: 400px;
                            overflow-y: auto;
                            padding: 10px 0;
                        }

                        .notification-item {
                            padding: 15px 20px;
                            border-bottom: 1px solid #f0f0f0;
                            display: flex;
                            gap: 15px;
                            transition: all 0.3s ease;
                            background: white;
                        }

                        .notification-item:hover {
                            background: #f9f9f9;
                        }

                        .notification-item.processing {
                            border-left: 4px solid #2196f3;
                        }

                        .notification-item.shipped {
                            border-left: 4px solid #ff9800;
                        }

                        .notification-item.delivered {
                            border-left: 4px solid #4caf50;
                        }

                        .notification-icon {
                            width: 40px;
                            height: 40px;
                            border-radius: 50%;
                            background: #f5f5f5;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 18px;
                            color: #8b6f47;
                            flex-shrink: 0;
                        }

                        .notification-item.processing .notification-icon {
                            background: #e3f2fd;
                            color: #2196f3;
                        }

                        .notification-item.shipped .notification-icon {
                            background: #fff3e0;
                            color: #ff9800;
                        }

                        .notification-item.delivered .notification-icon {
                            background: #e8f5e9;
                            color: #4caf50;
                        }

                        .notification-content {
                            flex: 1;
                            min-width: 0;
                        }

                        .notification-message {
                            font-size: 14px;
                            line-height: 1.4;
                            color: #333;
                            margin-bottom: 8px;
                            font-weight: 500;
                        }

                        .notification-time {
                            font-size: 12px;
                            color: #666;
                            display: flex;
                            align-items: center;
                            gap: 5px;
                            margin-bottom: 10px;
                        }

                        .notification-actions {
                            display: flex;
                            gap: 10px;
                            margin-top: 8px;
                        }

                        .btn-notification-ok {
                            padding: 6px 12px;
                            background: #8b6f47;
                            color: white;
                            border-radius: 5px;
                            font-size: 12px;
                            text-decoration: none;
                            display: inline-flex;
                            align-items: center;
                            gap: 5px;
                            transition: all 0.3s ease;
                        }

                        .btn-notification-ok:hover {
                            background: #a68968;
                            transform: translateY(-2px);
                        }

                        .btn-notification-detail {
                            padding: 6px 12px;
                            background: #f0f0f0;
                            color: #333;
                            border-radius: 5px;
                            font-size: 12px;
                            text-decoration: none;
                            display: inline-flex;
                            align-items: center;
                            gap: 5px;
                            transition: all 0.3s ease;
                        }

                        .btn-notification-detail:hover {
                            background: #e0e0e0;
                            transform: translateY(-2px);
                        }

                        .notification-empty {
                            padding: 40px 20px;
                            text-align: center;
                            color: #999;
                        }

                        .notification-empty i {
                            font-size: 48px;
                            margin-bottom: 15px;
                            opacity: 0.5;
                        }

                        .notification-footer {
                            padding: 15px 20px;
                            border-top: 1px solid #f0f0f0;
                            text-align: center;
                        }

                        .btn-view-all {
                            padding: 10px 20px;
                            background: #f8f9fa;
                            color: #8b6f47;
                            border-radius: 25px;
                            text-decoration: none;
                            font-size: 14px;
                            font-weight: 600;
                            display: inline-flex;
                            align-items: center;
                            gap: 8px;
                            transition: all 0.3s ease;
                        }

                        .btn-view-all:hover {
                            background: #8b6f47;
                            color: white;
                            transform: translateY(-2px);
                        }

                        /* Notification Toast (untuk auto-show) */
                        .notification-toast {
                            position: fixed;
                            top: 100px;
                            right: 30px;
                            background: white;
                            border-radius: 10px;
                            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
                            padding: 20px;
                            z-index: 9999;
                            max-width: 350px;
                            display: none;
                            animation: slideInRight 0.5s ease;
                            border-left: 4px solid #8b6f47;
                        }

                        .notification-toast.show {
                            display: block;
                        }

                        .notification-toast .toast-header {
                            display: flex;
                            align-items: center;
                            gap: 10px;
                            margin-bottom: 10px;
                        }

                        .notification-toast .toast-icon {
                            width: 35px;
                            height: 35px;
                            border-radius: 50%;
                            background: #e8f5e9;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            color: #4caf50;
                            font-size: 16px;
                        }

                        .notification-toast .toast-title {
                            font-weight: 600;
                            color: #333;
                            font-size: 16px;
                        }

                        .notification-toast .toast-message {
                            font-size: 14px;
                            color: #666;
                            line-height: 1.4;
                            margin-bottom: 15px;
                        }

                        .notification-toast .toast-actions {
                            display: flex;
                            gap: 10px;
                            justify-content: flex-end;
                        }

                        @keyframes slideInRight {
                            from {
                                transform: translateX(100%);
                                opacity: 0;
                            }
                            to {
                                transform: translateX(0);
                                opacity: 1;
                            }
                        }

                        @keyframes slideOutRight {
                            from {
                                transform: translateX(0);
                                opacity: 1;
                            }
                            to {
                                transform: translateX(100%);
                                opacity: 0;
                            }
                        }


                        @keyframes spin {
                            to { transform: rotate(360deg); }
                        }
                        .info {
                            background: #f8f9fa;
                            padding: 15px;
                            border-radius: 10px;
                            margin: 20px 0;
                            font-size: 14px;
                            color: #666;
                            display: flex;
                            flex-direction: column;
                            gap: 8px;
                            align-items: center;
                        }
                        .info i {
                            color: #8b6f47;
                            font-size: 20px;
                        }
                        /* Responsive */
                        @media (max-width: 768px) {
                            .notification-panel {
                                width: 90vw;
                                right: -10px;
                            }
                            
                            .notification-toast {
                                right: 20px;
                                left: 20px;
                                max-width: calc(100% - 40px);
                            }
                        }
                    </style>
                </head>
                <body>
                    <div class="container">
                        <h2 style="color: #2c3e50; margin-bottom: 20px; display: flex; align-items: center; justify-content: center; gap: 10px;">
                            <i class="fas fa-credit-card"></i> Memproses Pembayaran
                        </h2>
                        <div class="spinner"></div>
                        <div class="loading">
                            <i class="fas fa-spinner fa-spin"></i>
                            <span>Mengarahkan ke halaman pembayaran...</span>
                        </div>
                        <div class="info">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-receipt"></i>
                                <span>Order: <?php echo htmlspecialchars($order['order_number']); ?></span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-money-bill-wave"></i>
                                <span>Total: Rp <?php echo number_format($order['total_price'], 0, ',', '.'); ?></span>
                            </div>
                        </div>
                        <p style="color: #666; font-size: 14px; margin: 15px 0;">Jika tidak dialihkan otomatis, klik tombol di bawah:</p>
                        <button id="manualPayBtn" style="
                            padding: 12px 25px;
                            background: #8b6f47;
                            color: white;
                            border: none;
                            border-radius: 8px;
                            font-weight: 600;
                            cursor: pointer;
                            margin-top: 10px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            gap: 10px;
                            width: 100%;
                        ">
                            <i class="fas fa-credit-card"></i> Bayar Sekarang
                        </button>
                    </div>
                    
                    <script>
                        function isSnapLoaded() {
                            return typeof snap !== 'undefined' && typeof snap.pay === 'function';
                        }
                        
                        function waitForSnap(callback) {
                            let attempts = 0;
                            const maxAttempts = 30;
                            
                            function check() {
                                attempts++;
                                
                                if (isSnapLoaded()) {
                                    console.log('✅ Snap.js loaded after', attempts, 'attempts');
                                    callback(true);
                                } else if (attempts >= maxAttempts) {
                                    console.warn('⚠️ Snap.js not loaded after', maxAttempts, 'attempts');
                                    callback(false);
                                } else {
                                    setTimeout(check, 250);
                                }
                            }
                            
                            check();
                        }
                        
                        function initiatePayment() {
                            const snapToken = '<?php echo $snapToken; ?>';
                            
                            if (!isSnapLoaded()) {
                                waitForSnap(function(snapLoaded) {
                                    if (snapLoaded) {
                                        openSnapPayment(snapToken);
                                    } else {
                                        openVTWebFallback(snapToken);
                                    }
                                });
                            } else {
                                openSnapPayment(snapToken);
                            }
                        }
                        
                        function openSnapPayment(snapToken) {
                            snap.pay(snapToken, {
                                onSuccess: function(result) {
                                    console.log('Payment success:', result);
                                    alert('✅ Pembayaran berhasil!');
                                    window.location.href = '/NexusFigure/pages/purchase-history.php';
                                },
                                onPending: function(result) {
                                    console.log('Payment pending:', result);
                                    alert('⏳ Pembayaran pending...');
                                    window.location.href = '/NexusFigure/pages/purchase-history.php';
                                },
                                onError: function(result) {
                                    console.log('Payment error:', result);
                                    alert('❌ Pembayaran gagal: ' + (result.status_message || 'Error'));
                                    window.location.href = '/NexusFigure/pages/purchase-history.php';
                                },
                                onClose: function() {
                                    console.log('Payment popup closed');
                                    alert('⚠️ Anda menutup popup pembayaran');
                                    window.location.href = '/NexusFigure/pages/purchase-history.php';
                                }
                            });
                        }
                        
                        function openVTWebFallback(snapToken) {
                            const vtwebUrl = 'https://app.sandbox.midtrans.com/snap/v2/vtweb/' + snapToken;
                            const paymentWindow = window.open(vtwebUrl, 'midtrans_payment', 
                                'width=500,height=700,scrollbars=yes,resizable=yes');
                            
                            if (paymentWindow) {
                                const checkWindow = setInterval(() => {
                                    if (paymentWindow.closed) {
                                        clearInterval(checkWindow);
                                        window.location.href = '/NexusFigure/pages/purchase-history.php';
                                    }
                                }, 1000);
                            } else {
                                alert('⚠️ Popup diblokir! Mengarahkan ke halaman pembayaran...');
                                window.location.href = vtwebUrl;
                            }
                        }
                        
                        setTimeout(initiatePayment, 1000);
                        
                        document.getElementById('manualPayBtn').addEventListener('click', initiatePayment);
                    </script>
                </body>
                </html>
                <?php
                exit;
            }
        } else {
            // Create new snap token
            require_once '../midtrans_config.php';
            
            $stmt = $conn->prepare("
                SELECT o.*, p.nama_produk 
                FROM orders o 
                LEFT JOIN produk p ON o.id_produk = p.id_produk 
                WHERE o.id_order = ? AND o.id_account = ?
            ");
            $stmt->bind_param("ii", $orderId, $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            $orderDetails = $result->fetch_assoc();
            
            if ($orderDetails) {
                // Check if order is already paid
                $paymentStatus = strtolower($orderDetails['payment_status']);
                if (in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed'])) {
                    $_SESSION['error_message'] = "Pesanan ini sudah dibayar.";
                    header("Location: /NexusFigure/pages/purchase-history.php");
                    exit;
                }
                
                // Check if order is expired
                if (in_array($paymentStatus, ['expired', 'cancel', 'deny', 'failure'])) {
                    $_SESSION['error_message'] = "Pesanan ini sudah kadaluarsa atau gagal.";
                    header("Location: /NexusFigure/pages/purchase-history.php");
                    exit;
                }
                
                // Cek timer 24 jam
                $isExpired = false;
                if (!empty($orderDetails['expiry_time'])) {
                    $expiryTime = strtotime($orderDetails['expiry_time']);
                    $currentTime = time();
                    if ($currentTime > $expiryTime) {
                        $isExpired = true;
                    }
                } else {
                    // Fallback: cek jika order lebih dari 24 jam
                    $orderTime = strtotime($orderDetails['created_at'] ?? 'now');
                    $currentTime = time();
                    if (($currentTime - $orderTime) > (24 * 3600)) {
                        $isExpired = true;
                    }
                }
                
                if ($isExpired) {
                    $_SESSION['error_message'] = "Pesanan ini sudah kadaluarsa (lebih dari 24 jam).";
                    header("Location: /NexusFigure/pages/purchase-history.php");
                    exit;
                }
                
                $transaction_details = array(
                    'order_id' => $orderDetails['order_number'],
                    'gross_amount' => $orderDetails['total_price'],
                );
                
                $customer_details = array(
                    'first_name'    => $orderDetails['full_name'],
                    'email'         => $orderDetails['email'],
                    'phone'         => $orderDetails['phone'],
                    'billing_address'  => array(
                        'first_name'    => $orderDetails['full_name'],
                        'address'       => $orderDetails['address'],
                        'city'          => $orderDetails['city'],
                        'postal_code'   => $orderDetails['postal_code'],
                        'country_code'  => 'IDN'
                    ),
                    'shipping_address' => array(
                        'first_name'    => $orderDetails['full_name'],
                        'address'       => $orderDetails['address'],
                        'city'          => $orderDetails['city'],
                        'postal_code'   => $orderDetails['postal_code'],
                        'country_code'  => 'IDN'
                    )
                );
                
                $item_details = array();
                if ($orderDetails['id_produk']) {
                    $item_details[] = array(
                        'id'        => $orderDetails['id_produk'],
                        'price'     => $orderDetails['total_price'],
                        'quantity'  => 1,
                        'name'      => $orderDetails['nama_produk'] ?? 'Product'
                    );
                }
                
                $transaction_data = array(
                    'transaction_details' => $transaction_details,
                    'customer_details'    => $customer_details,
                    'item_details'        => $item_details,
                    'expiry'              => array(
                        'unit'      => 'hour',
                        'duration'  => 24
                    )
                );
                
                try {
                    $snapToken = \Midtrans\Snap::getSnapToken($transaction_data);
                    
                    // Update snap_token dan set expiry_time 24 jam dari sekarang
                    $updateStmt = $conn->prepare("UPDATE orders SET snap_token = ?, expiry_time = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id_order = ?");
                    $updateStmt->bind_param("si", $snapToken, $orderId);
                    $updateStmt->execute();
                    $updateStmt->close();
                    
                    if (isset($_POST['ajax_request'])) {
                        header('Content-Type: application/json');
                        echo json_encode([
                            'success' => true,
                            'snap_token' => $snapToken,
                            'order_id' => $orderId,
                            'order_number' => $orderDetails['order_number']
                        ]);
                        exit;
                    } else {
                        $_SESSION['new_snap_token'] = $snapToken;
                        $_SESSION['pay_order_id'] = $orderId;
                        header("Location: /NexusFigure/pages/purchase-history.php?pay_order=" . $orderId);
                        exit;
                    }
                    
                } catch (Exception $e) {
                    error_log("Midtrans error: " . $e->getMessage());
                    $_SESSION['error_message'] = "Gagal membuat token pembayaran: " . $e->getMessage();
                    header("Location: /NexusFigure/pages/purchase-history.php");
                    exit;
                }
            } else {
                $_SESSION['error_message'] = "Detail pesanan tidak ditemukan.";
                header("Location: /NexusFigure/pages/purchase-history.php");
                exit;
            }
        }
    } else {
        $_SESSION['error_message'] = "Pesanan tidak ditemukan.";
        header("Location: /NexusFigure/pages/purchase-history.php");
        exit;
    }
}

// Handle cancel order request (untuk yang belum dibayar) DENGAN TIMER 24 JAM
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $orderId = $_POST['order_id'];
    
    $checkStmt = $conn->prepare("SELECT id_order, order_number, order_status, payment_status, snap_token, created_at, expiry_time FROM orders WHERE id_order = ? AND id_account = ?");
    $checkStmt->bind_param("ii", $orderId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $order = $checkResult->fetch_assoc();
        
        // Check if order is already paid
        $paymentStatus = strtolower($order['payment_status']);
        if (in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed'])) {
            $_SESSION['error_message'] = "Pesanan sudah dibayar. Gunakan fitur 'Minta Pembatalan'.";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        // Cek apakah order sudah expired (lebih dari 24 jam)
        $isExpired = false;
        if (!empty($order['expiry_time'])) {
            $expiryTime = strtotime($order['expiry_time']);
            $currentTime = time();
            if ($currentTime > $expiryTime) {
                $isExpired = true;
            }
        } else {
            // Fallback: cek jika order lebih dari 24 jam
            $orderTime = strtotime($order['created_at'] ?? 'now');
            $currentTime = time();
            if (($currentTime - $orderTime) > (24 * 3600)) {
                $isExpired = true;
            }
        }
        
        if ($isExpired) {
            $_SESSION['error_message'] = "Pesanan sudah kadaluarsa (lebih dari 24 jam).";
            header("Location: /NexusFigure/pages/purchase-history.php");
            exit;
        }
        
        if (in_array($order['payment_status'], ['waiting_payment'])) {
            
            $updateStmt = $conn->prepare("UPDATE orders SET order_status = 'cancelled', payment_status = 'cancelled', cancelled_at = NOW() WHERE id_order = ?");
            $updateStmt->bind_param("i", $orderId);
            
            if ($updateStmt->execute()) {
                // Kembalikan stok produk
                returnStockOnCancel($orderId);
                
                $_SESSION['success_message'] = "Pesanan berhasil dibatalkan. Stok produk telah dikembalikan.";
            } else {
                $_SESSION['error_message'] = "Gagal membatalkan pesanan.";
            }
            $updateStmt->close();
        } else {
            $_SESSION['error_message'] = "Pesanan tidak dapat dibatalkan karena status sudah berubah.";
        }
    } else {
        $_SESSION['error_message'] = "Pesanan tidak ditemukan.";
    }
    
    $checkStmt->close();
    
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

// `returnStockOnCancel` is provided by `inc/order_helpers.php` (included above)

// Handle check payment status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['check_payment'])) {
    $orderId = $_POST['order_id'];
    
    header('Content-Type: application/json');
    
    $stmt = $conn->prepare("SELECT order_number, snap_token, payment_status, order_status, expiry_time, created_at, cancel_request, cancel_approved_at FROM orders WHERE id_order = ? AND id_account = ?");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $order = $result->fetch_assoc();
    $stmt->close();
    
    if ($order) {
        // Cek apakah order sudah expired
        $isExpired = false;
        $remainingTime = 0;
        
        if (!empty($order['expiry_time'])) {
            $expiryTime = strtotime($order['expiry_time']);
            $currentTime = time();
            if ($currentTime > $expiryTime) {
                $isExpired = true;
            } else {
                $remainingTime = $expiryTime - $currentTime;
            }
        } else {
            // Fallback: cek jika order lebih dari 24 jam
            $orderTime = strtotime($order['created_at'] ?? 'now');
            $currentTime = time();
            $elapsedTime = $currentTime - $orderTime;
            if ($elapsedTime > (24 * 3600)) {
                $isExpired = true;
            } else {
                $remainingTime = (24 * 3600) - $elapsedTime;
            }
        }
        
        // Normalize status for client: if admin already marked order as completed, treat as completed
        $effectivePaymentStatus = $order['payment_status'];
        if (!empty($order['order_status']) && strtolower($order['order_status']) === 'completed') {
            $effectivePaymentStatus = 'completed';
        }

        // Provide a display_status to align with page rendering logic
$displayStatus = 'other';
if ($order['cancel_request'] == 1 && $order['order_status'] === 'cancel_requested') {
    $displayStatus = 'cancel_requested';
} elseif ($order['cancel_request'] == 1 && $order['order_status'] === 'cancelled' && !empty($order['cancel_approved_at'])) {
    $displayStatus = 'cancelled_approved';
} elseif (in_array(strtolower($order['payment_status']), ['paid','settlement','capture']) || strtolower($order['order_status']) === 'completed') {
    $displayStatus = 'completed';
} elseif (in_array(strtolower($order['payment_status']), ['waiting_payment','pending']) || strtolower($order['order_status']) === 'pending') {
    $displayStatus = 'waiting_payment';
} elseif (strtolower($order['payment_status']) === 'challenge' || strtolower($order['order_status']) === 'challenge') {
    $displayStatus = 'challenge';
} elseif (in_array(strtolower($order['payment_status']), ['expired','expire']) || strtolower($order['order_status']) === 'expired') {
    $displayStatus = 'expired';
} elseif (in_array(strtolower($order['payment_status']), ['cancelled','cancel']) || in_array(strtolower($order['order_status']), ['cancelled','denied'])) {
    $displayStatus = 'cancelled';
}

        echo json_encode([
            'success' => true,
            'payment_status' => $effectivePaymentStatus,
            'order_status' => $order['order_status'],
            'display_status' => $displayStatus,
            'cancel_request' => $order['cancel_request'],
            'cancel_approved_at' => $order['cancel_approved_at'],
            'is_expired' => $isExpired,
            'remaining_time' => $remainingTime,
            'message' => 'Status pembayaran: ' . $effectivePaymentStatus
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Order not found'
        ]);
    }
    exit;
}

// Handle webhook notification from Midtrans (callback)
if (isset($_GET['callback'])) {
    // Get the latest orders to check status
    
    // Check for orders that need status update
    $checkStmt = $conn->prepare("
        SELECT id_order, order_number, payment_status, expiry_time, created_at 
        FROM orders 
        WHERE id_account = ? 
        AND payment_status IN ('waiting_payment', 'pending')
        AND TIMESTAMPDIFF(HOUR, created_at, NOW()) <= 48
    ");
    $checkStmt->bind_param("i", $userId);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    
    while ($order = $result->fetch_assoc()) {
        $orderId = $order['id_order'];
        
        // Cek apakah order sudah expired berdasarkan expiry_time atau 24 jam
        $isExpired = false;
        if (!empty($order['expiry_time'])) {
            $expiryTime = strtotime($order['expiry_time']);
            $currentTime = time();
            if ($currentTime > $expiryTime) {
                $isExpired = true;
            }
        } else {
            // Fallback: cek jika order lebih dari 24 jam
            $orderTime = strtotime($order['created_at'] ?? 'now');
            $currentTime = time();
            if (($currentTime - $orderTime) > (24 * 3600)) {
                $isExpired = true;
            }
        }
        
        if ($isExpired) {
            // Mark as expired
            $updateStmt = $conn->prepare("
                UPDATE orders 
                SET payment_status = 'expired', order_status = 'expired' 
                WHERE id_order = ? AND payment_status IN ('waiting_payment', 'pending')
            ");
            $updateStmt->bind_param("i", $orderId);
            $updateStmt->execute();
            $updateStmt->close();
            
            // Kembalikan stok untuk order yang expired
            returnStockOnCancel($orderId);
        }
    }
    
    $checkStmt->close();
    
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

// Handle payment status update from Midtrans webhook
if (isset($_POST['payment_type'])) {
    // This is a Midtrans notification
    $orderId = $_POST['order_id'] ?? '';
    $transactionStatus = $_POST['transaction_status'] ?? '';
    $fraudStatus = $_POST['fraud_status'] ?? '';
    
    // Find order by order_number
    $stmt = $conn->prepare("SELECT id_order, id_account FROM orders WHERE order_number = ?");
    $stmt->bind_param("s", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $orderData = $result->fetch_assoc();
        $dbOrderId = $orderData['id_order'];
        $accountId = $orderData['id_account'];
        
        // Update payment status based on Midtrans status
        $paymentStatus = 'pending';
        $orderStatus = 'pending';
        
        switch ($transactionStatus) {
            case 'capture':
                if ($fraudStatus == 'challenge') {
                    $paymentStatus = 'challenge';
                    $orderStatus = 'pending';
                } else if ($fraudStatus == 'accept') {
                    $paymentStatus = 'paid';
                    $orderStatus = 'pending'; // ✅ FIXED: Tetap pending, bukan paid
                }
                break;
            case 'settlement':
                $paymentStatus = 'paid';
                $orderStatus = 'pending'; // ✅ FIXED: Tetap pending, menunggu admin proses
                break;
            case 'pending':
                $paymentStatus = 'pending';
                $orderStatus = 'pending';
                break;
            case 'deny':
                $paymentStatus = 'denied';
                $orderStatus = 'cancelled';
                // Kembalikan stok untuk order denied
                returnStockOnCancel($dbOrderId);
                break;
            case 'expire':
                $paymentStatus = 'expired';
                $orderStatus = 'expired';
                // Kembalikan stok untuk order expired
                returnStockOnCancel($dbOrderId);
                break;
            case 'cancel':
                $paymentStatus = 'cancelled';
                $orderStatus = 'cancelled';
                // Kembalikan stok untuk order cancelled
                returnStockOnCancel($dbOrderId);
                break;
        }
        
        $updateStmt = $conn->prepare("UPDATE orders SET payment_status = ?, order_status = ?, updated_at = NOW() WHERE id_order = ?");
        $updateStmt->bind_param("ssi", $paymentStatus, $orderStatus, $dbOrderId);
        $updateStmt->execute();
        $updateStmt->close();
    }
    
    $stmt->close();
    
    // Respond to Midtrans
    echo "OK";
    exit;
}

// Auto-update expired orders dan kembalikan stok - DENGAN TIMER 24 JAM
// Cari orders yang sudah expired (>24 jam) dan masih pending
// Gunakan expiry_time jika ada, jika tidak gunakan created_at + 24 jam
$getExpiredOrdersStmt = $conn->prepare("
    SELECT id_order, expiry_time, created_at 
    FROM orders 
    WHERE id_account = ? 
    AND payment_status IN ('waiting_payment', 'pending') 
    AND (
        (expiry_time IS NOT NULL AND expiry_time < NOW()) OR 
        (expiry_time IS NULL AND TIMESTAMPDIFF(HOUR, created_at, NOW()) >= 24)
    )
");
$getExpiredOrdersStmt->bind_param("i", $userId);
$getExpiredOrdersStmt->execute();
$expiredOrdersResult = $getExpiredOrdersStmt->get_result();
$expiredOrderIds = [];

while ($row = $expiredOrdersResult->fetch_assoc()) {
    $expiredOrderIds[] = $row['id_order'];
}
$getExpiredOrdersStmt->close();

// Update status orders yang expired dan kembalikan stok
if (!empty($expiredOrderIds)) {
    // Update status order menjadi expired
    foreach ($expiredOrderIds as $orderId) {
        $updateStmt = $conn->prepare("
            UPDATE orders 
            SET payment_status = 'expired', 
                order_status = 'expired', 
                updated_at = NOW() 
            WHERE id_order = ?
        ");
        $updateStmt->bind_param("i", $orderId);
        $updateStmt->execute();
        $updateStmt->close();
        
        // Kembalikan stok untuk order yang expired
        returnStockOnCancel($orderId);
    }
}

// Get cart and wishlist counts
$cartCount = 0;
$wishlistCount = 0;

// Cart count
$cartStmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE id_account = ?");
if ($cartStmt) {
    $cartStmt->bind_param("i", $userId);
    $cartStmt->execute();
    $cartResult = $cartStmt->get_result();
    if ($cartResult->num_rows > 0) {
        $cartRow = $cartResult->fetch_assoc();
        $cartCount = $cartRow['count'];
    }
    $cartStmt->close();
}

// Wishlist count
$wishlistStmt = $conn->prepare("SELECT COUNT(*) as count FROM wishlist WHERE id_account = ?");
if ($wishlistStmt) {
    $wishlistStmt->bind_param("i", $userId);
    $wishlistStmt->execute();
    $wishlistResult = $wishlistStmt->get_result();
    if ($wishlistResult->num_rows > 0) {
        $wishlistRow = $wishlistResult->fetch_assoc();
        $wishlistCount = $wishlistRow['count'];
    }
    $wishlistStmt->close();
}

// Ganti bagian query order items yang ada (sekitar baris 1000-1100) dengan kode berikut:

// Get purchase history with detailed status check - DENGAN EXPIRY TIME
$query = "SELECT 
            o.id_order AS id_transaksi,
            o.order_number,
            o.created_at AS tanggal_transaksi,
            o.expiry_time,
            o.total_price AS total_harga,
            o.payment_status AS status_pembayaran,
            o.payment_method AS metode_pembayaran,
            o.order_status,
            o.cancel_request,
            o.cancel_request_reason,
            o.cancel_request_at,
            o.cancel_approved_at,
            o.cancel_reason,
            o.full_name,
            o.address,
            o.city,
            o.province,
            o.postal_code,
            o.phone,
            o.email,
            o.notes,
            o.snap_token,
            o.shipping_cost,
            TIMESTAMPDIFF(MINUTE, o.created_at, NOW()) as minutes_since_created,
            CASE 
                WHEN o.cancel_request = 1 AND o.order_status = 'cancel_requested' THEN 'cancel_requested'
                WHEN o.cancel_request = 1 AND o.order_status = 'cancelled' AND o.cancel_approved_at IS NOT NULL THEN 'cancelled_approved'
                WHEN o.order_status = 'completed' THEN 'completed'
                WHEN o.payment_status IN ('paid', 'settlement', 'capture') THEN 'paid'
                WHEN o.payment_status IN ('waiting_payment') OR o.order_status = 'pending' THEN 'waiting_payment'
                WHEN o.payment_status IN ('challenge') OR o.order_status = 'challenge' THEN 'challenge'
                WHEN o.payment_status IN ('expired', 'expire') OR o.order_status = 'expired' THEN 'expired'
                WHEN o.payment_status IN ('cancelled', 'cancel') OR o.order_status IN ('cancelled', 'denied') THEN 'cancelled'
                ELSE 'other'
            END as display_status,
            CASE 
                WHEN o.expiry_time IS NOT NULL THEN 
                    TIMESTAMPDIFF(MINUTE, NOW(), o.expiry_time)
                ELSE 
                    1440 - TIMESTAMPDIFF(MINUTE, o.created_at, NOW())
            END as minutes_remaining
          FROM orders o
          WHERE o.id_account = ?
          ORDER BY 
            CASE 
                WHEN o.order_status = 'cancelled' THEN 3
                WHEN o.payment_status = 'expired' THEN 2
                WHEN o.order_status = 'cancel_requested' THEN 1
                WHEN o.payment_status IN ('waiting_payment') THEN 0
                ELSE 1
            END,
            o.created_at DESC";

$stmt = $conn->prepare($query);
if (!$stmt) {
    error_log("❌ Error preparing query: " . $conn->error);
    die("Error preparing query: " . $conn->error);
}

$stmt->bind_param("i", $userId);
if (!$stmt->execute()) {
    error_log("❌ Error executing query: " . $stmt->error);
    die("Error executing query: " . $stmt->error);
}

$result = $stmt->get_result();

$activePurchases = [];
$expiredPurchases = [];
$cancelledPurchases = [];

while ($row = $result->fetch_assoc()) {
    $transId = $row['id_transaksi'];
    
    $orderData = [
        'id_transaksi' => $row['id_transaksi'],
        'order_number' => $row['order_number'],
        'tanggal_transaksi' => $row['tanggal_transaksi'],
        'total_harga' => $row['total_harga'],
        'status_pembayaran' => $row['status_pembayaran'],
        'display_status' => $row['display_status'],
        'metode_pembayaran' => $row['metode_pembayaran'],
        'order_status' => $row['order_status'],
        'cancel_request' => $row['cancel_request'],
        'cancel_request_reason' => $row['cancel_request_reason'],
        'cancel_request_at' => $row['cancel_request_at'],
        'cancel_approved_at' => $row['cancel_approved_at'],
        'cancel_reason' => $row['cancel_reason'],
        'full_name' => $row['full_name'],
        'address' => $row['address'],
        'city' => $row['city'],
        'province' => $row['province'],
        'postal_code' => $row['postal_code'],
        'phone' => $row['phone'],
        'email' => $row['email'],
        'notes' => $row['notes'],
        'snap_token' => $row['snap_token'],
        'shipping_cost' => $row['shipping_cost'],
        'minutes_since_created' => $row['minutes_since_created'],
        'minutes_remaining' => $row['minutes_remaining'],
        'items' => []
    ];
    
    // ============ PERBAIKAN: AMBIL ORDER ITEMS ============
    error_log("=== FETCHING ORDER ITEMS FOR ORDER ID: " . $transId . " ===");
    
    // Query order_items dengan LEFT JOIN ke produk
    $itemsStmt = $conn->prepare("
        SELECT 
            oi.id_order_item,
            oi.id_produk,
            oi.product_name,
            oi.quantity,
            oi.unit_price,
            oi.subtotal,
            p.gambar,
            p.nama_produk,
            p.harga as harga_produk,
            r.rating as user_rating,
            r.review as user_review,
            r.created_at as rated_date
        FROM order_items oi
        LEFT JOIN produk p ON oi.id_produk = p.id_produk
        LEFT JOIN ratings r ON oi.id_order = r.id_order 
            AND oi.id_produk = r.id_produk 
            AND r.id_account = ?
        WHERE oi.id_order = ?
        ORDER BY oi.id_order_item ASC
    ");
    
    if ($itemsStmt) {
        $itemsStmt->bind_param("ii", $userId, $transId);
        
        if ($itemsStmt->execute()) {
            $itemsResult = $itemsStmt->get_result();
            
            if ($itemsResult->num_rows > 0) {
                while ($itemRow = $itemsResult->fetch_assoc()) {
                    // Gunakan nama dari order_items, fallback ke produk
                    $productName = $itemRow['product_name'] ?: $itemRow['nama_produk'];
                    
                    // Pastikan ada nilai default untuk gambar
                    if (empty($itemRow['gambar'])) {
                        $itemRow['gambar'] = '';
                    }
                    
                    $orderData['items'][] = [
                        'id_produk' => $itemRow['id_produk'],
                        'nama_produk' => $productName,
                        'gambar' => $itemRow['gambar'],
                        'quantity' => $itemRow['quantity'],
                        'harga_satuan' => $itemRow['unit_price'],
                        'subtotal' => $itemRow['subtotal'],
                        'has_rating' => !empty($itemRow['user_rating']), // FIXED
                        'rating' => $itemRow['user_rating'] ?? null,
                        'review' => $itemRow['user_review'] ?? null,
                        'rated_at' => $itemRow['rated_date'] ?? null
                    ];
                    
                    error_log("✅ Item loaded: {$productName} x{$itemRow['quantity']}");
                }
                error_log("✅ Found " . count($orderData['items']) . " items from order_items");
            } else {
                error_log("⚠️ No items found in order_items for order ID: $transId");
            }
        } else {
            error_log("❌ Query execution failed: " . $itemsStmt->error);
        }
        
        $itemsStmt->close();
    } else {
        error_log("❌ Failed to prepare items statement: " . $conn->error);
    }
    
    // Fallback: Jika tidak ada items dari order_items, coba dari items_data JSON
    if (empty($orderData['items'])) {
        error_log("⚠️ Trying items_data JSON fallback for order $transId...");
        
        // Ambil items_data dari order
        $jsonStmt = $conn->prepare("SELECT items_data FROM orders WHERE id_order = ?");
        if ($jsonStmt) {
            $jsonStmt->bind_param("i", $transId);
            $jsonStmt->execute();
            $jsonResult = $jsonStmt->get_result();
            
            if ($jsonResult->num_rows > 0) {
                $jsonRow = $jsonResult->fetch_assoc();
                $itemsData = json_decode($jsonRow['items_data'], true);
                
                if (is_array($itemsData) && !empty($itemsData)) {
                    foreach ($itemsData as $item) {
                        $productId = $item['id_produk'] ?? $item['product_id'] ?? 0;
                        
                        // Ambil data produk dari database dengan JOIN kategori
                        if ($productId > 0) {
                            $prodStmt = $conn->prepare("
                                SELECT p.nama_produk, p.gambar, p.harga, p.id_kategori, COALESCE(k.nama_kategori, 'Tidak ada kategori') as kategori 
                                FROM produk p 
                                LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
                                WHERE p.id_produk = ?
                            ");
                            $prodStmt->bind_param("i", $productId);
                            $prodStmt->execute();
                            $prodResult = $prodStmt->get_result();
                            
                            if ($prodResult->num_rows > 0) {
                                $prodData = $prodResult->fetch_assoc();
                                
                                $orderData['items'][] = [
                                    'id_produk' => $productId,
                                    'nama_produk' => $prodData['nama_produk'],
                                    'gambar' => $prodData['gambar'],
                                    'kategori' => $prodData['kategori'],
                                    'quantity' => $item['quantity'] ?? 1,
                                    'harga_satuan' => $item['price'] ?? $prodData['harga'],
                                    'subtotal' => ($item['quantity'] ?? 1) * ($item['price'] ?? $prodData['harga'])
                                ];
                                
                                error_log("✅ Loaded from JSON: {$prodData['nama_produk']} - {$prodData['kategori']}");
                            }
                            $prodStmt->close();
                        }
                    }
                    
                    if (!empty($orderData['items'])) {
                        error_log("✅ Loaded " . count($orderData['items']) . " items from items_data JSON");
                    }
                }
            }
            $jsonStmt->close();
        }
    }
    
    // Last resort: Buat dummy item jika masih kosong
    if (empty($orderData['items'])) {
        error_log("❌ NO ITEMS FOUND - Creating dummy item for order $transId");
        
        $shippingCost = $orderData['shipping_cost'] ?? 0;
        $productTotal = max(0, ($orderData['total_harga'] ?? 0) - $shippingCost);
        
        $orderData['items'][] = [
            'nama_produk' => 'Order #' . $orderData['order_number'],
            'quantity' => 1,
            'harga_satuan' => $productTotal,
            'subtotal' => $productTotal,
            'gambar' => ''
        ];
    }
    
    error_log("=== FINAL ITEMS COUNT FOR ORDER $transId: " . count($orderData['items']) . " ===");
    
    // Pisahkan berdasarkan status
    $displayStatus = $row['display_status'];
    
    if ($displayStatus === 'cancelled' || $displayStatus === 'cancelled_approved') {
        $cancelledPurchases[$transId] = $orderData;
    } elseif ($displayStatus === 'expired') {
        $expiredPurchases[$transId] = $orderData;
    } elseif ($displayStatus === 'cancel_requested') {
        $activePurchases[$transId] = $orderData;
    } else {
        $activePurchases[$transId] = $orderData;
    }
}

$stmt->close();
// Jangan tutup koneksi di sini karena masih digunakan untuk rating
// $conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pembelian - Nexus Figura Shop</title>
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Load Midtrans Snap.js -->
    <script type="text/javascript" 
            src="https://app.sandbox.midtrans.com/snap/snap.js" 
            data-client-key="<?php echo $midtransClientKey; ?>"></script>
    <style>
        /* Reset dan Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            min-height: 100vh;
            line-height: 1.6;
        }

        /* Navbar Styles */
        .navbar {
            background: #ffffff;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .logo {
            font-size: 20px;
            font-weight: 700;
            color: #8b6f47;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            font-size: 24px;
        }

        .nav-buttons {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .nav-btn {
            padding: 10px 20px;
            text-decoration: none;
            color: #2c3e50;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 600;
            background: #f8f9fa;
            border: 2px solid transparent;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-btn:hover {
            background: #e9ecef;
            transform: translateY(-2px);
        }

        .nav-btn.active {
            background: #8b6f47;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(139, 111, 71, 0.3);
        }

        .cart-badge, .wishlist-badge {
            position: relative;
        }

        .cart-badge .badge, .wishlist-badge .badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: bold;
        }

        .wishlist-badge .badge {
            background: #ff6b9d;
        }

        /* User Profile Dropdown */
        .user-profile {
            position: relative;
            display: inline-block;
        }

        .profile-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #8b6f47;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-weight: bold;
            font-size: 18px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid rgba(139, 111, 71, 0.3);
        }

        .profile-icon:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.4);
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 50px;
            background: #ffffff;
            min-width: 250px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            z-index: 1000;
            overflow: hidden;
            border: 2px solid #e9ecef;
        }

        .dropdown-menu.show {
            display: block;
            animation: slideDown 0.3s ease;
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

        .dropdown-header {
            background: #8b6f47;
            color: #ffffff;
            padding: 20px;
        }

        .dropdown-header h4 {
            margin: 0 0 5px 0;
            font-size: 18px;
        }

        .dropdown-header p {
            margin: 0;
            font-size: 14px;
            opacity: 0.9;
        }

        .dropdown-header .user-role {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.3);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-top: 8px;
            font-weight: 600;
        }

        .dropdown-item {
            padding: 15px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border-bottom: 1px solid #f0f0f0;
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: #f9f6f2;
            padding-left: 25px;
        }

        .dropdown-item i {
            width: 20px;
            text-align: center;
        }

        .dropdown-item.logout {
            color: #e74c3c;
            font-weight: 600;
        }

        .dropdown-item.logout:hover {
            background: #ffebee;
        }

        /* Main Container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        /* Header */
        .header {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .header h1 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .back-link {
            color: #8b6f47;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 15px;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            font-size: 40px;
            margin-bottom: 10px;
            color: #8b6f47;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #8b6f47;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* Empty State */
        .empty-history {
            background: white;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .empty-icon {
            font-size: 80px;
            margin-bottom: 20px;
            color: #8b6f47;
        }

        /* Transaction Cards */
        .transaction-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border-left: 5px solid #8b6f47;
        }

        .transaction-card:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            transform: translateY(-2px);
        }

        .transaction-card.cancelled, .transaction-card.expired {
            border-left-color: #dc3545;
            opacity: 0.8;
            background: #f8f9fa;
        }

        .transaction-card.completed {
            border-left-color: #28a745;
        }

        .transaction-card.cancel_requested {
            border-left-color: #ffc107;
            background: #fff9e6;
        }

        .transaction-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .transaction-id {
            font-size: 18px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .transaction-date {
            color: #666;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 5px;
        }

        /* Cancel Request Info */
        .cancel-request-info {
            background: #fff9e6;
            border: 1px solid #ffeaa7;
            border-radius: 10px;
            padding: 15px;
            margin: 15px 0;
            color: #856404;
        }

        .cancel-request-info h4 {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }

        .cancel-request-details {
            font-size: 14px;
            line-height: 1.5;
        }

        .cancel-request-details div {
            margin-bottom: 8px;
        }

        .cancel-request-details strong {
            display: inline-block;
            width: 120px;
            color: #f57c00;
        }

        .stat-card:nth-child(3) {
    background: linear-gradient(135deg, #fdf2f2, #fde8e8);
}

.stat-card:nth-child(3):hover {
    border-color: #f87171;
}

.stat-card:nth-child(3) .stat-icon {
    
    color: #dc2626;
}

        /* Status Badges */
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-paid, .status-completed {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

       
       

        .status-cancelled {
            background: linear-gradient(135deg, #d6d8db, #c6c8ca);
            color: #383d41;
            border: 1px solid #c6c8ca;
        }

        .status-processing {
            background: linear-gradient(135deg, #cce5ff, #b8daff);
            color: #004085;
            border: 1px solid #b8daff;
        }

        .status-challenge {
            background: linear-gradient(135deg, #ffeaa7, #ffcc80);
            color: #e65100;
            border: 1px solid #ffcc80;
        }

        .status-cancel-requested {
            background: linear-gradient(135deg, #fff3e0, #ffe0b2);
            color: #f57c00;
            border: 1px solid #ffe0b2;
        }

        .status-cancelled-approved {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Payment Timer - DIPERBAIKI untuk 24 jam */
        .payment-timer {
            background: linear-gradient(135deg, #fff5f5, #ffeaa7);
            padding: 10px 15px;
            border-radius: 10px;
            margin-top: 10px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #d63031;
            font-weight: 600;
            border: 1px solid #ffcccc;
        }

        .timer-expired {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border-color: #f5c6cb;
        }

        .timer-warning {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            color: #856404;
            border-color: #ffeaa7;
        }

        /* Items List */
        .items-list {
            margin-bottom: 20px;
        }

        .item-row {
            display: grid;
            grid-template-columns: 80px 1fr auto auto auto;
            gap: 15px;
            align-items: center;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            background: #f9f9f9;
        }

        .item-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            background: #f5f5f5;
        }

        .item-name {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .item-quantity {
            color: #666;
            font-size: 14px;
        }

        .item-price {
            font-weight: 700;
            color: #8b6f47;
            text-align: right;
            font-size: 16px;
        }

        /* Transaction Footer */
        .transaction-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 2px solid #f0f0f0;
            flex-wrap: wrap;
            gap: 15px;
        }

        .payment-method {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #666;
            font-size: 14px;
        }

        .total-amount {
            font-size: 24px;
            font-weight: 700;
            color: #8b6f47;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Action Buttons - DIPERBAIKI: LOGIKA TOMBOL YANG BENAR */
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-small {
            padding: 8px 16px;
            font-size: 13px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #8b6f47, #6d5638);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #8b6f47;
            border: 2px solid #8b6f47;
        }

        .btn-secondary:hover {
            background: #8b6f47;
            color: white;
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745, #218838);
            color: white;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220, 53, 69, 0.4);
        }

        .btn-warning {
            background: linear-gradient(135deg, #ffc107, #e0a800);
            color: #212529;
        }

        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.4);
        }

        .btn-info {
            background: linear-gradient(135deg, #17a2b8, #138496);
            color: white;
        }

        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(23, 162, 184, 0.4);
        }

        .btn-track {
            background: linear-gradient(135deg, #9b59b6, #8e44ad);
            color: white;
        }

        .btn-track:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(155, 89, 182, 0.4);
        }

        .btn-cancel-request {
            background: linear-gradient(135deg, #ff9800, #f57c00);
            color: white;
        }

        .btn-cancel-request:hover {
            background: linear-gradient(135deg, #f57c00, #e65100);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 152, 0, 0.4);
        }

        .btn-withdraw-cancel {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            color: white;
        }

        .btn-withdraw-cancel:hover {
            background: linear-gradient(135deg, #5a6268, #495057);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(108, 117, 125, 0.4);
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
            background: #6c757d !important;
            color: white !important;
            border: none !important;
        }

        .btn-disabled {
            background: linear-gradient(135deg, #6c757d, #5a6268) !important;
            color: white !important;
            cursor: not-allowed !important;
            opacity: 0.7 !important;
            transform: none !important;
            box-shadow: none !important;
            border: none !important;
        }

        .btn-disabled:hover {
            transform: none !important;
            box-shadow: none !important;
        }

        /* Status Display */
        .status-display {
            padding: 10px 15px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-top: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #2c3e50;
        }

        .status-display.completed {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        

        .status-display.cancel-requested {
            background: #fff3e0;
            color: #f57c00;
            border: 1px solid #ffe0b2;
        }

        /* Payment Already Paid Button */
        .paid-button {
            background: linear-gradient(135deg, #28a745, #218838) !important;
            color: white !important;
            cursor: default !important;
            opacity: 0.9 !important;
            transform: none !important;
            box-shadow: none !important;
            border: none !important;
        }

        .paid-button:hover {
            transform: none !important;
            box-shadow: none !important;
        }

        /* Filter Section */
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .filter-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-label {
            font-weight: 600;
            color: #2c3e50;
            margin-right: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .filter-btn {
            padding: 8px 16px;
            border: 2px solid #e0e0e0;
            background: white;
            border-radius: 20px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #8b6f47, #6d5638);
            color: white;
            border-color: #8b6f47;
        }

        .filter-btn:hover {
            border-color: #8b6f47;
        }

        /* Section Headers */
        .section-header {
            margin: 40px 0 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #8b6f47;
            color: #2c3e50;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Notification Styles */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 25px;
            border-radius: 10px;
            color: white;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            display: none;
            align-items: center;
            gap: 12px;
            max-width: 400px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .notification.hide {
            animation: slideOut 0.3s ease;
            animation-fill-mode: forwards;
        }

        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }

        .notification.success {
            background: linear-gradient(135deg, #28a745, #218838);
        }

        .notification.error {
            background: linear-gradient(135deg, #dc3545, #c82333);
        }

        .notification.warning {
            background: linear-gradient(135deg, #ffc107, #e0a800);
        }

        .notification.info {
            background: linear-gradient(135deg, #17a2b8, #138496);
        }

        /* Loading overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 10000;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 5px solid #f0f0f0;
            border-top-color: #8b6f47;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Smooth transition for page refresh */
        body {
            transition: opacity 0.3s ease;
        }

        body.fade-out {
            opacity: 0;
        }

        /* Rating Styles */
        .rating-section {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .rating-display {
            display: flex;
            align-items: center;
            gap: 3px;
        }

        .star {
            color: #ffc107;
            font-size: 14px;
        }

        .star.empty {
            color: #e9ecef;
        }

        .rating-stars {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin: 20px 0;
        }

        .rating-star {
            font-size: 32px;
            color: #e9ecef;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .rating-star:hover,
        .rating-star.active {
            color: #ffc107;
            transform: scale(1.1);
        }

        .rate-btn {
            padding: 6px 12px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .rate-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(139, 111, 71, 0.3);
        }

        .rate-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 15px;
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .modal-header h2 {
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid #f0f0f0;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .navbar {
                flex-wrap: wrap;
                padding: 15px;
            }

            .nav-buttons {
                flex-wrap: wrap;
                gap: 8px;
            }

            .item-row {
                grid-template-columns: 1fr;
                text-align: center;
                gap: 10px;
            }

            .item-image {
                margin: 0 auto;
            }

            .transaction-footer {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .action-buttons {
                width: 100%;
                justify-content: center;
            }

            .btn {
                flex: 1;
                min-width: 120px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filter-group {
                justify-content: center;
            }

            .modal-content {
                padding: 20px;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-group {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filter-btn {
                width: 100%;
                text-align: center;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="logo">
            <i class="fas fa-store"></i> Nexus Figura Shop
        </div>
        <div class="nav-buttons">
            <a href="/NexusFigure/index.php" class="nav-btn">
                <i class="fas fa-home"></i> Home
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="nav-btn">
                <i class="fas fa-shopping-bag"></i> Marketplace
            </a>
            
            <a href="/NexusFigure/pages/wishlist.php" class="nav-btn wishlist-badge">
                <i class="fas fa-heart"></i> Wishlist
                <?php if ($wishlistCount > 0): ?>
                    <span class="badge" id="wishlistBadge"><?php echo $wishlistCount; ?></span>
                <?php endif; ?>
            </a>
            <a href="/NexusFigure/pages/cart.php" class="nav-btn cart-badge">
                <i class="fas fa-shopping-cart"></i> Cart
                <?php if ($cartCount > 0): ?>
                    <span class="badge" id="cartBadge"><?php echo $cartCount; ?></span>
                <?php endif; ?>
            </a>
        <!-- Tambahkan di navbar (setelah logo, sebelum user profile) -->
        <div class="notification-wrapper">
            <div class="notification-bell" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i>
                <?php if ($unreadNotificationsCount > 0): ?>
                    <span class="notification-badge" id="notificationBadge">
                        <?php echo $unreadNotificationsCount; ?>
                    </span>
                <?php endif; ?>
            </div>
                
            <!-- Notification Panel -->
            <div class="notification-panel" id="notificationPanel">
                <div class="notification-header">
                    <h3><i class="fas fa-bell"></i> Notifikasi Status Pesanan</h3>
                    <?php if ($unreadNotificationsCount > 0): ?>
                        <a href="?mark_all_read" style="color: white; text-decoration: none; font-size: 14px;">
                            <i class="fas fa-check-double"></i> Tandai semua dibaca
                        </a>
                    <?php endif; ?>
                </div>
                    
                <div class="notification-list">
                    <?php if (!empty($notifications)): ?>
                        <?php foreach ($notifications as $notif): ?>
                            <div class="notification-item <?php echo $notif['type']; ?>" 
                                 data-notif-id="<?php echo $notif['id']; ?>"
                                 data-order-id="<?php echo $notif['order_id']; ?>">

                                <div class="notification-icon">
                                    <?php switch($notif['type']): 
                                        case 'processing': ?>
                                            <i class="fas fa-cogs"></i>
                                            <?php break; ?>
                                        <?php case 'shipped': ?>
                                            <i class="fas fa-truck"></i>
                                            <?php break; ?>
                                        <?php case 'delivered': ?>
                                            <i class="fas fa-check-circle"></i>
                                            <?php break; ?>
                                        <?php default: ?>
                                            <i class="fas fa-info-circle"></i>
                                    <?php endswitch; ?>
                                </div>
                                        
                                <div class="notification-content">
                                    <div class="notification-message">
                                        <?php echo htmlspecialchars($notif['message']); ?>
                                    </div>
                                    <div class="notification-time">
                                        <i class="far fa-clock"></i>
                                        <?php echo date('d M Y H:i', strtotime($notif['created_at'])); ?>
                                    </div>
                                    <div class="notification-actions">
                                        <a href="?mark_notification_read=<?php echo $notif['id']; ?>&order_id=<?php echo $notif['order_id']; ?>" 
                                           class="btn-notification-ok">
                                            <i class="fas fa-check"></i> Oke
                                        </a>
                                        <a href="/NexusFigure/pages/order-status.php?id=<?php echo $notif['order_id']; ?>" 
                                           class="btn-notification-detail">
                                            <i class="fas fa-eye"></i> Lihat Detail
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="notification-empty">
                            <i class="fas fa-bell-slash"></i>
                            <p>Tidak ada notifikasi baru</p>
                        </div>
                    <?php endif; ?>
                </div>
                    
                <div class="notification-footer">
                    <a href="/NexusFigure/pages/notifications.php" class="btn-view-all">
                        <i class="fas fa-list"></i> Lihat Semua Notifikasi
                    </a>
                </div>
            </div>
        </div>
            
            <div class="user-profile">
                <div class="profile-icon" onclick="toggleDropdown()">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div class="dropdown-menu" id="userDropdown">
                    <div class="dropdown-header">
                        <h4><?php echo htmlspecialchars($username); ?></h4>
                        <p><?php echo htmlspecialchars($userEmail); ?></p>
                        <span class="user-role">
                            <i class="fas fa-shopping-bag"></i> Pembeli
                        </span>
                    </div>
                    
                    <a href="/NexusFigure/pages/wishlist.php" class="dropdown-item">
                        <i class="fas fa-heart"></i>
                        <span>Wishlist</span>
                    </a>
                    <a href="/NexusFigure/pages/cart.php" class="dropdown-item">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Keranjang</span>
                    </a>
                    <a href="/NexusFigure/pages/purchase-history.php" class="dropdown-item">
                        <i class="fas fa-history"></i>
                        <span>Riwayat Pembelian</span>
                    </a>
                    <a href="/NexusFigure/pages/profile.php" class="dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>Profil Saya</span>
                    </a>
                    
                    <a href="/NexusFigure/Account/logout.php" class="dropdown-item logout">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container">
        <div class="header">
            <a href="/NexusFigure/index.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Kembali ke Home
            </a>

    <!-- Status + Order Details Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content" style="max-width:900px; display:flex; gap:20px;">
            <div style="flex:1; padding:20px; border-radius:8px; background:linear-gradient(135deg,#fff9e6,#fff3e0);">
                <h3 style="margin-top:0;">Cek Status Pembayaran</h3>
                <div id="statusBadge" style="margin:15px 0; padding:18px; border-radius:12px; font-weight:700; font-size:18px; display:flex; align-items:center; gap:10px;"></div>
                <div id="statusMessage" style="color:#333; font-size:14px; line-height:1.4;"></div>
                <div id="statusRemaining" style="margin-top:12px; color:#666; font-size:13px;"></div>
                <div style="margin-top:18px;">
                    <button class="btn btn-secondary" onclick="closeModal('statusModal')">Tutup</button>
                    <button id="statusRefreshBtn" class="btn btn-primary" style="margin-left:8px;">Refresh</button>
                </div>
            </div>
            <div style="flex:1; padding:20px; border-radius:8px; background:linear-gradient(135deg,#f8fbff,#eef7ff);">
                <h3 style="margin-top:0;">Detail Pesanan</h3>
                <div style="margin-top:10px; color:#333;">
                    <div><strong>Order:</strong> <span id="orderDetailOrderNumber"></span></div>
                    <div><strong>Tanggal:</strong> <span id="orderDetailCreatedAt"></span></div>
                    <div><strong>Expiry:</strong> <span id="orderDetailExpiry"></span></div>
                    <div><strong>Payment status:</strong> <span id="orderDetailPaymentStatus"></span></div>
                    <div><strong>Order status:</strong> <span id="orderDetailOrderStatus"></span></div>
                    <div id="orderDetailCancelInfo" style="margin-top:8px; color:#a94442;"></div>
                </div>
            </div>
        </div>
    </div>
            <h1><i class="fas fa-history"></i> Riwayat Pembelian</h1>
            <p>Halo, <?php echo htmlspecialchars($username); ?>! Lihat semua transaksi pembelian Anda.</p>
            
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div style="background: linear-gradient(135deg, #d4edda, #c3e6cb); color: #155724; padding: 15px; border-radius: 8px; margin: 15px 0; border-left: 4px solid #28a745; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-check-circle"></i>
                    <div>
                        <strong>Berhasil!</strong> <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div style="background: linear-gradient(135deg, #f8d7da, #f5c6cb); color: #721c24; padding: 15px; border-radius: 8px; margin: 15px 0; border-left: 4px solid #dc3545; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-exclamation-circle"></i>
                    <div>
                        <strong>Gagal!</strong> <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php 
$totalActiveSpent = 0;
$completedCount = 0;
$cancelledCount = 0; // <- INI YANG DITAMBAHKAN
$expiredCount = 0;
$cancelRequestedCount = 0;
$cancelledApprovedCount = 0;
$totalActiveItems = 0;

foreach ($activePurchases as $p) {
    $displayStatus = $p['display_status'];
    
    if ($displayStatus === 'completed') {
        $completedCount++;
        $totalActiveSpent += $p['total_harga'];
    } elseif ($displayStatus === 'cancelled') {
        $cancelledCount++; // <- INI YANG DITAMBAHKAN
        $totalActiveSpent += $p['total_harga'];
    } elseif ($displayStatus === 'expired') {
        $expiredCount++;
    } elseif ($displayStatus === 'cancel_requested') {
        $cancelRequestedCount++;
    } elseif ($displayStatus === 'cancelled_approved') {
        $cancelledApprovedCount++;
    }
    
    if (isset($p['items'])) {
        $totalActiveItems += count($p['items']);
    } else {
        $totalActiveItems += 1;
    }
}

// Juga hitung cancelled dari cancelledPurchases
$totalCancelledSpent = 0;
$cancelledPurchasesCount = count($cancelledPurchases); // <- HITUNG JUGA YANG SUDAH DI CANCELED PURCHASES
$totalCancelledCount = $cancelledCount + $cancelledPurchasesCount; // <- TOTAL KESELURUHAN
foreach ($cancelledPurchases as $p) {
    $totalCancelledSpent += $p['total_harga'];
}
?>

<?php if (!empty($activePurchases) || !empty($expiredPurchases) || !empty($cancelledPurchases)): ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
            <div class="stat-value"><?php echo count($activePurchases); ?></div>
            <div class="stat-label">Pesanan Aktif</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            <div class="stat-value"><?php echo $completedCount; ?></div>
            <div class="stat-label">Selesai</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
            <div class="stat-value"><?php echo $totalCancelledCount; ?></div> <!-- TAMPILKAN TOTAL CANCELLED -->
            <div class="stat-label">Dibatalkan</div>
        </div>
        
        
    </div>

            <!-- Pesanan Aktif -->
            <h2 class="section-header">
                <i class="fas fa-box"></i> Pesanan Aktif
            </h2>
            <div id="activeTransactionsList">
                <?php if (!empty($activePurchases)): ?>
                    <?php foreach ($activePurchases as $transaction): ?>
                        <?php
                        $displayStatus = $transaction['display_status'];
                        $paymentStatus = strtolower($transaction['status_pembayaran']);
                        $orderStatus = strtolower($transaction['order_status']);
                        $isCancelRequested = ($orderStatus == 'cancel_requested' || $transaction['cancel_request'] == 1);
                        $isCancelledApproved = ($displayStatus == 'cancelled_approved');
                        $isAdminProcessed = !empty($transaction['cancel_approved_at']);
                        
                        // ========== LOGIKA TOMBOL ==========
                        // ✅ FIXED: Tambahkan 'success' untuk backward compatibility
                        $isPaid = in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed', 'success']) || in_array($orderStatus, ['paid', 'settlement', 'capture', 'completed']);
                        $isExpired = in_array($paymentStatus, ['expired', 'expire']) || in_array($orderStatus, ['expired', 'expire']) || $transaction['minutes_remaining'] <= 0;
                        
                        $showPayButton = false;
                        $showCancelButton = false;
                        $showCancelRequestButton = false;
                        $showWithdrawCancelButton = false;
                        $showReorderButton = false;

                        // Determine action buttons visibility
                        // ✅ FIXED: Hilangkan semua tombol pembatalan untuk pesanan yang sudah dibayar
                        $blockedCancelStatuses = ['processing','shipped','delivered','diproses','dikirim','completed','selesai'];
                        if (!$isPaid && !$isExpired && !$isCancelRequested && !$isAdminProcessed) {
                            // Belum bayar, belum expired
                            if (in_array($paymentStatus, ['pending', 'waiting_payment']) || 
                                in_array($orderStatus, ['pending', 'waiting_payment'])) {
                                $showPayButton = true;
                                // Only allow manual 'Batalkan' for unpaid orders that haven't been moved by admin
                                if (!in_array($orderStatus, $blockedCancelStatuses)) {
                                    $showCancelButton = true;
                                }
                            }
                        } elseif ($isPaid && !$isCancelRequested && !$isAdminProcessed) {
                            // ✅ FIXED: Sudah bayar - TIDAK ADA tombol pembatalan
                            // Hanya tampilkan tombol "Beli Lagi"
                            $showReorderButton = true;
                            // REMOVED: $showCancelRequestButton (tidak perlu lagi)
                        } elseif ($isCancelRequested && !$isAdminProcessed) {
                            // Sudah minta batal, belum diproses admin
                            $showWithdrawCancelButton = true;
                            $showReorderButton = true;
                        } elseif ($isAdminProcessed) {
                            // Sudah diproses admin (disetujui/ditolak)
                            $showReorderButton = true;
                        }
                        
                        // Determine status display - DIPERBAIKI LOGIKA STATUS
                        $statusClass = 'status-pending';
                        $statusText = 'Menunggu Pembayaran';
                        $statusIcon = 'fas fa-clock';
                        $statusValue = 'pending';
                        $showTimer = false;
                        $timerExpired = false;
                        
                        // Hitung waktu tersisa berdasarkan expiry_time atau 24 jam
                        $minutesRemaining = $transaction['minutes_remaining'] ?? 0;
                        
                        // ✅ FIXED: Jika sudah dibayar, JANGAN tampilkan timer
                        if ($isPaid) {
                            $showTimer = false;
                            $minutesRemaining = 0;
                        }
                        
                        if ($isCancelledApproved) {
                            $statusClass = 'status-cancelled-approved';
                            $statusText = 'Dibatalkan (Disetujui)';
                            $statusIcon = 'fas fa-ban';
                            $statusValue = 'cancelled_approved';
                        }
                        elseif ($isCancelRequested) {
                            $statusClass = 'status-cancel-requested';
                            $statusText = 'Menunggu Konfirmasi Batal';
                            $statusIcon = 'fas fa-exclamation-triangle';
                            $statusValue = 'cancel_requested';
                        }
                        // Check if order is already paid or admin-updated status - map by order_status when available
                        elseif ($isPaid) {
                            // Prefer showing the admin-set order_status if one of known states
                            switch ($orderStatus) {
                                case 'processing':
                                case 'diproses':
                                    $statusClass = 'status-processing';
                                    $statusText = 'Diproses';
                                    $statusIcon = 'fas fa-cogs';
                                    $statusValue = 'processing';
                                    break;
                                case 'shipped':
                                case 'dikirim':
                                    $statusClass = 'status-shipped';
                                    $statusText = 'Dikirim';
                                    $statusIcon = 'fas fa-truck';
                                    $statusValue = 'shipped';
                                    break;
                                case 'delivered':
                                case 'completed':
                                case 'selesai':
                                    $statusClass = 'status-completed';
                                    $statusText = 'Selesai';
                                    $statusIcon = 'fas fa-check-circle';
                                    $statusValue = 'completed';
                                    break;
                                default:
                                    // Fallback: payment received but admin hasn't progressed the order
                                    $statusClass = 'status-paid';
                                    $statusText = 'Pembayaran sudah berhasil';
                                    $statusIcon = 'fas fa-check-circle';
                                    $statusValue = 'paid';
                                    break;
                            }
                        }
                        elseif ($isExpired) {
                            $statusClass = 'status-expired';
                            $statusText = 'Kadaluarsa';
                            $statusIcon = 'fas fa-hourglass-end';
                            $statusValue = 'expired';
                        }
                        else {
                            $showTimer = true;
                        }
                        
                        if ($showTimer && !$isPaid && !$isExpired) {
                            $hours = floor($minutesRemaining / 60);
                            $minutes = $minutesRemaining % 60;
                            
                            if ($minutesRemaining <= 0) {
                                $timerExpired = true;
                                $statusClass = 'status-expired';
                                $statusText = 'Kadaluarsa';
                                $statusIcon = 'fas fa-hourglass-end';
                                $statusValue = 'expired';
                                $showPayButton = false;
                                $showCancelButton = false;
                                $showTimer = false;
                            }
                        }
                        
                        $orderDisplay = !empty($transaction['order_number']) ? $transaction['order_number'] : '#' . $transaction['id_transaksi'];
                        ?>

                        <div class="transaction-card <?php echo $statusValue === 'expired' ? 'expired' : ($statusValue === 'completed' ? 'completed' : ($statusValue === 'cancel_requested' ? 'cancel_requested' : ($statusValue === 'cancelled_approved' ? 'cancelled' : ''))); ?>" 
                             data-status="<?php echo $statusValue; ?>" 
                             data-order-id="<?php echo $transaction['id_transaksi']; ?>" 
                             data-is-paid="<?php echo $isPaid ? 'true' : 'false'; ?>"
                             data-cancel-request="<?php echo $isCancelRequested ? 'true' : 'false'; ?>">
                            <div class="transaction-header">
                                <div>
                                    <div class="transaction-id">
                                        <i class="fas fa-receipt"></i> Order <?php echo htmlspecialchars($orderDisplay); ?>
                                    </div>
                                    <div class="transaction-date">
                                        <i class="far fa-calendar"></i> <?php echo date('d F Y, H:i', strtotime($transaction['tanggal_transaksi'])); ?>
                                    </div>
                                    
                                    <?php if ($showTimer && !$isPaid): ?>
                                        <div class="payment-timer <?php echo $timerExpired ? 'timer-expired' : ($minutesRemaining < 60 ? 'timer-warning' : ''); ?>">
                                            <i class="fas fa-clock"></i>
                                            <?php if ($timerExpired): ?>
                                                <span>Pembayaran telah kadaluarsa</span>
                                            <?php else: ?>
                                                <span>Sisa waktu: <?php echo sprintf('%02d:%02d', $hours, $minutes); ?></span>
                                                <?php if ($minutesRemaining < 60): ?>
                                                    <small style="margin-left: 5px;">(Hati-hati, waktu hampir habis!)</small>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($isPaid && !$isCancelRequested): ?>
                                        <div class="status-display completed">
                                            <i class="fas fa-check-circle"></i>
                                            <div>
                                                <strong>Pembayaran sudah berhasil!</strong><br>
                                                <small>Status: <?php echo ucfirst($transaction['order_status']); ?></small>
                                            </div>
                                        </div>
                                    <?php elseif ($isCancelRequested): ?>
                                        <div class="status-display cancel-requested">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            <div>
                                                <?php if ($isAdminProcessed): ?>
                                                    <strong>Permintaan pembatalan sudah diproses admin</strong><br>
                                                    <small>Status: <?php echo ($transaction['order_status'] == 'cancelled') ? 'Disetujui' : 'Ditolak'; ?> - <?php echo date('d F Y, H:i', strtotime($transaction['cancel_approved_at'])); ?></small>
                                                <?php else: ?>
                                                    <strong>Menunggu konfirmasi pembatalan dari admin</strong><br>
                                                    <small>Permintaan dikirim: <?php echo date('d F Y, H:i', strtotime($transaction['cancel_request_at'])); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <span class="status-badge <?php echo $statusClass; ?>">
                                    <i class="<?php echo $statusIcon; ?>"></i> <?php echo $statusText; ?>
                                </span>
                            </div>

                            <?php if ($isCancelRequested && $transaction['cancel_request_reason']): ?>
                            <div class="cancel-request-info">
                                <h4><i class="fas fa-info-circle"></i> Informasi Pembatalan</h4>
                                <div class="cancel-request-details">
                                    <div><strong>Alasan Anda:</strong> <?php echo htmlspecialchars($transaction['cancel_request_reason']); ?></div>
                                    <?php if ($transaction['cancel_approved_at']): ?>
                                        <div><strong>Diproses:</strong> <?php echo date('d F Y, H:i', strtotime($transaction['cancel_approved_at'])); ?></div>
                                        <?php if ($transaction['cancel_reason']): ?>
                                            <div><strong>Catatan Admin:</strong> <?php echo htmlspecialchars($transaction['cancel_reason']); ?></div>
                                        <?php endif; ?>
                                        <?php if ($transaction['cancel_admin_note']): ?>
                                            <div><strong>Catatan Tambahan:</strong> <?php echo htmlspecialchars($transaction['cancel_admin_note']); ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div><strong>Status:</strong> Menunggu persetujuan admin</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="items-list">
                                <?php if (isset($transaction['items']) && !empty($transaction['items'])): ?>
                                    <?php foreach ($transaction['items'] as $item): ?>
                                        <div class="item-row">
                                            <?php
                                            $imageUrl = $item['gambar'] ?? '';
                                            $placeholderUrl = '/NexusFigure/assets/no-image.jpg';
                                            
                                            if (!empty($imageUrl)) {
                                                if (strpos($imageUrl, 'http') === 0) {
                                                } else {
                                                    if (strpos($imageUrl, '/') !== 0) {
                                                        $imageUrl = '/' . $imageUrl;
                                                    }
                                                    
                                                    if (strpos($imageUrl, '/NexusFigure/') === false) {
                                                        $imageUrl = '/NexusFigure' . $imageUrl;
                                                    }
                                                }
                                            } else {
                                                $imageUrl = $placeholderUrl;
                                            }
                                            ?>
                                            <img src="<?php echo htmlspecialchars($imageUrl); ?>" 
                                                 alt="<?php echo htmlspecialchars($item['nama_produk'] ?? 'Product'); ?>" 
                                                 class="item-image"
                                                 onerror="this.src='<?php echo htmlspecialchars($placeholderUrl); ?>'"
                                                 loading="lazy">
                                            <div>
                                                <div class="item-name"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                                                <div class="item-quantity">Qty: <?php echo $item['quantity'] ?? 1; ?> × Rp <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?></div>
                                            </div>
                                            <div class="item-price">
                                                <i class="fas fa-tag"></i> Rp <?php echo number_format(($item['harga_satuan'] * ($item['quantity'] ?? 1)), 0, ',', '.'); ?>
                                            </div>
                                            <div class="rating-section">
                                                <?php
                                                // Cek apakah sudah ada rating untuk produk ini
                                                $hasRating = false;
                                                $userRating = 0;
                                                $userReview = '';
                                                
                                                if ($statusValue === 'completed' && isset($item['id_produk'])) {
                                                    // Query untuk cek rating yang sudah ada
                                                    $ratingQuery = $conn->prepare("SELECT rating, review FROM ratings WHERE id_order = ? AND id_produk = ? AND id_account = ?");
                                                    if ($ratingQuery) {
                                                        $ratingQuery->bind_param("iii", $transaction['id_transaksi'], $item['id_produk'], $userId);
                                                        $ratingQuery->execute();
                                                        $ratingResult = $ratingQuery->get_result();
                                                        
                                                        if ($ratingResult->num_rows > 0) {
                                                            $ratingData = $ratingResult->fetch_assoc();
                                                            $hasRating = true;
                                                            $userRating = $ratingData['rating'];
                                                            $userReview = $ratingData['review'];
                                                        }
                                                        $ratingQuery->close();
                                                    }
                                                }
                                                ?>
                                                
                                                <?php if ($hasRating): ?>
                                                    <div class="rating-display" title="Rating Anda: <?php echo $userRating; ?>/5<?php echo $userReview ? ' - ' . htmlspecialchars($userReview) : ''; ?>">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <i class="fas fa-star star <?php echo $i <= $userRating ? '' : 'empty'; ?>"></i>
                                                        <?php endfor; ?>
                                                        <span style="margin-left: 5px; font-weight: 600; color: #8b6f47; font-size: 12px;">
                                                            <?php echo $userRating; ?>/5
                                                        </span>
                                                    </div>
                                                <?php elseif ($statusValue === 'completed' && isset($item['id_produk'])): ?>
                                                    <button class="rate-btn" onclick="openRatingModal(<?php echo $transaction['id_transaksi']; ?>, <?php echo $item['id_produk']; ?>, '<?php echo htmlspecialchars($item['nama_produk']); ?>')">
                                                        <i class="fas fa-star"></i> Rating
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div style="text-align: center; padding: 20px; color: #666;">
                                        <i class="fas fa-exclamation-circle"></i> Informasi produk tidak tersedia
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="transaction-footer">
                                <div class="payment-method">
                                    <i class="fas fa-credit-card"></i>
                                    <span><?php echo ucfirst(htmlspecialchars($transaction['metode_pembayaran'] ?? 'Midtrans')); ?></span>
                                </div>
                                <div class="total-amount">
                                    <i class="fas fa-money-bill-wave"></i> Total: Rp <?php echo number_format($transaction['total_harga'], 0, ',', '.'); ?>
                                </div>
                            </div>

                            <!-- Tampilkan tombol berdasarkan kondisi -->
                            <div class="action-buttons">
                                <?php if ($showPayButton): ?>
                                    <button type="button" class="btn btn-success btn-small pay-now-btn" 
                                            data-order-id="<?php echo $transaction['id_transaksi']; ?>"
                                            data-order-number="<?php echo htmlspecialchars($orderDisplay); ?>"
                                            onclick="payNowDirect('<?php echo $transaction['id_transaksi']; ?>', '<?php echo htmlspecialchars($orderDisplay); ?>')">
                                        <i class="fas fa-credit-card"></i> Bayar Sekarang
                                    </button>
                                <?php endif; ?>
                                
                                <?php if ($showCancelButton): ?>
                                    <button class="btn btn-danger btn-small" onclick="showCancelModal(<?php echo $transaction['id_transaksi']; ?>, '<?php echo htmlspecialchars($orderDisplay); ?>')">
                                        <i class="fas fa-times-circle"></i> Batalkan
                                    </button>
                                <?php endif; ?>
                                
                                <!-- ✅ REMOVED: Tombol "Minta Pembatalan" dan "Tarik Permintaan" dihapus -->
                                <?php // REMOVED: showCancelRequestButton ?>
                                <?php // REMOVED: showWithdrawCancelButton ?>
                                
                                <?php if ($showReorderButton): ?>
                                    <button class="btn btn-primary btn-small" onclick="reorderItems('<?php echo $transaction['id_transaksi']; ?>')">
                                        <i class="fas fa-redo"></i> Beli Lagi
                                    </button>
                                <?php endif; ?>
                                
                                <!-- Tombol lihat detail status -->
                                <a href="/NexusFigure/pages/order-status.php?id=<?php echo $transaction['id_transaksi']; ?>" class="btn btn-info btn-small">
                                    <i class="fas fa-eye"></i> Lihat Status
                                </a>
                                
                                <!-- Tombol lacak pesanan (hanya untuk paid - delivered) -->
                                <?php 
                                // Tentukan status untuk tracking berdasarkan payment_status dan order_status
                                $paymentStatus = strtolower($transaction['status_pembayaran'] ?? '');
                                $orderStatus = strtolower($transaction['order_status'] ?? '');
                                
                                // Order bisa dilacak jika sudah dibayar (payment_status = paid/settlement/capture)
                                // DAN order_status menunjukkan sedang diproses/dikirim
                                // ✅ FIXED: Tambahkan 'success' untuk backward compatibility
                                $isPaidForTracking = in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed', 'success']);
                                $isTrackableStatus = in_array($orderStatus, ['processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai']);
                                
                                if ($isPaidForTracking && $isTrackableStatus): 
                                ?>
                                <a href="/NexusFigure/pages/track-order.php?order_id=<?php echo $transaction['id_transaksi']; ?>" class="btn btn-track btn-small">
                                    <i class="fas fa-map-marker-alt"></i> Lacak Pesanan
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-history">
                        <div class="empty-icon"><i class="fas fa-inbox"></i></div>
                        <h2>Tidak Ada Pesanan Aktif</h2>
                        <p>Semua pesanan Anda telah selesai atau dipindahkan ke bagian lain.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Pesanan Kadaluarsa -->
            <?php if (!empty($expiredPurchases)): ?>
                <h2 class="section-header" style="border-color: #ffc107; color: #856404;">
                    <i class="fas fa-hourglass-end"></i> Pesanan Kadaluarsa (24 Jam)
                </h2>
                <div id="expiredTransactionsList">
                    <?php foreach ($expiredPurchases as $transaction): ?>
                        <?php
                        $orderDisplay = !empty($transaction['order_number']) ? $transaction['order_number'] : '#' . $transaction['id_transaksi'];
                        $paymentStatus = strtolower($transaction['status_pembayaran']);
                        $isPaid = in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed']);
                        
                        // Cek waktu expiry
                        $expiryTime = !empty($transaction['expiry_time']) ? date('d F Y, H:i', strtotime($transaction['expiry_time'])) : 'Tidak tersedia';
                        ?>
                        <div class="transaction-card expired">
                            <div class="transaction-header">
                                <div>
                                    <div class="transaction-id" style="color: #856404;">
                                        <i class="fas fa-receipt"></i> Order <?php echo htmlspecialchars($orderDisplay); ?>
                                    </div>
                                    <div class="transaction-date" style="color: #999;">
                                        <i class="far fa-calendar"></i> <?php echo date('d F Y, H:i', strtotime($transaction['tanggal_transaksi'])); ?>
                                    </div>
                                    <div class="payment-timer timer-expired">
                                        <i class="fas fa-clock"></i>
                                        <span>Pembayaran telah kadaluarsa (24 jam)</span>
                                    </div>
                                    <?php if ($expiryTime !== 'Tidak tersedia'): ?>
                                    <div style="color: #999; font-size: 12px; margin-top: 5px;">
                                        <i class="far fa-clock"></i> Waktu habis: <?php echo $expiryTime; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <span class="status-badge status-expired">
                                    <i class="fas fa-hourglass-end"></i> Kadaluarsa
                                </span>
                            </div>

                            <div class="items-list">
                                <?php if (isset($transaction['items']) && !empty($transaction['items'])): ?>
                                    <?php foreach ($transaction['items'] as $item): ?>
                                        <div class="item-row">
                                            <?php
                                            $imageUrl = $item['gambar'] ?? '';
                                            $placeholderUrl = '/NexusFigure/assets/no-image.jpg';
                                            
                                            if (!empty($imageUrl)) {
                                                if (strpos($imageUrl, 'http') === 0) {
                                                } else {
                                                    if (strpos($imageUrl, '/') !== 0) {
                                                        $imageUrl = '/' . $imageUrl;
                                                    }
                                                    
                                                    if (strpos($imageUrl, '/NexusFigure/') === false) {
                                                        $imageUrl = '/NexusFigure' . $imageUrl;
                                                    }
                                                }
                                            } else {
                                                $imageUrl = $placeholderUrl;
                                            }
                                            ?>
                                            <img src="<?php echo htmlspecialchars($imageUrl); ?>" 
                                                 alt="<?php echo htmlspecialchars($item['nama_produk'] ?? 'Product'); ?>" 
                                                 class="item-image"
                                                 onerror="this.src='<?php echo htmlspecialchars($placeholderUrl); ?>'"
                                                 loading="lazy">
                                            <div>
                                                <div class="item-name" style="color: #856404;"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                                                <div class="item-quantity" style="color: #999;">Qty: <?php echo $item['quantity'] ?? 1; ?> × Rp <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?></div>
                                            </div>
                                            <div class="item-price" style="color: #856404;">
                                                <i class="fas fa-tag"></i> Rp <?php echo number_format(($item['harga_satuan'] * ($item['quantity'] ?? 1)), 0, ',', '.'); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <div class="transaction-footer">
                                <div class="payment-method" style="color: #999;">
                                    <i class="fas fa-credit-card"></i>
                                    <span><?php echo ucfirst(htmlspecialchars($transaction['metode_pembayaran'] ?? 'Midtrans')); ?></span>
                                </div>
                                <div class="total-amount" style="color: #856404;">
                                    <i class="fas fa-money-bill-wave"></i> Total: Rp <?php echo number_format($transaction['total_harga'], 0, ',', '.'); ?>
                                </div>
                            </div>

                            <div class="action-buttons">
                                <?php if ($isPaid): ?>
                                    <button class="btn btn-success paid-button btn-small" disabled>
                                        <i class="fas fa-check-circle"></i> Sudah Dibayar
                                    </button>
                                <?php else: ?>
                                    <button class="btn btn-info btn-small" onclick="retryPayment('<?php echo $transaction['id_transaksi']; ?>')">
                                        <i class="fas fa-redo"></i> Buat Ulang
                                    </button>
                                <?php endif; ?>
                                <a href="/NexusFigure/pages/order-status.php?id=<?php echo $transaction['id_transaksi']; ?>" class="btn btn-info btn-small">
                                    <i class="fas fa-eye"></i> Lihat Status
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Pesanan Dibatalkan -->
            <?php if (!empty($cancelledPurchases)): ?>
                <h2 class="section-header" style="border-color: #dc3545; color: #721c24;">
                    <i class="fas fa-trash"></i> Pesanan Dibatalkan
                </h2>
                <div id="cancelledTransactionsList">
                    <?php foreach ($cancelledPurchases as $transaction): ?>
                        <?php
                        $orderDisplay = !empty($transaction['order_number']) ? $transaction['order_number'] : '#' . $transaction['id_transaksi'];
                        $isCancelledApproved = ($transaction['display_status'] == 'cancelled_approved');
                        ?>
                        <div class="transaction-card cancelled">
                            <div class="transaction-header">
                                <div>
                                    <div class="transaction-id" style="color: #666;">
                                        <i class="fas fa-receipt"></i> Order <?php echo htmlspecialchars($orderDisplay); ?>
                                    </div>
                                    <div class="transaction-date" style="color: #999;">
                                        <i class="far fa-calendar"></i> <?php echo date('d F Y, H:i', strtotime($transaction['tanggal_transaksi'])); ?>
                                    </div>
                                    <?php if ($isCancelledApproved && $transaction['cancel_approved_at']): ?>
                                    <div class="transaction-date" style="color: #999; font-size: 12px;">
                                        <i class="fas fa-calendar-check"></i> Dibatalkan: <?php echo date('d F Y, H:i', strtotime($transaction['cancel_approved_at'])); ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <span class="status-badge <?php echo $isCancelledApproved ? 'status-cancelled-approved' : 'status-cancelled'; ?>">
                                    <i class="fas fa-times-circle"></i> <?php echo $isCancelledApproved ? 'Dibatalkan (Disetujui)' : 'Dibatalkan'; ?>
                                </span>
                            </div>

                            <?php if ($isCancelledApproved && $transaction['cancel_reason']): ?>
                            <div class="cancel-request-info" style="background: #f8d7da; border-color: #f5c6cb; color: #721c24;">
                                <h4><i class="fas fa-info-circle"></i> Informasi Pembatalan</h4>
                                <div class="cancel-request-details">
                                    <?php if ($transaction['cancel_request_reason']): ?>
                                        <div><strong>Alasan Anda:</strong> <?php echo htmlspecialchars($transaction['cancel_request_reason']); ?></div>
                                    <?php endif; ?>
                                    <div><strong>Status:</strong> Disetujui oleh Admin</div>
                                    <?php if ($transaction['cancel_reason']): ?>
                                        <div><strong>Catatan Admin:</strong> <?php echo htmlspecialchars($transaction['cancel_reason']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($transaction['cancel_admin_note']): ?>
                                        <div><strong>Catatan Tambahan:</strong> <?php echo htmlspecialchars($transaction['cancel_admin_note']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="items-list">
                                <?php if (isset($transaction['items']) && !empty($transaction['items'])): ?>
                                    <?php foreach ($transaction['items'] as $item): ?>
                                        <div class="item-row" style="background: #f0f0f0;">
                                            <?php
                                            $imageUrl = $item['gambar'] ?? '';
                                            $placeholderUrl = '/NexusFigure/assets/no-image.jpg';
                                            
                                            if (!empty($imageUrl)) {
                                                if (strpos($imageUrl, 'http') === 0) {
                                                } else {
                                                    if (strpos($imageUrl, '/') !== 0) {
                                                        $imageUrl = '/' . $imageUrl;
                                                    }
                                                    
                                                    if (strpos($imageUrl, '/NexusFigure/') === false) {
                                                        $imageUrl = '/NexusFigure' . $imageUrl;
                                                    }
                                                }
                                            } else {
                                                $imageUrl = $placeholderUrl;
                                            }
                                            ?>
                                            <img src="<?php echo htmlspecialchars($imageUrl); ?>" 
                                                 alt="<?php echo htmlspecialchars($item['nama_produk'] ?? 'Product'); ?>" 
                                                 class="item-image"
                                                 style="opacity: 0.6;"
                                                 onerror="this.src='<?php echo htmlspecialchars($placeholderUrl); ?>'"
                                                 loading="lazy">
                                            <div>
                                                <div class="item-name" style="color: #999;"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                                                <div class="item-quantity" style="color: #999;">Qty: <?php echo $item['quantity'] ?? 1; ?> × Rp <?php echo number_format($item['harga_satuan'], 0, ',', '.'); ?></div>
                                            </div>
                                            <div class="item-price" style="color: #999; text-decoration: line-through;">
                                                <i class="fas fa-tag"></i> Rp <?php echo number_format(($item['harga_satuan'] * ($item['quantity'] ?? 1)), 0, ',', '.'); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <div class="transaction-footer">
                                <div class="payment-method" style="color: #999;">
                                    <i class="fas fa-credit-card"></i>
                                    <span><?php echo ucfirst(htmlspecialchars($transaction['metode_pembayaran'] ?? 'Midtrans')); ?></span>
                                </div>
                                <div class="total-amount" style="color: #999; text-decoration: line-through;">
                                    <i class="fas fa-money-bill-wave"></i> Total: Rp <?php echo number_format($transaction['total_harga'], 0, ',', '.'); ?>
                                </div>
                            </div>

                            <div class="action-buttons">
                                <a href="/NexusFigure/pages/order-status.php?id=<?php echo $transaction['id_transaksi']; ?>" class="btn btn-info btn-small">
                                    <i class="fas fa-eye"></i> Lihat Status
                                </a>
                                <?php if ($isCancelledApproved): ?>
                                <button class="btn btn-primary btn-small" onclick="reorderItems('<?php echo $transaction['id_transaksi']; ?>')">
                                    <i class="fas fa-redo"></i> Beli Lagi
                                </button>
                                <?php endif; ?>
                                <small style="color: #999; font-size: 12px; margin-left: 10px;">
                                    <i class="fas fa-info-circle"></i> Pesanan ini telah dibatalkan
                                </small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Tambahkan notifikasi untuk beli lagi -->
            <div style="background: linear-gradient(135deg, #d4edda, #c3e6cb); color: #155724; padding: 20px; border-radius: 10px; margin: 30px 0; border-left: 4px solid #28a745; text-align: center;">
                <div style="display: flex; align-items: center; justify-content: center; gap: 15px; flex-wrap: wrap;">
                    <i class="fas fa-shopping-cart fa-2x"></i>
                    <div>
                        <h3 style="margin: 0 0 10px 0; color: #155724;">Ingin berbelanja lagi?</h3>
                        <p style="margin: 0; color: #155724;">Temukan koleksi terbaru kami di marketplace!</p>
                    </div>
                    <a href="/NexusFigure/pages/marketplace.php" style="text-decoration: none;">
                        <button class="btn btn-success" style="padding: 12px 25px; font-weight: 600; display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-shopping-bag"></i> Lanjut Belanja
                        </button>
                    </a>
                </div>
            </div>

        <?php else: ?>
            <div class="empty-history">
                <div class="empty-icon"><i class="fas fa-exclamation-circle"></i></div>
                <h2>Belum Ada Riwayat Pembelian</h2>
                <p>Anda belum pernah melakukan pembelian. Ayo mulai belanja sekarang!</p>
                <a href="/NexusFigure/pages/marketplace.php">
                    <button class="btn btn-primary" style="margin-top: 20px; padding: 15px 30px; display: flex; align-items: center; justify-content: center; gap: 10px;">
                        <i class="fas fa-shopping-bag"></i> Mulai Belanja
                    </button>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <?php 
    // Tutup koneksi database di akhir
    if (isset($conn)) {
        $conn->close();
    }
    ?>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Cancel Modal (untuk yang belum dibayar) -->
    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-exclamation-triangle"></i> Batalkan Pesanan</h2>
            </div>
            <div id="cancelMessage" style="margin-bottom: 25px; line-height: 1.6;">
                Apakah Anda yakin ingin membatalkan pesanan ini?
            </div>
            <form id="cancelForm" method="POST" action="">
                <input type="hidden" name="cancel_order" value="1">
                <input type="hidden" name="order_id" id="cancelOrderId" value="">
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('cancelModal')">
                        <i class="fas fa-times"></i> Tidak
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-check"></i> Ya, Batalkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Cancel Request Modal (untuk yang sudah dibayar) -->
    <div id="cancelRequestModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-ban"></i> Minta Pembatalan Pesanan</h2>
            </div>
            <p style="margin-bottom: 20px; color: #666;">
                Anda akan mengirim permintaan pembatalan untuk pesanan ini. Admin akan meninjau permintaan Anda.
                <br><br>
                <strong>Catatan:</strong> 
                <ul style="margin-left: 20px; color: #666;">
                    <li>Permintaan hanya dapat dikirim untuk pesanan yang sudah dibayar</li>
                    <li>Stok akan dikembalikan setelah admin menyetujui pembatalan</li>
                    <li>Anda dapat menarik permintaan kapan saja sebelum admin memproses</li>
                    <li>Admin dapat menyetujui atau menolak permintaan Anda</li>
                </ul>
            </p>
            <form id="cancelRequestForm" method="POST" action="">
                <input type="hidden" name="request_cancel" value="1">
                <input type="hidden" name="order_id" id="cancelRequestOrderId" value="">
                
                <div class="form-group">
                    <label for="cancel_reason">
                        <i class="fas fa-comment"></i> Alasan Pembatalan
                    </label>
                    <textarea 
                        id="cancel_reason" 
                        name="cancel_reason" 
                        class="form-control" 
                        placeholder="Jelaskan alasan Anda ingin membatalkan pesanan..." 
                        required
                        rows="4"
                        minlength="10"
                        maxlength="500"></textarea>
                    <small style="color: #666; font-size: 12px;">Minimal 10 karakter, maksimal 500 karakter</small>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('cancelRequestModal')">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="submit" class="btn btn-cancel-request">
                        <i class="fas fa-paper-plane"></i> Kirim Permintaan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Intercept cancel request form to submit via AJAX for better UX and diagnostics
        (function(){
            const form = document.getElementById('cancelRequestForm');
            if (!form) return;

            form.addEventListener('submit', function(ev){
                ev.preventDefault();

                const orderId = document.getElementById('cancelRequestOrderId').value;
                const reason = document.getElementById('cancel_reason').value.trim();

                if (!reason || reason.length < 10) {
                    alert('Alasan pembatalan minimal 10 karakter.');
                    return;
                }

                const payload = new FormData();
                payload.append('request_cancel', '1');
                payload.append('order_id', orderId);
                payload.append('cancel_reason', reason);
                payload.append('ajax', '1');

                // show loading
                const overlay = document.getElementById('loadingOverlay');
                if (overlay) overlay.style.display = 'flex';

                fetch(window.location.pathname, {
                    method: 'POST',
                    body: payload
                })
                .then(r => r.json())
                .then(data => {
                    if (overlay) overlay.style.display = 'none';
                    if (data.success) {
                        alert(data.message || 'Permintaan pembatalan dikirim.');
                        closeModal('cancelRequestModal');
                        window.location.reload();
                    } else {
                        alert(data.message || 'Gagal mengirim permintaan pembatalan.');
                    }
                })
                .catch(err => {
                    if (overlay) overlay.style.display = 'none';
                    console.error(err);
                    alert('Terjadi kesalahan jaringan. Silakan coba lagi.');
                });
            });
        })();
    </script>

    <!-- Cancel Request Details Modal -->
    <div id="cancelRequestDetailsModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-info-circle"></i> Detail Permintaan Pembatalan</h2>
            </div>
            <div id="cancelRequestDetailsContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('cancelRequestDetailsModal')">
                    <i class="fas fa-times"></i> Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Payment Details Modal -->
    <div id="paymentDetailsModal" class="modal">
        <div class="modal-content">
            <div id="paymentDetailsContent"></div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('paymentDetailsModal')">
                    <i class="fas fa-times"></i> Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Rating Modal -->
    <div id="ratingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-star"></i> Berikan Rating</h2>
                <p id="ratingProductName" style="color: #666; margin: 10px 0 0 0;"></p>
            </div>
            <form id="ratingForm">
                <input type="hidden" id="ratingOrderId" name="order_id">
                <input type="hidden" id="ratingProductId" name="product_id">
                <input type="hidden" id="ratingValue" name="rating" value="0">
                
                <div class="form-group">
                    <label>Rating:</label>
                    <div class="rating-stars">
                        <i class="fas fa-star rating-star" data-rating="1"></i>
                        <i class="fas fa-star rating-star" data-rating="2"></i>
                        <i class="fas fa-star rating-star" data-rating="3"></i>
                        <i class="fas fa-star rating-star" data-rating="4"></i>
                        <i class="fas fa-star rating-star" data-rating="5"></i>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="reviewText">Review (Opsional):</label>
                    <textarea id="reviewText" name="review" class="form-control" placeholder="Bagikan pengalaman Anda dengan produk ini..." rows="4"></textarea>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeRatingModal()">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Kirim Rating
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ========== RATING FUNCTIONS ==========
        function openRatingModal(orderId, productId, productName) {
            document.getElementById('ratingOrderId').value = orderId;
            document.getElementById('ratingProductId').value = productId;
            document.getElementById('ratingProductName').textContent = productName;
            document.getElementById('ratingValue').value = 0;
            document.getElementById('reviewText').value = '';
            
            // Reset stars
            document.querySelectorAll('.rating-star').forEach(star => {
                star.classList.remove('active');
            });
            
            document.getElementById('ratingModal').style.display = 'flex';
        }

        function closeRatingModal() {
            document.getElementById('ratingModal').style.display = 'none';
        }

        // Star rating interaction
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.rating-star').forEach(star => {
                star.addEventListener('click', function() {
                    const rating = parseInt(this.dataset.rating);
                    document.getElementById('ratingValue').value = rating;
                    
                    document.querySelectorAll('.rating-star').forEach((s, index) => {
                        if (index < rating) {
                            s.classList.add('active');
                        } else {
                            s.classList.remove('active');
                        }
                    });
                });
            });

            // Submit rating
            document.getElementById('ratingForm').addEventListener('submit', async function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                const rating = parseInt(formData.get('rating'));
                
                if (rating === 0) {
                    alert('Silakan pilih rating terlebih dahulu');
                    return;
                }
                
                // Show loading
                const overlay = document.getElementById('loadingOverlay');
                if (overlay) overlay.style.display = 'flex';
                
                try {
                    const response = await fetch('/NexusFigure/API/add_rating.php', {
                        method: 'POST',
                        body: formData
                    });
                    
                    const result = await response.json();
                    
                    if (overlay) overlay.style.display = 'none';
                    
                    if (result.success) {
                        alert('Rating berhasil ditambahkan!');
                        closeRatingModal();
                        window.location.reload(); // Reload to show the rating
                    } else {
                        alert('Error: ' + result.message);
                    }
                } catch (error) {
                    if (overlay) overlay.style.display = 'none';
                    alert('Gagal mengirim rating. Silakan coba lagi.');
                }
            });
        });

        // Close modal when clicking outside
        window.addEventListener('click', function(e) {
            const ratingModal = document.getElementById('ratingModal');
            if (e.target === ratingModal) {
                closeRatingModal();
            }
        });

        // ========== MODAL FUNCTIONS ==========
        // ✅ FIXED: Langsung batalkan tanpa popup konfirmasi
        function showCancelModal(orderId, orderNumber) {
            if (confirm(`Batalkan pesanan ${orderNumber}?\n\nPesanan yang dibatalkan akan dipindahkan ke bagian "Pesanan Dibatalkan" dan stok produk akan dikembalikan.`)) {
                // Submit form untuk cancel
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const cancelInput = document.createElement('input');
                cancelInput.type = 'hidden';
                cancelInput.name = 'cancel_order';
                cancelInput.value = '1';
                form.appendChild(cancelInput);
                
                const orderIdInput = document.createElement('input');
                orderIdInput.type = 'hidden';
                orderIdInput.name = 'order_id';
                orderIdInput.value = orderId;
                form.appendChild(orderIdInput);
                
                document.body.appendChild(form);
                form.submit();
            }
        }

        // ✅ REMOVED: Fitur "Minta Pembatalan" dihapus
        // function showCancelRequestModal(orderId, orderNumber) {
        //     document.getElementById('cancelRequestOrderId').value = orderId;
        //     document.getElementById('cancelRequestModal').style.display = 'flex';
        // }

        function showCancelRequestDetails(orderId, orderNumber) {
            // Cari data pesanan
            const orderCard = document.querySelector(`.transaction-card[data-order-id="${orderId}"]`);
            if (!orderCard) return;
            
            // Ambil data dari card atau bisa juga via AJAX
            const statusBadge = orderCard.querySelector('.status-badge');
            const statusText = statusBadge ? statusBadge.textContent.trim() : 'Menunggu Konfirmasi';
            
            // Format tampilan detail
            const content = `
                <div style="margin-bottom: 20px;">
                    <div style="display: grid; grid-template-columns: 120px 1fr; gap: 15px; margin-bottom: 15px;">
                        <div style="font-weight: 600; color: #2c3e50;">Nomor Order:</div>
                        <div><strong>${orderNumber}</strong></div>
                        
                        <div style="font-weight: 600; color: #2c3e50;">Status:</div>
                        <div>
                            <span class="status-badge status-cancel-requested" style="display: inline-flex;">
                                <i class="fas fa-exclamation-triangle"></i> ${statusText}
                            </span>
                        </div>
                        
                        <div style="font-weight: 600; color: #2c3e50;">ID Pesanan:</div>
                        <div>${orderId}</div>
                    </div>
                    
                    <div style="background: #fff9e6; padding: 15px; border-radius: 10px; margin-top: 20px; color: #856404;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-info-circle fa-lg"></i>
                            <div>
                                <strong>Permintaan pembatalan sedang diproses</strong><br>
                                <small>Admin akan meninjau permintaan Anda. Anda dapat menarik permintaan ini kapan saja sebelum admin menyetujui.</small>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            document.getElementById('cancelRequestDetailsContent').innerHTML = content;
            document.getElementById('cancelRequestDetailsModal').style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Disable/hide cancel buttons for orders that are already shipped/completed
        function disableCancelButtonsForFinalized() {
            const blocked = ['shipped','dikirim','delivered','completed','selesai'];
            const cards = document.querySelectorAll('.transaction-card');
            cards.forEach(card => {
                const status = (card.getAttribute('data-status') || '').toLowerCase();
                if (blocked.includes(status)) {
                    // Hide any button that looks like a cancel action (contains 'batal')
                    const buttons = card.querySelectorAll('button, a');
                    buttons.forEach(btn => {
                        try {
                            const txt = (btn.textContent || '').toLowerCase();
                            if (txt.includes('batal') || txt.includes('minta batal') || txt.includes('batalkan')) {
                                btn.style.display = 'none';
                                btn.setAttribute('aria-disabled', 'true');
                            }
                        } catch (e) {
                            // ignore
                        }
                    });
                }
            });
        }

        // Run on initial load
        document.addEventListener('DOMContentLoaded', function(){
            try { disableCancelButtonsForFinalized(); } catch(e){}
        });

        function withdrawCancelRequest(orderId, orderNumber) {
            if (confirm(`Batalkan permintaan pembatalan untuk pesanan ${orderNumber}?`)) {
                showLoading();
                
                const formData = new FormData();
                formData.append('withdraw_cancel', '1');
                formData.append('order_id', orderId);
                
                fetch('/NexusFigure/pages/purchase-history.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (response.redirected) {
                        window.location.href = response.url;
                    } else {
                        window.location.reload();
                    }
                })
                .catch(error => {
                    hideLoading();
                    showNotification('❌ Error menarik permintaan pembatalan', 'error');
                    console.error('Error:', error);
                });
            }
        }

        // ========== AUTO-REFRESH CONFIGURATION ==========
        const AUTO_REFRESH_INTERVAL = 60000; // 1 menit
        const TIMER_UPDATE_INTERVAL = 60000; // 1 menit
        let autoRefreshTimer = null;
        let timerUpdateInterval = null;

        // ========== SMOOTH PAGE TRANSITION ==========
        function addFadeOutEffect() {
            document.body.classList.add('fade-out');
        }

        function removeFadeOutEffect() {
            document.body.classList.remove('fade-out');
        }

        // Fungsi untuk refresh status pembayaran secara otomatis
        function autoRefreshPaymentStatus() {
            const pendingCards = document.querySelectorAll('.transaction-card[data-status="waiting_payment"], .transaction-card[data-status="challenge"]');
            
            if (pendingCards.length > 0) {
                pendingCards.forEach(card => {
                    const orderId = card.getAttribute('data-order-id');
                    if (orderId) {
                        setTimeout(() => {
                            checkPaymentStatusSilent(orderId);
                        }, 30000); // Cek setiap 30 detik
                    }
                });
            }
        }

        // Fungsi cek status tanpa notifikasi popup
        function checkPaymentStatusSilent(orderId) {
            fetch('/NexusFigure/pages/purchase-history.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'check_payment=1&order_id=' + orderId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Jika status berubah dari pending ke completed
                    if (data.payment_status === 'paid' || data.payment_status === 'settlement' || 
                        data.payment_status === 'capture' || data.payment_status === 'completed') {
                        
                        // Refresh halaman untuk update status
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    }
                    
                    // Jika cancel request sudah diproses admin
                    if (data.cancel_request == 1 && data.cancel_approved_at) {
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    }
                }
            });
        }

        // ========== TIMER MANAGEMENT untuk 24 jam ==========
        function updatePaymentTimers() {
            const timers = document.querySelectorAll('.payment-timer:not(.timer-expired)');
            let hasExpired = false;
            
            timers.forEach(timer => {
                const timeText = timer.textContent.match(/\d{2}:\d{2}/);
                if (timeText) {
                    let [hours, minutes] = timeText[0].split(':').map(Number);
                    
                    // Kurangi 1 menit
                    minutes--;
                    if (minutes < 0) {
                        hours--;
                        minutes = 59;
                    }
                    
                    // Cek jika waktu sudah habis (24 jam)
                    if (hours < 0 || (hours === 0 && minutes === 0)) {
                        timer.classList.add('timer-expired');
                        timer.innerHTML = '<i class="fas fa-clock"></i><span>Pembayaran telah kadaluarsa (24 jam)</span>';
                        
                        const card = timer.closest('.transaction-card');
                        if (card) {
                            card.classList.add('expired');
                            card.setAttribute('data-status', 'expired');
                            
                            const badge = card.querySelector('.status-badge');
                            if (badge) {
                                badge.className = 'status-badge status-expired';
                                badge.innerHTML = '<i class="fas fa-hourglass-end"></i> Kadaluarsa';
                            }
                            
                            const payBtn = card.querySelector('.pay-now-btn');
                            const cancelBtn = card.querySelector('.btn-danger');
                            if (payBtn) payBtn.style.display = 'none';
                            if (cancelBtn) cancelBtn.style.display = 'none';
                            
                            const actionButtons = card.querySelector('.action-buttons');
                            const orderId = card.getAttribute('data-order-id') || '';
                            
                            if (actionButtons && !actionButtons.querySelector('.btn-info')) {
                                const retryBtn = document.createElement('button');
                                retryBtn.className = 'btn btn-info btn-small';
                                retryBtn.innerHTML = '<i class="fas fa-redo"></i> Buat Ulang';
                                retryBtn.onclick = () => retryPayment(orderId);
                                actionButtons.appendChild(retryBtn);
                            }
                        }
                        
                        hasExpired = true;
                    } else {
                        timer.innerHTML = `<i class="fas fa-clock"></i><span>Sisa waktu: ${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}</span>`;
                        
                        // Tambah warning jika waktu kurang dari 1 jam
                        if (hours === 0 && minutes < 60) {
                            if (!timer.querySelector('small')) {
                                timer.innerHTML += `<small style="margin-left: 5px;">(Hati-hati, waktu hampir habis!)</small>`;
                                timer.classList.add('timer-warning');
                            }
                        }
                    }
                }
            });
            
            if (hasExpired) {
                setTimeout(() => {
                    moveExpiredToSection();
                }, 1000);
            }
        }

        // ========== MOVE EXPIRED ORDERS TO EXPIRED SECTION ==========
        function moveExpiredToSection() {
            const expiredCards = document.querySelectorAll('.transaction-card[data-status="expired"]');
            
            if (expiredCards.length > 0) {
                let expiredSection = document.getElementById('expiredTransactionsList');
                
                if (!expiredSection) {
                    const activeSectionHeader = document.querySelector('.section-header');
                    const expiredHeader = document.createElement('h2');
                    expiredHeader.className = 'section-header';
                    expiredHeader.style.borderColor = '#ffc107';
                    expiredHeader.style.color = '#856404';
                    expiredHeader.innerHTML = '<i class="fas fa-hourglass-end"></i> Pesanan Kadaluarsa (24 Jam)';
                    
                    expiredSection = document.createElement('div');
                    expiredSection.id = 'expiredTransactionsList';
                    
                    const activeList = document.getElementById('activeTransactionsList');
                    if (activeList && activeList.parentNode) {
                        activeList.parentNode.insertBefore(expiredHeader, activeList.nextSibling);
                        activeList.parentNode.insertBefore(expiredSection, expiredHeader.nextSibling);
                    }
                }
                
                expiredCards.forEach(card => {
                    if (card.closest('#activeTransactionsList')) {
                        card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                        card.style.opacity = '0';
                        card.style.transform = 'translateX(-20px)';
                        
                        setTimeout(() => {
                            card.remove();
                            expiredSection.appendChild(card);
                            
                            card.style.opacity = '0';
                            card.style.transform = 'translateX(20px)';
                            
                            setTimeout(() => {
                                card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                                card.style.opacity = '1';
                                card.style.transform = 'translateX(0)';
                            }, 50);
                        }, 500);
                    }
                });
                
                setTimeout(() => {
                    const activeList = document.getElementById('activeTransactionsList');
                    if (activeList && activeList.querySelectorAll('.transaction-card').length === 0) {
                        activeList.innerHTML = `
                            <div class="empty-history">
                                <div class="empty-icon"><i class="fas fa-inbox"></i></div>
                                <h2>Tidak Ada Pesanan Aktif</h2>
                                <p>Semua pesanan Anda telah selesai, expired, atau dibatalkan.</p>
                            </div>
                        `;
                    }
                }, 600);
            }
        }

        // ========== AUTO-REFRESH PAGE ==========
        function autoRefreshPage() {
            addFadeOutEffect();
            
            setTimeout(() => {
                window.location.reload();
            }, 300);
        }

        // ========== START AUTO-REFRESH ==========
        function startAutoRefresh() {
            if (autoRefreshTimer) clearInterval(autoRefreshTimer);
            if (timerUpdateInterval) clearInterval(timerUpdateInterval);
            
            timerUpdateInterval = setInterval(() => {
                updatePaymentTimers();
            }, TIMER_UPDATE_INTERVAL);
            
            autoRefreshTimer = setInterval(() => {
                const hasPendingOrders = document.querySelectorAll('.transaction-card[data-status="pending"], .transaction-card[data-status="challenge"], .transaction-card[data-status="cancel_requested"]').length > 0;
                
                if (hasPendingOrders) {
                    autoRefreshPage();
                }
            }, AUTO_REFRESH_INTERVAL);
        }

        // ========== STOP AUTO-REFRESH ==========
        function stopAutoRefresh() {
            if (autoRefreshTimer) clearInterval(autoRefreshTimer);
            if (timerUpdateInterval) clearInterval(timerUpdateInterval);
        }

        // ========== VISIBILITY CHANGE HANDLER ==========
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                stopAutoRefresh();
            } else {
                const hasPendingOrders = document.querySelectorAll('.transaction-card[data-status="pending"], .transaction-card[data-status="challenge"], .transaction-card[data-status="cancel_requested"]').length > 0;
                if (hasPendingOrders) {
                    startAutoRefresh();
                }
            }
        });

        // ========== PAYMENT DETAILS MODAL ==========
        function showPaymentDetails(orderId, orderNumber, statusText, date, paymentStatus, orderStatus) {
            showLoading();
            
            fetch('/NexusFigure/pages/purchase-history.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'check_payment=1&order_id=' + orderId
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                
                if (data.success) {
                    const statusMap = {
                        'paid': 'Lunas',
                        'settlement': 'Berhasil',
                        'capture': 'Berhasil',
                        'completed': 'Selesai',
                        'pending': 'Menunggu Pembayaran',
                        'waiting_payment': 'Menunggu Pembayaran',
                        'challenge': 'Dalam Peninjauan',
                        'expired': 'Kadaluarsa',
                        'cancelled': 'Dibatalkan',
                        'denied': 'Ditolak',
                        'cancel_requested': 'Menunggu Konfirmasi Batal'
                    };
                    
                    const paymentStatusText = statusMap[data.payment_status] || data.payment_status;
                    const orderStatusText = statusMap[data.order_status] || data.order_status;
                    
                    const modalContent = document.getElementById('paymentDetailsContent');
                    modalContent.innerHTML = `
                        <div class="modal-header">
                            <h2><i class="fas fa-info-circle"></i> Detail Status Pembayaran</h2>
                        </div>
                        <div style="margin-bottom: 25px;">
                            <div style="display: grid; grid-template-columns: 120px 1fr; gap: 15px; margin-bottom: 15px;">
                                <div style="font-weight: 600; color: #2c3e50;">Nomor Order:</div>
                                <div><strong>${orderNumber}</strong></div>
                                
                                <div style="font-weight: 600; color: #2c3e50;">Tanggal:</div>
                                <div>${date}</div>
                                
                                <div style="font-weight: 600; color: #2c3e50;">Status Pembayaran:</div>
                                <div>
                                    <span class="status-badge ${getStatusClass(data.payment_status)}" style="display: inline-flex;">
                                        <i class="${getStatusIcon(data.payment_status)}"></i> ${paymentStatusText}
                                    </span>
                                </div>
                                
                                <div style="font-weight: 600; color: #2c3e50;">Status Pesanan:</div>
                                <div>
                                    <span class="status-badge ${getStatusClass(data.order_status)}" style="display: inline-flex;">
                                        <i class="${getStatusIcon(data.order_status)}"></i> ${orderStatusText}
                                    </span>
                                </div>
                                
                                ${data.cancel_request == 1 ? `
                                <div style="font-weight: 600; color: #2c3e50;">Status Pembatalan:</div>
                                <div>
                                    ${data.cancel_approved_at ? 
                                        '<span class="status-badge status-cancelled-approved" style="display: inline-flex;"><i class="fas fa-check-circle"></i> Diproses Admin</span>' : 
                                        '<span class="status-badge status-cancel-requested" style="display: inline-flex;"><i class="fas fa-exclamation-triangle"></i> Menunggu Konfirmasi</span>'
                                    }
                                </div>
                                ` : ''}
                                
                                <div style="font-weight: 600; color: #2c3e50;">ID Transaksi:</div>
                                <div>${orderId}</div>
                            </div>
                            
                            <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; margin-top: 20px;">
                                <div style="display: flex; align-items: center; gap: 10px; color: ${getStatusColor(data.payment_status)};">
                                    <i class="${getStatusIcon(data.payment_status)} fa-lg"></i>
                                    <div>
                                        <strong>${getStatusMessage(data.payment_status)}</strong><br>
                                        <small>${getStatusDescription(data.payment_status)}</small>
                                    </div>
                                </div>
                            </div>
                            
                            ${data.payment_status === 'completed' || data.payment_status === 'paid' || data.payment_status === 'settlement' ? `
                            <div style="background: #d4edda; padding: 15px; border-radius: 10px; margin-top: 15px; color: #155724;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <i class="fas fa-check-circle fa-lg"></i>
                                    <div>
                                        <strong>Pembayaran sudah berhasil!</strong><br>
                                        <small>Pesanan Anda akan diproses oleh penjual.</small>
                                    </div>
                                </div>
                            </div>
                            ` : ''}
                            
                            ${data.cancel_request == 1 ? `
                            <div style="background: ${data.cancel_approved_at ? '#d4edda' : '#fff3cd'}; padding: 15px; border-radius: 10px; margin-top: 15px; color: ${data.cancel_approved_at ? '#155724' : '#856404'};">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <i class="fas fa-${data.cancel_approved_at ? 'check-circle' : 'exclamation-triangle'} fa-lg"></i>
                                    <div>
                                        <strong>${data.cancel_approved_at ? 'Permintaan pembatalan sudah diproses' : 'Permintaan pembatalan sedang diproses'}</strong><br>
                                        <small>${data.cancel_approved_at ? 'Admin sudah meninjau permintaan Anda' : 'Admin akan meninjau permintaan Anda segera'}</small>
                                    </div>
                                </div>
                            </div>
                            ` : ''}
                        </div>
                    `;
                    
                    document.getElementById('paymentDetailsModal').style.display = 'flex';
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                hideLoading();
                showNotification('❌ Error mengambil detail pembayaran', 'error');
                console.error('Error:', error);
            });
        }

        function getStatusClass(status) {
            const statusMap = {
                'paid': 'status-completed',
                'settlement': 'status-completed',
                'capture': 'status-completed',
                'completed': 'status-completed',
                'pending': 'status-pending',
                'waiting_payment': 'status-pending',
                'challenge': 'status-challenge',
                'expired': 'status-expired',
                'cancelled': 'status-cancelled',
                'denied': 'status-cancelled',
                'cancel_requested': 'status-cancel-requested'
            };
            return statusMap[status] || 'status-pending';
        }

        function getStatusIcon(status) {
            const iconMap = {
                'paid': 'fas fa-check-circle',
                'settlement': 'fas fa-check-circle',
                'capture': 'fas fa-check-circle',
                'completed': 'fas fa-check-circle',
                'pending': 'fas fa-clock',
                'waiting_payment': 'fas fa-clock',
                'challenge': 'fas fa-exclamation-triangle',
                'expired': 'fas fa-hourglass-end',
                'cancelled': 'fas fa-times-circle',
                'denied': 'fas fa-times-circle',
                'cancel_requested': 'fas fa-exclamation-triangle'
            };
            return iconMap[status] || 'fas fa-info-circle';
        }

        function getStatusColor(status) {
            const colorMap = {
                'paid': '#28a745',
                'settlement': '#28a745',
                'capture': '#28a745',
                'completed': '#28a745',
                'pending': '#ffc107',
                'waiting_payment': '#ffc107',
                'challenge': '#e65100',
                'expired': '#dc3545',
                'cancelled': '#dc3545',
                'denied': '#dc3545',
                'cancel_requested': '#ff9800'
            };
            return colorMap[status] || '#6c757d';
        }

        function getStatusMessage(status) {
            const messageMap = {
                'paid': 'Pembayaran Berhasil',
                'settlement': 'Pembayaran Berhasil',
                'capture': 'Pembayaran Berhasil',
                'completed': 'Pesanan Selesai',
                'pending': 'Menunggu Pembayaran',
                'waiting_payment': 'Menunggu Pembayaran',
                'challenge': 'Dalam Peninjauan',
                'expired': 'Pembayaran Kadaluarsa',
                'cancelled': 'Pesanan Dibatalkan',
                'denied': 'Pembayaran Ditolak',
                'cancel_requested': 'Menunggu Konfirmasi Pembatalan'
            };
            return messageMap[status] || 'Status Pembayaran';
        }

        function getStatusDescription(status) {
            const descMap = {
                'paid': 'Pembayaran Anda telah berhasil dan pesanan sedang diproses.',
                'settlement': 'Pembayaran Anda telah berhasil dan pesanan sedang diproses.',
                'capture': 'Pembayaran Anda telah berhasil dan pesanan sedang diproses.',
                'completed': 'Pesanan Anda telah selesai diproses.',
                'waiting_payment': 'Silakan selesaikan pembayaran sebelum waktu habis (24 jam).',
                'challenge': 'Pembayaran Anda sedang dalam peninjauan oleh sistem.',
                'expired': 'Waktu pembayaran telah habis (24 jam). Silakan buat pesanan baru.',
                'cancelled': 'Pesanan ini telah dibatalkan.',
                'denied': 'Pembayaran Anda ditolak oleh sistem.',
                'cancel_requested': 'Permintaan pembatalan sedang menunggu persetujuan admin.'
            };
            return descMap[status] || 'Menunggu update status.';
        }

        // ========== PAY NOW FUNCTION dengan cek timer 24 jam ==========
        function payNowDirect(orderId, orderNumber) {
            const payButton = document.querySelector(`.pay-now-btn[data-order-id="${orderId}"]`);
            if (payButton && payButton.disabled) {
                showNotification('❌ Pesanan ini sudah dibayar', 'error');
                return;
            }
            
            showLoading();
            showNotification('⏳ Memeriksa status pembayaran...', 'info');
            
            fetch('/NexusFigure/pages/purchase-history.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'check_payment=1&order_id=' + orderId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (data.payment_status === 'paid' || data.payment_status === 'settlement' || 
                        data.payment_status === 'capture' || data.payment_status === 'completed') {
                        hideLoading();
                        showNotification('✅ Pesanan ini sudah dibayar', 'success');
                        
                        if (payButton) {
                            payButton.disabled = true;
                            payButton.className = 'btn btn-success paid-button btn-small';
                            payButton.innerHTML = '<i class="fas fa-check-circle"></i> Sudah Dibayar';
                            
                            const actionButtons = payButton.closest('.action-buttons');
                            const orderDisplay = payButton.getAttribute('data-order-number');
                            
                            // Cek apakah order sedang diproses atau belum
                            const card = payButton.closest('.transaction-card');
                            const isProcessing = card && card.querySelector('.status-badge.status-processing');
                            
                            if (!isProcessing) {
                                const cancelRequestBtn = document.createElement('button');
                                cancelRequestBtn.className = 'btn btn-cancel-request btn-small';
                                cancelRequestBtn.innerHTML = '<i class="fas fa-ban"></i> Minta Pembatalan';
                                cancelRequestBtn.onclick = () => showCancelRequestModal(orderId, orderDisplay);
                                actionButtons.appendChild(cancelRequestBtn);
                            }
                            
                            const reorderBtn = document.createElement('button');
                            reorderBtn.className = 'btn btn-primary btn-small';
                            reorderBtn.innerHTML = '<i class="fas fa-redo"></i> Beli Lagi';
                            reorderBtn.onclick = () => reorderItems(orderId);
                            actionButtons.appendChild(reorderBtn);
                            
                            // Clear existing buttons except check status
                            const checkStatusBtn = actionButtons.querySelector('.btn-secondary');
                            actionButtons.innerHTML = '';
                            if (!isProcessing) {
                                actionButtons.appendChild(cancelRequestBtn);
                            }
                            actionButtons.appendChild(reorderBtn);
                            actionButtons.appendChild(checkStatusBtn);
                        }
                        
                        const card = payButton ? payButton.closest('.transaction-card') : null;
                        if (card) {
                            card.classList.add('completed');
                            card.setAttribute('data-status', 'completed');
                            card.setAttribute('data-is-paid', 'true');
                            
                            const badge = card.querySelector('.status-badge');
                            if (badge) {
                                badge.className = 'status-badge status-completed';
                                badge.innerHTML = '<i class="fas fa-check-circle"></i> Selesai';
                            }
                            
                            const headerDiv = card.querySelector('.transaction-header > div');
                            if (headerDiv && !headerDiv.querySelector('.status-display')) {
                                const statusDisplay = document.createElement('div');
                                statusDisplay.className = 'status-display completed';
                                statusDisplay.innerHTML = `
                                    <i class="fas fa-check-circle"></i>
                                    <div>
                                        <strong>Pembayaran sudah berhasil!</strong><br>
                                        <small>Status: ${data.order_status}</small>
                                    </div>
                                `;
                                headerDiv.appendChild(statusDisplay);
                            }
                        }
                        
                        return;
                    } 
                    else if (data.payment_status === 'expired' || data.payment_status === 'cancelled' || 
                             data.payment_status === 'denied' || data.is_expired) {
                        hideLoading();
                        showNotification('⏰ Pesanan ini sudah kadaluarsa atau dibatalkan', 'warning');
                        return;
                    }
                    
                    hideLoading();
                    if (confirm('Lanjutkan pembayaran untuk Order ' + orderNumber + '?\n\nWaktu tersisa: ' + formatRemainingTime(data.remaining_time))) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.style.display = 'none';
                        
                        const input1 = document.createElement('input');
                        input1.type = 'hidden';
                        input1.name = 'pay_now';
                        input1.value = '1';
                        
                        const input2 = document.createElement('input');
                        input2.type = 'hidden';
                        input2.name = 'order_id';
                        input2.value = orderId;
                        
                        form.appendChild(input1);
                        form.appendChild(input2);
                        document.body.appendChild(form);
                        form.submit();
                    }
                } else {
                    hideLoading();
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                hideLoading();
                showNotification('❌ Error checking payment status', 'error');
                console.error('Error:', error);
            });
        }

        function formatRemainingTime(seconds) {
            if (!seconds || seconds <= 0) return 'Waktu habis';
            
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            return `${hours} jam ${minutes} menit`;
        }

        // ========== CHECK PAYMENT STATUS dengan timer 24 jam ==========
        function checkPaymentStatus(orderId, orderNumber = '') {
            showLoading();
            
            fetch('/NexusFigure/pages/purchase-history.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'check_payment=1&order_id=' + orderId
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                
                if (data.success) {
                    if (data.payment_status === 'paid' || data.payment_status === 'settlement' || 
                        data.payment_status === 'capture' || data.payment_status === 'completed') {
                        showNotification('✅ Pembayaran berhasil! Memperbarui...', 'success');
                        
                        const payButton = document.querySelector(`.pay-now-btn[data-order-id="${orderId}"]`);
                        if (payButton) {
                            payButton.disabled = true;
                            payButton.className = 'btn btn-success paid-button btn-small';
                            payButton.innerHTML = '<i class="fas fa-check-circle"></i> Sudah Dibayar';
                        }
                        
                        setTimeout(() => window.location.reload(), 1500);
                    } else if (data.payment_status === 'waiting_payment') {
                        if (data.is_expired) {
                            showNotification('⏰ Pembayaran telah kadaluarsa (24 jam)', 'error');
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            showNotification('⏳ Menunggu pembayaran. Sisa waktu: ' + formatRemainingTime(data.remaining_time), 'warning');
                        }
                    } else if (data.payment_status === 'challenge') {
                        showNotification('⚠️ Pembayaran dalam peninjauan', 'warning');
                    } else if (data.payment_status === 'expired' || data.is_expired) {
                        showNotification('⏰ Pembayaran telah kadaluarsa (24 jam)', 'error');
                        setTimeout(() => window.location.reload(), 1500);
                    } else if (data.payment_status === 'cancelled' || data.payment_status === 'denied') {
                        showNotification('❌ Pesanan telah dibatalkan', 'error');
                    } else if (data.payment_status === 'cancel_requested') {
                        if (data.cancel_approved_at) {
                            showNotification('✅ Permintaan pembatalan sudah diproses admin', 'success');
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            showNotification('⚠️ Permintaan pembatalan sedang diproses', 'warning');
                        }
                    } else {
                        showNotification('ℹ️ Status: ' + data.payment_status, 'info');
                    }
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                hideLoading();
                showNotification('❌ Error checking payment status', 'error');
                console.error('Error:', error);
            });
        }

        // ========== NOTIFICATION SYSTEM ==========
        let lastNotificationTime = 0;
        const NOTIFICATION_COOLDOWN = 2000;
        
        function showNotification(message, type = 'info') {
            if (message.includes('Auto-refresh') || message.includes('auto-refresh')) {
                return;
            }
            
            const now = Date.now();
            
            if (now - lastNotificationTime < NOTIFICATION_COOLDOWN) {
                return;
            }
            
            lastNotificationTime = now;
            
            const existingNotifications = document.querySelectorAll('.notification');
            existingNotifications.forEach(notification => {
                notification.classList.add('hide');
                setTimeout(() => notification.remove(), 300);
            });
            
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.style.display = 'flex';
            
            let icon = '<i class="fas fa-info-circle"></i>';
            switch(type) {
                case 'success': icon = '<i class="fas fa-check-circle"></i>'; break;
                case 'error': icon = '<i class="fas fa-exclamation-circle"></i>'; break;
                case 'warning': icon = '<i class="fas fa-exclamation-triangle"></i>'; break;
            }
            
            notification.innerHTML = `
                ${icon}
                <span>${message}</span>
            `;
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.classList.add('hide');
                    setTimeout(() => notification.remove(), 300);
                }
            }, 4000);
        }

        function showLoading() {
            document.getElementById('loadingOverlay').style.display = 'flex';
        }

        function hideLoading() {
            document.getElementById('loadingOverlay').style.display = 'none';
        }

        function filterTransactions(status) {
            const cards = document.querySelectorAll('.transaction-card[data-status]');
            const buttons = document.querySelectorAll('.filter-btn');
            
            buttons.forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            cards.forEach(card => {
                if (status === 'all') {
                    card.style.display = 'block';
                } else {
                    if (card.dataset.status === status) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                }
            });
            
            document.getElementById('activeTransactionsList').scrollIntoView({ 
                behavior: 'smooth', 
                block: 'start' 
            });
        }

        function reorderItems(orderId) {
            showLoading();
            showNotification('⏳ Memproses permintaan beli lagi...', 'info');
            
            // Kirim request untuk mendapatkan detail produk dari order
            // Use the server's existing recreate_order endpoint (expects JSON body)
            fetch(`/NexusFigure/API/recreate_order.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ order_id: orderId })
                })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                
                if (data.success) {
                    // If API signals a direct buy (single product), redirect to checkout with product and qty
                    if (data.direct_buy === true && data.product_id) {
                        showNotification('✅ Mengarahkan ke checkout...', 'success');
                        setTimeout(() => {
                            const qty = data.quantity ? data.quantity : 1;
                            window.location.href = '/NexusFigure/pages/checkout.php?id=' + encodeURIComponent(data.product_id) + '&qty=' + encodeURIComponent(qty);
                        }, 700);
                        return;
                    }

                    // If API returned a full redirect URL (legacy), follow it
                    if (data.redirect_url) {
                        showNotification('✅ Produk ditambahkan ke keranjang!', 'success');
                        setTimeout(() => {
                            window.location.href = data.redirect_url;
                        }, 700);
                        return;
                    }

                    // Otherwise assume items were added to cart; go to checkout to review
                    if (data.message) {
                        showNotification('✅ ' + data.message, 'success');
                        setTimeout(() => {
                            window.location.href = '/NexusFigure/pages/checkout.php';
                        }, 700);
                        return;
                    }
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                hideLoading();
                showNotification('❌ Error: ' + error.message, 'error');
                console.error('Error:', error);
            });
        }

        function retryPayment(orderId) {
            if (!confirm('Order telah kadaluarsa/dibatalkan. Buat order baru dengan item yang sama?')) {
                return;
            }
            
            showLoading();
            showNotification('⏳ Membuat order baru...', 'info');
            
            const payload = { order_id: orderId };
                fetch('/NexusFigure/API/recreate_order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(payload)
                })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                hideLoading();
                
                if (data.success) {
                    showNotification('✅ Order baru berhasil dibuat', 'success');
                    
                    setTimeout(() => {
                        if (data.direct_buy && data.product_id && data.quantity) {
                            window.location.href = '/NexusFigure/pages/checkout.php?id=' + data.product_id + '&qty=' + data.quantity;
                        } else if (data.new_order_id) {
                            window.location.href = '/NexusFigure/pages/checkout.php?retry_order=' + data.new_order_id;
                        } else {
                            window.location.href = '/NexusFigure/pages/checkout.php';
                        }
                    }, 1500);
                } else {
                    showNotification('❌ ' + (data.message || 'Gagal membuat order baru'), 'error');
                }
            })
            .catch(error => {
                hideLoading();
                console.error('Error creating new order:', error);
                    showNotification('❌ Error: ' + error.message, 'error');
                });
            }

            function continuePaymentWithSnap(orderId) {
                showLoading();
                showNotification('⏳ Membuka halaman pembayaran...', 'info');
                
                const formData = new FormData();
                formData.append('pay_now', '1');
                formData.append('order_id', orderId);
                formData.append('ajax_request', '1');
                
                fetch('/NexusFigure/pages/purchase-history.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    hideLoading();
                    
                    if (data.success && data.snap_token) {
                        if (typeof snap !== 'undefined' && typeof snap.pay === 'function') {
                            openSnapPaymentModal(data.snap_token, data.order_id, data.order_number);
                        } else {
                            openVTWebFallback(data.snap_token);
                        }
                    } else {
                        showNotification('❌ Gagal mendapatkan token pembayaran', 'error');
                    }
                })
                .catch(error => {
                    hideLoading();
                    showNotification('❌ Error: ' + error.message, 'error');
                    console.error('Error:', error);
                });
            }

            function openSnapPaymentModal(snapToken, orderId, orderNumber) {
                window.paymentStartTime = Date.now();
                window.currentOrderId = orderId;
                window.paymentInProgress = true;
                window.minimumPaymentTime = 5000;
                
                console.log('🚀 Starting payment for order:', orderId, 'Number:', orderNumber);
                
                const paymentCallbacks = {
                    onSuccess: function(result) {
                        console.log('✅ Payment success:', result);
                        window.paymentInProgress = false;
                        window.currentOrderId = null;
                        window.paymentStartTime = null;
                        
                        showNotification('✅ Pembayaran berhasil!', 'success');
                        setTimeout(() => {
                            window.location.href = '/NexusFigure/pages/purchase-history.php?success=1';
                        }, 1500);
                    },
                    onPending: function(result) {
                        console.log('⏳ Payment pending:', result);
                        window.paymentInProgress = false;
                        window.currentOrderId = null;
                        window.paymentStartTime = null;
                        
                        showNotification('⏳ Pembayaran pending...', 'info');
                        setTimeout(() => {
                            window.location.href = '/NexusFigure/pages/purchase-history.php?pending=1';
                        }, 1500);
                    },
                    onError: function(result) {
                        console.log('❌ Payment error:', result);
                        window.paymentInProgress = false;
                        window.currentOrderId = null;
                        window.paymentStartTime = null;
                        
                        showNotification('❌ Pembayaran gagal: ' + (result.status_message || 'Error'), 'error');
                    },
                    onClose: function() {
                        console.log('🔄 Payment popup closed');
                        
                        const elapsedTime = Date.now() - window.paymentStartTime;
                        console.log('⏱️ Time spent:', elapsedTime, 'ms');
                        
                        setTimeout(function() {
                            window.paymentInProgress = false;
                            window.currentOrderId = null;
                            window.paymentStartTime = null;
                        }, 10000);
                        
                        if (elapsedTime < window.minimumPaymentTime) {
                            console.log('❌ User closed too quickly (' + elapsedTime + 'ms < ' + window.minimumPaymentTime + 'ms) - CANCELLING');
                            
                            handlePaymentCancelled(orderId, true);
                            
                            showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                            return;
                        }
                        
                        console.log('⏰ User spent enough time (' + elapsedTime + 'ms) - checking payment status...');
                        
                        fetch('/NexusFigure/api/check_payment.php?order_id=' + orderId)
                        .then(function(response) {
                            if (!response.ok) {
                                throw new Error('Network response was not ok');
                            }
                            return response.json();
                        })
                        .then(function(data) {
                            console.log('📊 Payment status response:', data);
                            
                            window.paymentInProgress = false;
                            
                            if (!data.success) {
                                console.log('❌ Check payment failed');
                                showNotification('Silakan cek status pembayaran di riwayat pesanan.', 'info');
                                return;
                            }
                            
                            var paymentStatus = data.payment_status;
                            console.log('Current payment status:', paymentStatus);
                            
                            if (paymentStatus === 'waiting_payment') {
                                console.log('❌ Status still waiting_payment - user cancelled without selecting method');
                                handlePaymentCancelled(orderId, true);
                                
                                showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                            } else if (paymentStatus === 'pending') {
                                console.log('✅ Status is pending - user selected payment method');
                                showNotification('Pembayaran sedang diproses. Silakan cek status di riwayat.', 'info');
                            } else if (paymentStatus === 'paid' || paymentStatus === 'settlement') {
                                console.log('✅ Payment successful');
                                // ✅ FIXED: Langsung redirect tanpa popup
                                window.location.href = '/NexusFigure/pages/purchase-history.php?success=1';
                            } else if (paymentStatus === 'expired' || paymentStatus === 'cancelled') {
                                console.log('❌ Payment ' + paymentStatus);
                                showNotification('Pembayaran ' + paymentStatus, 'warning');
                            } else {
                                console.log('ℹ️ Other status:', paymentStatus);
                                showNotification('Silakan cek status pembayaran di halaman riwayat.', 'info');
                            }
                        })
                        .catch(function(error) {
                            console.error('❌ Error checking payment status:', error);
                            
                            window.paymentInProgress = false;
                            
                            if (elapsedTime < 10000) {
                                console.log('Error occurred and time < 10s - CANCELLING');
                                handlePaymentCancelled(orderId, true);
                            } else {
                                console.log('Error occurred but time >= 10s - not cancelling');
                            }
                        });
                    }
                };
                
                try {
                    snap.pay(snapToken, paymentCallbacks);
                } catch (error) {
                    console.error('❌ Error executing snap.pay:', error);
                    showNotification('❌ Error membuka pembayaran: ' + error.message, 'error');
                }
            }

            function handlePaymentCancelled(orderId, forceCancel) {
                console.log('🔄 Handling cancelled payment for order:', orderId);
                
                fetch('/NexusFigure/api/update_stock_on_cancel.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        order_id: orderId,
                        action: 'cancel',
                        timestamp: new Date().toISOString()
                    })
                })
                .then(function(response) {
                    if (!response.ok) {
                        throw new Error('HTTP error! Status: ' + response.status);
                    }
                    return response.json();
                })
                .then(function(data) {
                    if (data.success) {
                        console.log('✅ Stock returned via API:', data.message);
                        
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.style.display = 'none';
                        
                        const input1 = document.createElement('input');
                        input1.type = 'hidden';
                        input1.name = 'cancel_order';
                        input1.value = '1';
                        
                        const input2 = document.createElement('input');
                        input2.type = 'hidden';
                        input2.name = 'order_id';
                        input2.value = orderId;
                        
                        form.appendChild(input1);
                        form.appendChild(input2);
                        document.body.appendChild(form);
                        form.submit();
                        
                    } else {
                        console.error('❌ API failed:', data.message);
                        showNotification('Gagal mengembalikan stok: ' + data.message, 'error');
                    }
                })
                .catch(function(error) {
                    console.error('❌ Network error:', error);
                    showNotification('Terjadi kesalahan jaringan. Silakan refresh halaman.', 'error');
                });
            }

            function createNewOrderFromOld(orderId) {
                if (confirm('Order telah kadaluarsa/dibatalkan. Buat order baru dengan item yang sama?')) {
                    showLoading();
                    showNotification('⏳ Membuat order baru...', 'info');
                    
                    const formData = new FormData();
                    formData.append('order_id', orderId);
                    formData.append('user_id', '<?php echo isset($userId) ? $userId : 0; ?>');
                    
                    fetch('/NexusFigure/api/recreate_order.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok');
                        }
                        return response.json();
                    })
                    .then(data => {
                        hideLoading();
                        
                        if (data.success) {
                            showNotification('✅ Order baru berhasil dibuat', 'success');
                            
                            setTimeout(() => {
                                if (data.direct_buy && data.product_id && data.quantity) {
                                    window.location.href = '/NexusFigure/pages/checkout.php?id=' + data.product_id + '&qty=' + data.quantity;
                                } else if (data.new_order_id) {
                                    window.location.href = '/NexusFigure/pages/checkout.php?retry_order=' + data.new_order_id;
                                } else {
                                    window.location.href = '/NexusFigure/pages/checkout.php';
                                }
                            }, 1500);
                        } else {
                            showNotification('❌ ' + (data.message || 'Gagal membuat order baru'), 'error');
                        }
                    })
                    .catch(error => {
                        hideLoading();
                        console.error('Error creating new order:', error);
                        showNotification('❌ Error: ' + error.message, 'error');
                    });
                }
            }

            function openVTWebFallback(snapToken) {
                const vtwebUrl = 'https://app.sandbox.midtrans.com/snap/v2/vtweb/' + snapToken;
                const paymentWindow = window.open(vtwebUrl, 'midtrans_payment', 
                    'width=500,height=700,scrollbars=yes,resizable=yes');
                
                if (paymentWindow) {
                    const checkWindow = setInterval(() => {
                        if (paymentWindow.closed) {
                            clearInterval(checkWindow);
                            window.location.href = '/NexusFigure/pages/purchase-history.php';
                        }
                    }, 1000);
                } else {
                    alert('⚠️ Popup diblokir! Mengarahkan ke halaman pembayaran...');
                    window.location.href = vtwebUrl;
                }
            }

            function viewInvoice(orderId, orderNumber) {
                alert('Invoice untuk order ' + orderNumber + '\n\nFitur ini akan dikembangkan lebih lanjut.');
            }

            function toggleDropdown() {
                const dropdown = document.getElementById('userDropdown');
                dropdown.classList.toggle('show');
            }

            // ========== CLOSE MODALS ON OUTSIDE CLICK ==========
            window.addEventListener('click', function(e) {
                const dropdown = document.getElementById('userDropdown');
                const profileIcon = document.querySelector('.profile-icon');
                
                if (dropdown && !profileIcon.contains(e.target) && !dropdown.contains(e.target)) {
                    dropdown.classList.remove('show');
                }
                
                // Close modals when clicking outside
                const modals = document.querySelectorAll('.modal');
                modals.forEach(modal => {
                    if (e.target === modal) {
                        modal.style.display = 'none';
                    }
                });
            });

            // ========== INITIALIZE ON PAGE LOAD ==========
            document.addEventListener('DOMContentLoaded', function() {
                removeFadeOutEffect();
                
                updatePaymentTimers();
                
                const hasPendingOrders = document.querySelectorAll('.transaction-card[data-status="pending"], .transaction-card[data-status="challenge"], .transaction-card[data-status="cancel_requested"]').length > 0;
                
                if (hasPendingOrders) {
                    startAutoRefresh();
                    autoRefreshPaymentStatus();
                }
                
                document.querySelectorAll('.pay-now-btn').forEach(button => {
                    button.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        
                        const orderId = this.getAttribute('data-order-id');
                        
                        if (orderId) {
                            continuePaymentWithSnap(orderId);
                        }
                    });
                });
            });

            window.addEventListener('pageshow', function(event) {
                if (event.persisted) {
                    removeFadeOutEffect();
                }
            });
        </script>

        <?php if (isset($_SESSION['stock_return_log']) && $_SESSION['stock_return_log']['order_id']): ?>
        <script>
            console.log('📊 ===== STOCK RETURN DEBUG LOG =====');
            console.log('Order ID: <?php echo $_SESSION['stock_return_log']['order_id']; ?>');
            console.log('Items Returned: <?php echo $_SESSION['stock_return_log']['returned_items']; ?>');
            console.log('Timestamp: <?php echo $_SESSION['stock_return_log']['timestamp']; ?>');
            console.log('==================================');
        </script>
        <?php 
            unset($_SESSION['stock_return_log']); 
        endif; 
        ?>
        <script>
            // ========== NOTIFICATION FUNCTIONS ==========
        function toggleNotifications() {
            const panel = document.getElementById('notificationPanel');
            panel.classList.toggle('active');

            // Close when clicking outside
            document.addEventListener('click', function closePanel(e) {
                if (!panel.contains(e.target) && !e.target.closest('.notification-bell')) {
                    panel.classList.remove('active');
                    document.removeEventListener('click', closePanel);
                }
            });
        }

        // Mark notification as read via AJAX (tanpa reload halaman)
        function markNotificationAsRead(notifId, orderId) {
            fetch(`purchase-history.php?mark_notification_read=${notifId}&order_id=${orderId}`, {
                method: 'GET'
            })
            .then(response => {
                // Hapus notifikasi dari UI
                const notifItem = document.querySelector(`.notification-item[data-notif-id="${notifId}"]`);
                if (notifItem) {
                    notifItem.style.opacity = '0';
                    notifItem.style.transform = 'translateX(100px)';
                    setTimeout(() => {
                        notifItem.remove();

                        // Update badge count
                        updateNotificationBadge();

                        // Jika tidak ada notifikasi lagi, update UI
                        const notificationList = document.querySelector('.notification-list');
                        if (notificationList.querySelectorAll('.notification-item').length === 0) {
                            showEmptyNotificationState();
                        }
                    }, 300);
                }
            })
            .catch(error => console.error('Error:', error));
        }

        function updateNotificationBadge() {
            const badge = document.getElementById('notificationBadge');
            if (badge) {
                const currentCount = parseInt(badge.textContent);
                if (currentCount > 1) {
                    badge.textContent = currentCount - 1;
                } else {
                    badge.remove();
                    // Sembunyikan panel jika badge hilang
                    document.getElementById('notificationPanel').classList.remove('active');
                }
            }
        }

        function showEmptyNotificationState() {
            const notificationList = document.querySelector('.notification-list');
            if (notificationList) {
                notificationList.innerHTML = `
                    <div class="notification-empty">
                        <i class="fas fa-bell-slash"></i>
                        <p>Tidak ada notifikasi baru</p>
                    </div>
                `;
            }
        }

        // Auto-show toast notification jika ada notifikasi baru
        function showNewNotificationToast(notification) {
            const toast = document.createElement('div');
            toast.className = 'notification-toast show';
            toast.dataset.notifId = notification.id;

            let iconClass = 'fas fa-info-circle';
            let iconColor = '#8b6f47';
            let bgColor = '#f5f5f5';

            switch(notification.type) {
                case 'processing':
                    iconClass = 'fas fa-cogs';
                    iconColor = '#2196f3';
                    bgColor = '#e3f2fd';
                    break;
                case 'shipped':
                    iconClass = 'fas fa-truck';
                    iconColor = '#ff9800';
                    bgColor = '#fff3e0';
                    break;
                case 'delivered':
                    iconClass = 'fas fa-check-circle';
                    iconColor = '#4caf50';
                    bgColor = '#e8f5e9';
                    break;
            }

            toast.innerHTML = `
                <div class="toast-header">
                    <div class="toast-icon" style="background: ${bgColor}; color: ${iconColor};">
                        <i class="${iconClass}"></i>
                    </div>
                    <div class="toast-title">Update Status Pesanan</div>
                </div>
                <div class="toast-message">${notification.message}</div>
                <div class="toast-actions">
                    <button class="btn-notification-ok" onclick="markNotificationAsRead(${notification.id}, ${notification.order_id}); this.closest('.notification-toast').remove()">
                        <i class="fas fa-check"></i> Oke
                    </button>
                    <a href="/NexusFigure/pages/order-status.php?id=${notification.order_id}" class="btn-notification-detail">
                        <i class="fas fa-eye"></i> Lihat Detail
                    </a>
                </div>
            `;

            document.body.appendChild(toast);

            // Auto-hide setelah 10 detik
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.style.animation = 'slideOutRight 0.5s ease';
                    setTimeout(() => toast.remove(), 500);
                }
            }, 10000);
        }

        // Check for new notifications via AJAX setiap 30 detik
        function checkForNewNotifications() {
            if (!document.hidden) {
                fetch('get_notifications.php?check_new=1')
                    .then(response => response.json())
                    .then(data => {
                        if (data.new_notifications && data.new_notifications.length > 0) {
                            // Update badge
                            let badge = document.getElementById('notificationBadge');
                            if (!badge) {
                                badge = document.createElement('span');
                                badge.id = 'notificationBadge';
                                badge.className = 'notification-badge';
                                document.querySelector('.notification-bell').appendChild(badge);
                            }
                            badge.textContent = parseInt(badge.textContent || 0) + data.new_notifications.length;

                            // Show toast untuk setiap notifikasi baru
                            data.new_notifications.forEach(notif => {
                                showNewNotificationToast(notif);
                            });
                        }
                    })
                    .catch(error => console.error('Error checking notifications:', error));
            }
        }

        // Start checking for notifications
        setInterval(checkForNewNotifications, 30000);

        // ========== AUTO-SCROLL TO NOTIFICATION ==========
        // Jika ada parameter order_id di URL, scroll ke order tersebut
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const orderId = urlParams.get('order_id');

            if (orderId) {
                const orderCard = document.querySelector(`.transaction-card[data-order-id="${orderId}"]`);
                if (orderCard) {
                    setTimeout(() => {
                        orderCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        orderCard.style.animation = 'highlight 2s ease';
                    }, 500);
                }
            }
        });

        // Highlight animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes highlight {
                0% { box-shadow: 0 0 0 0 rgba(139, 111, 71, 0.7); }
                70% { box-shadow: 0 0 0 20px rgba(139, 111, 71, 0); }
                100% { box-shadow: 0 0 0 0 rgba(139, 111, 71, 0); }
            }
        `;
        document.head.appendChild(style);

        // ========== INITIALIZE NOTIFICATIONS ==========
        // Tampilkan semua notifikasi yang belum dibaca dari session
        <?php if (isset($_SESSION['customer_notifications'][$userId]) && !empty($_SESSION['customer_notifications'][$userId])): ?>
            <?php foreach ($_SESSION['customer_notifications'][$userId] as $notif): ?>
                showNewNotificationToast({
                    id: 'session_<?php echo $notif['timestamp']; ?>',
                    type: '<?php echo $notif['type']; ?>',
                    message: '<?php echo addslashes($notif['message']); ?>',
                    order_id: <?php echo $notif['order_id']; ?>
                });
            <?php endforeach; ?>
            <?php unset($_SESSION['customer_notifications'][$userId]); ?>
        <?php endif; ?>
        </script>

    </body>
    </html>
