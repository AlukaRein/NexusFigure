<?php
session_start();

// Check if user is admin/penjual
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? '';
$conn = get_db_connection();
function get_fixed_image_path($image_path, $product_id = null) {
    if (empty($image_path)) {
        return 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22%3E%3Crect fill=%22%23f0f0f0%22 width=%22100%22 height=%22100%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 text-anchor=%22middle%22 dy=%22.3em%22 fill=%22%23999%22 font-size=%2212%22%3ENo Image%3C/text%3E%3C/svg%3E';
    }
    
    if (strpos($image_path, 'http://') === 0 || 
        strpos($image_path, 'https://') === 0 || 
        strpos($image_path, 'data:image') === 0) {
        return $image_path;
    }
    
    $image_path = trim($image_path, '/');
    
    if (strpos($image_path, 'NexusFigure') === 0) {
        return '/' . $image_path;
    }
    
    if (strpos($image_path, 'images/') === 0) {
        return '/NexusFigure/' . $image_path;
    }
    
    return '/NexusFigure/' . $image_path;
}

// Handle status update including cancel approval
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_status'])) {
        $orderId = intval($_POST['id_order']);
        $newStatus = $conn->real_escape_string($_POST['status']);
        
        // Cek status sebelumnya
        $oldStatus = '';
        
        // Ambil status lama dan info customer
        $getOldStatus = $conn->query("
            SELECT o.order_status, o.payment_status, o.order_number, 
                   a.id_account, a.username, a.email, a.full_name 
            FROM orders o 
            JOIN account a ON o.id_account = a.id_account 
            WHERE o.id_order = $orderId
        ");
        // Initialize variables
        $currentPaymentStatus = 'pending';
        $customerId = null;
        $customerInfo = [];
        
        if ($getOldStatus && $getOldStatus->num_rows > 0) {
            $row = $getOldStatus->fetch_assoc();
            $oldStatus = $row['order_status'];
            $currentPaymentStatus = $row['payment_status'];
            $customerId = $row['id_account'];
            $customerInfo = $row;
        }

        // PERBAIKAN: Update status dengan sinkronisasi payment_status otomatis
        $updateQuery = "UPDATE orders SET order_status = '$newStatus', updated_at = NOW() WHERE id_order = $orderId";
        
        // Jika mengubah status menjadi cancelled langsung dari admin
        if ($newStatus === 'cancelled') {
            // Ambil alasan pembatalan dari form
            $cancelReason = $conn->real_escape_string($_POST['cancel_reason'] ?? 'Pesanan dibatalkan oleh admin');
            $cancelAdminNote = $conn->real_escape_string($_POST['cancel_admin_note'] ?? '');
            
            $updateQuery = "UPDATE orders SET 
                            order_status = 'cancelled', 
                            payment_status = 'cancelled',
                            updated_at = NOW()
                            WHERE id_order = $orderId";
            
            // Kembalikan stok jika dibatalkan
            require_once __DIR__ . '/../inc/order_helpers.php';
            returnStockOnCancel($orderId);
            
            // TAMBAHAN: Simpan notifikasi untuk customer
            if (isset($customerId)) {
                // Simpan notifikasi ke session atau database
                $_SESSION['customer_notifications'][$customerId][] = [
                    'type' => 'order_cancelled',
                    'message' => "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " telah dibatalkan oleh admin. Saldo telah dikembalikan ke e-wallet Anda.",
                    'admin_note' => $cancelAdminNote,
                    'related_id' => $orderId,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
                
                // Juga simpan ke database untuk persistensi
                $notificationMessage = "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " telah dibatalkan. Saldo Anda telah dikembalikan ke e-wallet.";
                $escapedMessage = $conn->real_escape_string($notificationMessage);
                $notifQuery = "INSERT INTO notifications (user_id, type, message, related_id, is_read, created_at) 
                               VALUES ($customerId, 'order_cancelled', '$escapedMessage', $orderId, 0, NOW())";
                if (!$conn->query($notifQuery)) {
                    error_log("ERROR INSERT NOTIFICATION: " . $conn->error);
                }
            }
        }
        
        // Debug: Log query
        // ========== DEBUG SEBELUM QUERY ==========
        echo "<div style='background:red;color:white;padding:20px;margin:20px;'>";
        echo "<h3>🚨 FINAL DEBUG BEFORE LINE 117</h3>";
            
        // 1. Tampilkan query
        echo "<p><strong>Query yang akan dijalankan:</strong></p>";
        echo "<pre style='background:black;color:lime;padding:10px;'>" . htmlspecialchars($updateQuery) . "</pre>";
            
        // 2. Cek semua constraint
        $constraints = $conn->query("
            SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME 
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
            WHERE TABLE_NAME = 'orders' AND TABLE_SCHEMA = DATABASE()
        ");
        echo "<p><strong>Constraints pada tabel orders:</strong></p>";
        if ($constraints->num_rows > 0) {
            while ($c = $constraints->fetch_assoc()) {
                echo "- {$c['CONSTRAINT_NAME']} on {$c['COLUMN_NAME']} → {$c['REFERENCED_TABLE_NAME']}<br>";
            }
        } else {
            echo "Tidak ada constraint<br>";
        }
        
        // 3. Coba jalankan query manual
        echo "<p><strong>Mencoba menjalankan query...</strong></p>";

        if ($conn->query($updateQuery)) {
            // PERBAIKAN: Sinkronkan payment_status otomatis berdasarkan order_status
            $pendingLike = ["pending", "waiting_payment", ""];
            $normalizedNew = strtolower($newStatus);
            
            if (in_array($normalizedNew, ['processing','shipped','delivered','completed'])) {
                // Update payment_status ke 'paid' jika belum
                if (in_array(strtolower($currentPaymentStatus), $pendingLike)) {
                    $conn->query("UPDATE orders SET payment_status = 'paid' WHERE id_order = $orderId");
                }
            }
            // Jika admin set ke pending, pastikan payment_status juga pending
            elseif ($normalizedNew === 'pending') {
                if (!in_array(strtolower($currentPaymentStatus), $pendingLike)) {
                    $conn->query("UPDATE orders SET payment_status = 'waiting_payment' WHERE id_order = $orderId");
                }
            }
            
            // Simpan notifikasi untuk customer berdasarkan status (kecuali cancelled yang sudah ditangani di atas)
            if ($newStatus !== 'cancelled' && isset($customerId) && $oldStatus !== $newStatus) {
                $notificationMessage = '';
                $notificationType = '';
                
                switch($newStatus) {
                    case 'processing':
                        $notificationMessage = "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " sedang diproses.";
                        $notificationType = 'processing';
                        break;
                    case 'shipped':
                        $notificationMessage = "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " telah dikirim.";
                        $notificationType = 'shipped';
                        break;
                    case 'delivered':
                        $notificationMessage = "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " telah sampai. Terima kasih telah berbelanja!";
                        $notificationType = 'delivered';
                        break;
                    case 'pending':
                        $notificationMessage = "Pesanan #" . ($customerInfo['order_number'] ?? $orderId) . " ditandai sebagai menunggu pembayaran.";
                        $notificationType = 'pending';
                        break;
                }
                
                // Simpan notifikasi ke database jika ada pesan
                if ($notificationMessage) {
                    $notifQuery2 = "INSERT INTO notifications (user_id, type, message, related_id, is_read, created_at) 
                                    VALUES ($customerId, '$notificationType', '" . $conn->real_escape_string($notificationMessage) . "', $orderId, 0, NOW())";
                    if (!$conn->query($notifQuery2)) {
                        error_log("ERROR INSERT NOTIFICATION 2: " . $conn->error);
                    }
                }
            }
            
            // Jika status berubah menjadi completed, buat notifikasi
            if ($oldStatus !== 'delivered' && $newStatus === 'delivered') {
                $notificationMessage = "Pesanan #" . $orderId . " telah selesai diproses!";
                $notificationType = "success";
                
                $_SESSION['admin_notifications'][] = [
                    'message' => $notificationMessage,
                    'type' => $notificationType,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            }
            
            $_SESSION['success_message'] = "Status pesanan berhasil diupdate!";
            header("Location: kelola-pesanan.php");
            exit;
        } else {
            error_log("ERROR UPDATE ORDERS: " . $conn->error);
            $_SESSION['error_message'] = "Gagal mengupdate status pesanan: " . $conn->error;
            header("Location: kelola-pesanan.php");
            exit;
        }
    }
    
    // Handle cancel approval
    if (isset($_POST['approve_cancel'])) {
        $orderId = intval($_POST['id_order']);
        $cancelReason = $conn->real_escape_string($_POST['cancel_reason'] ?? '');
        $cancelAdminNote = $conn->real_escape_string($_POST['cancel_admin_note'] ?? '');
        $action = $_POST['cancel_action']; // 'approve' or 'reject'
        
        if ($action === 'approve') {
            // Approve cancellation - PERBAIKAN: update BOTH order_status DAN payment_status menjadi 'cancelled'
            $updateQuery = "UPDATE orders SET 
                            order_status = 'cancelled', 
                            payment_status = 'cancelled',
                            updated_at = NOW()
                            WHERE id_order = $orderId";
            
            if ($conn->query($updateQuery)) {
                // Kembalikan stok
                require_once __DIR__ . '/../inc/order_helpers.php';
                returnStockOnCancel($orderId);
                
                // Dapatkan info pelanggan untuk notifikasi
                $customerQuery = $conn->query("
                    SELECT a.username, a.email, o.order_number 
                    FROM orders o 
                    JOIN account a ON o.id_account = a.id_account 
                    WHERE o.id_order = $orderId
                ");
                
                if ($customerQuery && $customerQuery->num_rows > 0) {
                    $customer = $customerQuery->fetch_assoc();
                    
                    // Simpan notifikasi untuk pelanggan
                    $_SESSION['customer_notifications'][$orderId] = [
                        'message' => "Permintaan pembatalan untuk Order #{$customer['order_number']} telah disetujui",
                        'type' => 'cancel_approved',
                        'timestamp' => date('Y-m-d H:i:s'),
                        'admin_note' => $cancelAdminNote
                    ];
                }
                
                $_SESSION['success_message'] = "Pembatalan pesanan disetujui. Stok telah dikembalikan.";
                header("Location: kelola-pesanan.php");
                exit;
            } else {
                error_log("ERROR APPROVE CANCEL: " . $conn->error);
                $_SESSION['error_message'] = "Gagal menyetujui pembatalan: " . $conn->error;
                header("Location: kelola-pesanan.php");
                exit;
            }
        } elseif ($action === 'reject') {
            // Reject cancellation - PERBAIKAN: pertahankan payment_status asli
            $getStatusQuery = $conn->query("SELECT payment_status FROM orders WHERE id_order = $orderId");
            $currentPaymentStatus = 'completed';
            if ($getStatusQuery && $getStatusQuery->num_rows > 0) {
                $row = $getStatusQuery->fetch_assoc();
                $currentPaymentStatus = $row['payment_status'];
            }
            
            $updateQuery = "UPDATE orders SET 
                            order_status = 'completed', 
                            payment_status = '$currentPaymentStatus',
                            cancel_request = FALSE, 
                            cancel_request_reason = NULL,
                            cancel_request_at = NULL,
                            updated_at = NOW()
                            WHERE id_order = $orderId";
            
            if ($conn->query($updateQuery)) {
                // Dapatkan info pelanggan untuk notifikasi
                $customerQuery = $conn->query("
                    SELECT a.username, a.email, o.order_number 
                    FROM orders o 
                    JOIN account a ON o.id_account = a.id_account 
                    WHERE o.id_order = $orderId
                ");
                
                if ($customerQuery && $customerQuery->num_rows > 0) {
                    $customer = $customerQuery->fetch_assoc();
                    
                    // Simpan notifikasi untuk pelanggan
                    $_SESSION['customer_notifications'][$orderId] = [
                        'message' => "Permintaan pembatalan untuk Order #{$customer['order_number']} telah ditolak",
                        'type' => 'cancel_rejected',
                        'timestamp' => date('Y-m-d H:i:s'),
                        'admin_note' => $cancelAdminNote
                    ];
                }
                
                $_SESSION['success_message'] = "Permintaan pembatalan ditolak.";
                header("Location: kelola-pesanan.php");
                exit;
            } else {
                error_log("ERROR REJECT CANCEL: " . $conn->error);
                $_SESSION['error_message'] = "Gagal menolak pembatalan: " . $conn->error;
                header("Location: kelola-pesanan.php");
                exit;
            }
        }
    }
}

// Ambil pesan dari session
$successMessage = $_SESSION['success_message'] ?? '';
$errorMessage = $_SESSION['error_message'] ?? '';

// Hapus pesan dari session setelah diambil
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Cek notifikasi yang belum dibaca
$unreadNotifications = isset($_SESSION['admin_notifications']) ? count($_SESSION['admin_notifications']) : 0;

// Handle mark as read
if (isset($_GET['mark_read']) && $_GET['mark_read'] == 'all') {
    $_SESSION['admin_notifications'] = [];
    header("Location: kelola-pesanan.php");
    exit;
}

// Get order statistics (HANYA order yang sudah dibayar)
$stats = [
    'total_orders' => 0,
    'pending_orders' => 0,
    'completed_orders' => 0,
    'cancelled_orders' => 0,
    'cancel_requests' => 0
];

// Total orders (HANYA yang sudah dibayar dan belum dibatalkan)
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid' AND order_status NOT IN ('cancelled')");
$stats['total_orders'] = $result->fetch_assoc()['count'];

// Pending orders (sudah dibayar tapi belum diproses)
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid' AND order_status = 'pending'");
$stats['pending_orders'] = $result->fetch_assoc()['count'];

// Completed orders (delivered)
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid' AND order_status = 'delivered'");
$stats['completed_orders'] = $result->fetch_assoc()['count'];

// Cancelled orders
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_status IN ('cancelled')");
$stats['cancelled_orders'] = $result->fetch_assoc()['count'];

// Cancel requests
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE payment_status = 'paid' AND order_status = 'cancel_requested' AND cancel_request = 1");
$stats['cancel_requests'] = $result->fetch_assoc()['count'];

// Filter functionality
$filterStatus = isset($_GET['status']) ? $_GET['status'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

$whereConditions = [];

// PERBAIKAN: Hanya tampilkan order yang sudah dibayar (payment_status = 'paid')
// Kecuali jika admin memilih filter tertentu
if ($filterStatus) {
    $filterStatus = $conn->real_escape_string($filterStatus);
    if ($filterStatus === 'pending') {
        // Tampilkan order yang sudah dibayar tapi masih pending (baru dibayar, belum diproses)
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'pending'";
    } elseif ($filterStatus === 'paid') {
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'processing'";
    } elseif ($filterStatus === 'completed') {
        $whereConditions[] = "o.payment_status = 'paid' AND o.order_status = 'delivered'";
    } elseif ($filterStatus === 'cancelled') {
        $whereConditions[] = "o.order_status = 'cancelled'";
    } elseif ($filterStatus === 'cancel_requested') {
        $whereConditions[] = "o.order_status = 'cancel_requested' AND o.cancel_request = 1";
    } elseif ($filterStatus === 'waiting_payment') {
        // Filter khusus untuk melihat order yang belum dibayar (untuk debugging)
        $whereConditions[] = "o.payment_status IN ('waiting_payment', 'pending')";
    }
} else {
    // Default: HANYA tampilkan order yang sudah dibayar (payment_status = 'paid')
    // Dan belum dibatalkan
    $whereConditions[] = "o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled')";
}

if ($search) {
    $search = $conn->real_escape_string($search);
    $whereConditions[] = "(a.username LIKE '%$search%' OR a.email LIKE '%$search%' OR o.id_order LIKE '%$search%' OR o.order_number LIKE '%$search%')";
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

// Query orders TANPA join produk (akan diambil terpisah per order)
$query = "SELECT o.*, 
                 a.username, 
                 a.email, 
                 a.full_name as customer_name
          FROM orders o
          LEFT JOIN account a ON o.id_account = a.id_account
          $whereClause
          ORDER BY 
            CASE 
                WHEN o.order_status = 'cancel_requested' THEN 0
                WHEN o.order_status = 'pending' THEN 1
                ELSE 2
            END,
            o.created_at DESC";

$orders = $conn->query($query);

// Helper function untuk status text
function get_status_text($status) {
    switch(strtolower($status)) {
        case 'pending':
            return 'Menunggu';
        case 'processing':
            return 'Diproses';
        case 'shipped':
            return 'Dikirim';
        case 'delivered':
            return 'Selesai';
        case 'cancelled':
            return 'Dibatalkan';
        case 'cancel_requested':
            return 'Minta Batal';
        default:
            return ucfirst($status);
    }
}

function get_status_class($status) {
    switch(strtolower($status)) {
        case 'pending':
            return 'pending';
        case 'processing':
            return 'paid';
        case 'shipped':
            return 'paid';
        case 'delivered':
            return 'completed';
        case 'cancelled':
            return 'cancelled';
        case 'cancel_requested':
            return 'cancel-requested';
        default:
            return 'pending';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Kelola Pesanan - Nexus Figura Shop</title>
    <style>
        /* CSS tetap sama seperti sebelumnya, saya hanya tambahkan class untuk cancel-requested */
        .status-cancel-requested {
            background: #fff3e0;
            color: #f57c00;
            border: 2px solid #ffe0b2;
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

        .btn-approve {
            background: linear-gradient(135deg, #4caf50, #2e7d32);
            color: white;
        }

        .btn-approve:hover {
            background: linear-gradient(135deg, #45a049, #1b5e20);
        }

        .btn-reject {
            background: linear-gradient(135deg, #f44336, #d32f2f);
            color: white;
        }

        .btn-reject:hover {
            background: linear-gradient(135deg, #e53935, #c62828);
        }

        /* Styling untuk modal konfirmasi pembatalan */
        .btn-secondary {
            background: linear-gradient(135deg, #6c757d, #495057);
            color: white;
        }
        
        .btn-secondary:hover {
            background: linear-gradient(135deg, #5a6268, #343a40);
        }
        
        /* Auto-suggest untuk alasan pembatalan */
        #cancel_reason_input option[value="Alasan lain"] {
            border-top: 1px solid #ddd;
            margin-top: 5px;
            padding-top: 5px;
            font-style: italic;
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

        /* Existing CSS tetap sama di sini... */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: #ffffff;
            box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            z-index: 100;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            text-align: center;
            color: white;
        }

        .sidebar-header h2 {
            font-size: 24px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .sidebar-header p {
            font-size: 14px;
            opacity: 0.9;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 15px 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            background: #ffffff;
            position: relative;
            overflow: hidden;
        }

        .menu-item::before {
            content: '';
            position: absolute;
            left: -100%;
            top: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, rgba(139, 111, 71, 0.1), rgba(139, 111, 71, 0.05));
            transition: left 0.5s;
        }

        .menu-item:hover::before {
            left: 100%;
        }

        .menu-item:hover, .menu-item.active {
            background: #f9f6f2;
            border-left-color: #8b6f47;
            padding-left: 30px;
            color: #8b6f47;
        }

        .menu-item span:first-child {
            font-size: 20px;
            width: 24px;
            text-align: center;
        }

        .menu-item span:last-child {
            font-weight: 600;
            font-size: 15px;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 30px;
            min-height: 100vh;
        }

        .header {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: #2c3e50;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .welcome-text {
            color: #6c757d;
            font-size: 16px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            font-weight: 600;
            animation: slideIn 0.3s ease;
            position: relative;
        }

        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #4caf50;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #f44336;
        }

        .alert-close {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
        }

        .alert-close:hover {
            opacity: 1;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 2px solid transparent;
            cursor: pointer;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            opacity: 0.1;
            border-radius: 0 20px 0 100%;
        }

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.15);
            border-color: #8b6f47;
        }

        .stat-icon {
            font-size: 48px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 70px;
            height: 70px;
            border-radius: 15px;
            background: linear-gradient(135deg, #f9f6f2 0%, #fff5e6 100%);
            color: #8b6f47;
        }

        .stat-value {
            font-size: 36px;
            font-weight: 800;
            color: #2c3e50;
            margin-bottom: 5px;
            line-height: 1;
        }

        .stat-label {
            color: #6c757d;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        /* Filter Section */
        .filter-section {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .filter-bar {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .search-input, .filter-select {
            padding: 15px 20px;
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: white;
        }

        .search-input {
            flex: 1;
            min-width: 250px;
            padding-left: 45px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%236c757d' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='8'%3E%3C/circle%3E%3Cline x1='21' y1='21' x2='16.65' y2='16.65'%3E%3C/line%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: 15px center;
        }

        .filter-select {
            min-width: 200px;
        }

        .search-input:focus, .filter-select:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1);
        }

        .filter-btn {
            padding: 15px 30px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            border: none;
            border-radius: 15px;
            color: white;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.3);
        }

        /* Orders List */
        .orders-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .orders-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .order-card {
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            background: #ffffff;
        }

        .order-card:hover {
            border-color: #8b6f47;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .order-id {
            font-size: 22px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-date {
            color: #6c757d;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .order-body {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 12px;
        }

        .order-info-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .info-label {
            color: #6c757d;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        .info-value {
            color: #2c3e50;
            font-weight: 600;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .order-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            padding-top: 20px;
            border-top: 2px solid #f0f0f0;
        }

        .order-total {
            font-size: 24px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-actions {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        /* Status Badge Styles */
        .status-badge {
            padding: 8px 20px;
            border-radius: 25px;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .status-pending {
            background: #fff3e0;
            color: #f57c00;
            border: 2px solid #ffe0b2;
        }

        .status-paid {
            background: #e3f2fd;
            color: #1976d2;
            border: 2px solid #bbdefb;
        }

        .status-completed {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #c8e6c9;
        }

        .status-cancelled {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #ffcdd2;
        }

        .status-cancel-requested {
            background: #fff3e0;
            color: #f57c00;
            border: 2px solid #ffe0b2;
        }

        .btn-action {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
        }

        .btn-view {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
        }

        .btn-view:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.3);
        }

        .btn-cancel-action {
            background: linear-gradient(135deg, #ff9800, #f57c00);
            color: white;
        }

        .btn-cancel-action:hover {
            background: linear-gradient(135deg, #f57c00, #e65100);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 152, 0, 0.4);
        }

        .status-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .status-select {
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            background: white;
            transition: all 0.3s ease;
        }

        .status-select:focus {
            outline: none;
            border-color: #8b6f47;
        }

        .btn-update {
            padding: 10px 20px;
            background: linear-gradient(135deg, #4caf50 0%, #2e7d32 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .btn-update:hover {
            background: linear-gradient(135deg, #45a049 0%, #1b5e20 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(76, 175, 80, 0.3);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
            background: #f8f9fa;
            border-radius: 15px;
            border: 2px dashed #e0e0e0;
        }

        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 20px;
            color: #dee2e6;
        }

        .empty-state h3 {
            margin-bottom: 10px;
            color: #495057;
        }

        /* Product Image Styles */
        .order-product-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .order-product-image:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            border-color: #8b6f47;
        }

        .product-info-with-image {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .product-details {
            flex: 1;
        }

        .product-name-with-image {
            font-weight: 600;
            color: #2c3e50;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .product-id-badge {
            font-size: 11px;
            color: #6c757d;
            background: #f8f9fa;
            padding: 2px 8px;
            border-radius: 5px;
            display: inline-block;
        }

        .image-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.9);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .image-modal-content {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            border-radius: 10px;
            box-shadow: 0 10px 50px rgba(0,0,0,0.5);
        }

        .image-modal-close {
            position: absolute;
            top: 20px;
            right: 40px;
            color: white;
            font-size: 40px;
            cursor: pointer;
            z-index: 2001;
        }

        .image-modal-close:hover {
            color: #8b6f47;
        }
        
        /* Rating Stars */
        .rating-stars {
            display: inline-flex;
            gap: 2px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-280px);
                transition: transform 0.3s ease;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 15px;
            }

            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
                padding: 20px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filter-bar {
                flex-direction: column;
            }

            .search-input, .filter-select {
                width: 100%;
            }

            .order-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .order-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .order-actions {
                justify-content: center;
            }

            .modal-content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-store"></i> Admin Panel</h2>
            <p><?php echo htmlspecialchars($username); ?></p>
            <div style="margin-top: 10px; font-size: 12px; background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 15px; display: inline-block;">
                <i class="fas fa-shield-alt"></i> <?php echo $_SESSION['role'] === 'admin' ? 'Administrator' : 'Penjual'; ?>
            </div>
        </div>
        <div class="sidebar-menu">
            <a href="/NexusFigure/admin/dashboard.php" class="menu-item">
                <span><i class="fa-solid fa-chart-column"></i></span>
                <span>Dashboard</span>
            </a>
            <a href="/NexusFigure/admin/kelola-product.php" class="menu-item">
                <span><i class="fa-solid fa-list-check"></i></span>
                <span>Kelola Produk</span>
            </a>
            <a href="/NexusFigure/admin/kelola-pesanan.php" class="menu-item active">
                <span><i class="fas fa-shopping-cart"></i></span>
                <span>Kelola Pesanan</span>
                <?php if ($stats['cancel_requests'] > 0): ?>
                <span style="position: absolute; right: 20px; background: #ff9800; color: white; border-radius: 50%; width: 20px; height: 20px; display: flex; align-items: center; justify-content: center; font-size: 11px;">
                    <?php echo $stats['cancel_requests']; ?>
                </span>
                <?php endif; ?>
            </a>
            <a href="/NexusFigure/admin/data-pelanggan.php" class="menu-item">
                <span><i class="fas fa-users"></i></span>
                <span>Data Pelanggan</span>
            </a>
            <a href="/NexusFigure/admin/laporan.php" class="menu-item">
                <span><i class="fas fa-chart-line"></i></span>
                <span>Laporan</span>
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="menu-item">
                <span><i class="fas fa-store"></i></span>
                <span>Marketplace</span>
            </a>
            <a href="/NexusFigure/pages/profile.php" class="menu-item">
                <span><i class="fas fa-user"></i></span>
                <span>Profil Saya</span>
            </a>
            <a href="/NexusFigure/Account/logout.php" class="menu-item" style="color: #e74c3c;">
                <span><i class="fas fa-sign-out-alt"></i></span>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div>
                <h1><i class="fas fa-shopping-cart"></i> Kelola Pesanan</h1>
                <p class="welcome-text">
                    <i class="fas fa-hand-wave"></i> Pantau dan kelola semua pesanan pelanggan
                    <?php if ($stats['cancel_requests'] > 0): ?>
                    <span style="color: #f57c00; font-weight: bold;">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $stats['cancel_requests']; ?> permintaan pembatalan menunggu
                    </span>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if (isset($successMessage)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $successMessage; ?>
                <button class="alert-close" onclick="this.parentElement.style.display='none'">&times;</button>
            </div>
        <?php endif; ?>

        <?php if (isset($errorMessage)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo $errorMessage; ?>
                <button class="alert-close" onclick="this.parentElement.style.display='none'">&times;</button>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card" onclick="window.location.href='?status='">
                <div class="stat-icon"><i class="fas fa-box-open"></i></div>
                <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
                <div class="stat-label">Total Pesanan</div>
            </div>
            <div class="stat-card" onclick="window.location.href='?status=pending'">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?php echo $stats['pending_orders']; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card" onclick="window.location.href='?status=completed'">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value"><?php echo $stats['completed_orders']; ?></div>
                <div class="stat-label">Selesai</div>
            </div>
            <div class="stat-card" onclick="window.location.href='?status=cancel_requested'">
                <div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-value"><?php echo $stats['cancel_requests']; ?></div>
                <div class="stat-label">Minta Batal</div>
            </div>
        </div>

        <!-- Cancel Confirmation Modal -->
        <div id="cancelConfirmModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h2><i class="fas fa-exclamation-triangle"></i> Konfirmasi Pembatalan Pesanan</h2>
                </div>
                <form method="POST" id="cancelConfirmForm">
                    <input type="hidden" name="id_order" id="confirm_order_id">
                    <input type="hidden" name="status" value="cancelled">

                    <div style="margin-bottom: 20px;">
                        <p style="color: #c62828; background: #ffebee; padding: 15px; border-radius: 10px; border-left: 5px solid #c62828;">
                            <i class="fas fa-exclamation-circle"></i> 
                            <strong>PERINGATAN:</strong> Anda akan membatalkan pesanan ini. Tindakan ini akan:
                            <ul style="margin: 10px 0 10px 20px;">
                                <li>Mengembalikan stok produk ke sistem</li>
                                <li>Mengembalikan saldo ke e-wallet customer</li>
                                <li>Mengubah status menjadi "Dibatalkan"</li>
                                <li>Mengirim notifikasi ke customer</li>
                            </ul>
                        </p>
                    </div>

                    <div class="form-group">
                        <label for="cancel_reason_input">
                            <i class="fas fa-sticky-note"></i> Alasan Pembatalan (Wajib diisi)
                        </label>
                        <select id="cancel_reason_input" name="cancel_reason" class="form-control" required>
                            <option value="">-- Pilih Alasan --</option>
                            <option value="Stok tidak tersedia">Stok tidak tersedia</option>
                            <option value="Kesalahan sistem">Kesalahan sistem</option>
                            <option value="Permintaan customer">Permintaan customer</option>
                            <option value="Pembayaran tidak valid">Pembayaran tidak valid</option>
                            <option value="Alasan lain">Alasan lain</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cancel_admin_note_input">
                            <i class="fas fa-edit"></i> Catatan untuk Customer
                            <small style="color: #666;">(Akan dikirim ke customer bersama notifikasi)</small>
                        </label>
                        <textarea 
                            id="cancel_admin_note_input" 
                            name="cancel_admin_note" 
                            class="form-control" 
                            placeholder="Berikan penjelasan mengapa pesanan dibatalkan..." 
                            rows="4"
                            required></textarea>
                        <small style="color: #666; font-size: 12px;">
                            <i class="fas fa-info-circle"></i> Pesan ini akan tampil: "Saldo Anda telah dikembalikan ke e-wallet"
                        </small>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-action btn-secondary" onclick="closeModal('cancelConfirmModal')" style="background: #6c757d;">
                            <i class="fas fa-times"></i> Batal
                        </button>
                        <button type="submit" name="update_status" class="btn-action btn-reject">
                            <i class="fas fa-ban"></i> Ya, Batalkan Pesanan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" class="filter-bar">
                <input type="text" name="search" class="search-input" placeholder="Cari ID pesanan, nama atau email pelanggan..." value="<?php echo htmlspecialchars($search); ?>">
                <select name="status" class="filter-select">
                    <option value="">Semua Status (Aktif)</option>
                    <option value="pending" <?php echo $filterStatus === 'pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="paid" <?php echo $filterStatus === 'paid' ? 'selected' : ''; ?>>Diproses</option>
                    <option value="completed" <?php echo $filterStatus === 'completed' ? 'selected' : ''; ?>>Selesai</option>
                    <option value="cancelled" <?php echo $filterStatus === 'cancelled' ? 'selected' : ''; ?>>Dibatalkan</option>
                    <option value="cancel_requested" <?php echo $filterStatus === 'cancel_requested' ? 'selected' : ''; ?>>Minta Batal</option>
                </select>
                <button type="submit" class="filter-btn">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="kelola-pesanan.php" class="filter-btn" style="background: #6c757d; text-decoration: none;">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </form>
        </div>

        <!-- Orders List -->
        <div class="orders-section">
            <h2><i class="fas fa-list"></i> Daftar Pesanan</h2>
            
            <?php if ($orders && $orders->num_rows > 0): ?>
    <?php while ($order = $orders->fetch_assoc()): 
        $orderId = $order['id_order'];
        
        // ========================================
        // BAGIAN BARU: Ambil produk dari order
        // ========================================
        $products = [];
        $totalQuantity = 0;
        
        // Cek apakah ada tabel order_items
        $checkTableQuery = $conn->query("SHOW TABLES LIKE 'order_items'");
        
        if ($checkTableQuery && $checkTableQuery->num_rows > 0) {
            // Jika ada tabel order_items, ambil dari sana
            $productQuery = $conn->query("
                SELECT p.nama_produk, p.gambar, p.id_produk, oi.quantity
                FROM order_items oi
                JOIN produk p ON oi.id_produk = p.id_produk
                WHERE oi.id_order = $orderId
                LIMIT 10
            ");
            
            if ($productQuery) {
                while ($prod = $productQuery->fetch_assoc()) {
                    $products[] = $prod;
                    $totalQuantity += $prod['quantity'];
                }
            }
        }
        
        // Jika tidak ada order_items atau kosong, ambil dari field id_produk di orders
        if (empty($products) && !empty($order['id_produk'])) {
            $productQuery = $conn->query("
                SELECT nama_produk, gambar, id_produk
                FROM produk 
                WHERE id_produk = {$order['id_produk']}
                LIMIT 1
            ");
            
            if ($productQuery && $row = $productQuery->fetch_assoc()) {
                $row['quantity'] = $order['quantity'] ?? 1;
                $products[] = $row;
                $totalQuantity = $row['quantity'];
            }
        }
        
        // Jika masih kosong, coba parse dari order_number atau data session
        if (empty($products) && !empty($order['order_number'])) {
            // Fallback: tampilkan info bahwa ada produk tapi tidak bisa diambil
            $products[] = [
                'nama_produk' => 'Multiple Products',
                'gambar' => '',
                'id_produk' => 0,
                'quantity' => $order['quantity'] ?? 1
            ];
            $totalQuantity = $order['quantity'] ?? 1;
        }
        
        $productCount = count($products);
        // ========================================
        
        // Format data
        $order['created_at_formatted'] = date('d F Y H:i', strtotime($order['created_at'] ?? ''));
        $order['total_harga_formatted'] = 'Rp ' . number_format($order['total_price'] ?? 0, 0, ',', '.');
        $display_id = '#' . str_pad($order['id_order'], 4, '0', STR_PAD_LEFT);
        $status_text = get_status_text($order['order_status']);
        $status_class = get_status_class($order['order_status']);
        $isCancelRequest = ($order['order_status'] == 'cancel_requested' && $order['cancel_request'] == 1);
    ?>
    <div class="order-card <?php echo $isCancelRequest ? 'cancel-requested' : ''; ?>">
        <div class="order-header">
            <div>
                <div class="order-id">
                    <i class="fas fa-receipt"></i> Order <?php echo $display_id; ?>
                    <?php if (!empty($order['order_number'])): ?>
                        <span style="font-size: 14px; color: #6c757d;">(<?php echo $order['order_number']; ?>)</span>
                    <?php endif; ?>
                </div>
                <div class="order-date">
                    <i class="far fa-calendar"></i> <?php echo $order['created_at_formatted']; ?>
                </div>
            </div>
            <span class="status-badge status-<?php echo $status_class; ?>">
                <i class="fas fa-<?php echo $order['order_status'] === 'pending' ? 'clock' : ($order['order_status'] === 'delivered' ? 'check-circle' : ($order['order_status'] === 'cancelled' ? 'ban' : ($order['order_status'] === 'cancel_requested' ? 'exclamation-triangle' : 'credit-card'))); ?>"></i>
                <?php echo $status_text; ?>
            </span>
        </div>

        <?php if ($isCancelRequest && $order['cancel_request_reason']): ?>
        <div class="cancel-request-info">
            <h4><i class="fas fa-info-circle"></i> Permintaan Pembatalan</h4>
            <div class="cancel-request-details">
                <div><strong>Alasan Pelanggan:</strong> <?php echo htmlspecialchars($order['cancel_request_reason']); ?></div>
                <div><strong>Diminta Pada:</strong> <?php echo date('d F Y H:i', strtotime($order['cancel_request_at'])); ?></div>
                <div><strong>Pelanggan:</strong> <?php echo htmlspecialchars($order['customer_name'] ?? $order['username']); ?> (<?php echo htmlspecialchars($order['email']); ?>)</div>
            </div>
        </div>
        <?php endif; ?>

        <div class="order-body">
            <div class="order-info-item">
                <span class="info-label">Pelanggan</span>
                <span class="info-value">
                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($order['customer_name'] ?? $order['username'] ?? 'Guest'); ?>
                </span>
            </div>
            <div class="order-info-item">
                <span class="info-label">Email</span>
                <span class="info-value">
                    <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($order['email'] ?? '-'); ?>
                </span>
            </div>
            
            <!-- BAGIAN PRODUK YANG DIPERBAIKI -->
            <div class="order-info-item" style="grid-column: span 2;">
                <span class="info-label">Produk</span>
                <div class="product-info-with-image">
                    <?php if ($productCount > 0): 
                        $firstProduct = $products[0];
                        $productImage = get_fixed_image_path($firstProduct['gambar'] ?? '', $firstProduct['id_produk'] ?? null);
                    ?>
                        <img src="<?php echo htmlspecialchars($productImage); ?>" 
                             alt="<?php echo htmlspecialchars($firstProduct['nama_produk'] ?? 'Product'); ?>"
                             class="order-product-image"
                             onclick="showImageModal('<?php echo htmlspecialchars($productImage); ?>')"
                             onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22%3E%3Crect fill=%22%23f0f0f0%22 width=%22100%22 height=%22100%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 text-anchor=%22middle%22 dy=%22.3em%22 fill=%22%23999%22 font-size=%2212%22%3ENo Image%3C/text%3E%3C/svg%3E'">
                        <div class="product-details">
                            <div class="product-name-with-image">
                                <i class="fas fa-box"></i> 
                                <?php 
                                echo htmlspecialchars($firstProduct['nama_produk'] ?? 'Produk');
                                if ($productCount > 1) {
                                    echo " <span style='color: #6c757d; font-size: 12px; font-weight: normal;'>+" . ($productCount - 1) . " produk lagi</span>";
                                }
                                ?>
                            </div>
                            <span class="product-id-badge">
                                <i class="fas fa-layer-group"></i> <?php echo $productCount; ?> jenis produk
                            </span>
                        </div>
                    <?php else: ?>
                        <div style="color: #e74c3c; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-exclamation-triangle"></i> 
                            <span>Produk tidak ditemukan</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="order-info-item">
                <span class="info-label">Total Kuantitas</span>
                <span class="info-value">
                    <i class="fas fa-hashtag"></i> <?php echo $totalQuantity > 0 ? $totalQuantity : ($order['quantity'] ?? 1); ?> pcs
                </span>
            </div>
            <div class="order-info-item">
                <span class="info-label">Status Pembayaran</span>
                <span class="info-value">
                    <i class="fas fa-credit-card"></i> <?php echo ucfirst($order['payment_status'] ?? 'pending'); ?>
                </span>
            </div>
            <div class="order-info-item">
                <span class="info-label">Total Harga</span>
                <span class="info-value">
                    <i class="fas fa-tag"></i> <?php echo $order['total_harga_formatted']; ?>
                </span>
            </div>
            
            <?php 
            // Cek apakah ada rating untuk pesanan ini
            if ($order['order_status'] === 'delivered' || $order['order_status'] === 'completed') {
                $ratingQuery = $conn->query("
                    SELECT r.rating, r.review, r.created_at, p.nama_produk
                    FROM ratings r
                    LEFT JOIN produk p ON r.id_produk = p.id_produk
                    WHERE r.id_order = {$order['id_order']}
                    LIMIT 1
                ");
                
                if ($ratingQuery && $ratingQuery->num_rows > 0) {
                    $ratingData = $ratingQuery->fetch_assoc();
            ?>
            <div class="order-info-item" style="grid-column: span 2;">
                <span class="info-label">Rating & Ulasan</span>
                <div style="background: #fff9e6; padding: 12px; border-radius: 8px; border-left: 4px solid #ffc107;">
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
                        <div class="rating-stars">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star" style="color: <?php echo $i <= $ratingData['rating'] ? '#ffc107' : '#e0e0e0'; ?>; font-size: 16px;"></i>
                            <?php endfor; ?>
                        </div>
                        <span style="font-weight: 600; color: #f57c00;"><?php echo $ratingData['rating']; ?>/5</span>
                        <span style="color: #6c757d; font-size: 12px;">
                            <i class="far fa-calendar"></i> <?php echo date('d M Y', strtotime($ratingData['created_at'])); ?>
                        </span>
                    </div>
                    <?php if (!empty($ratingData['review'])): ?>
                    <div style="color: #495057; font-style: italic; font-size: 13px; line-height: 1.5;">
                        "<?php echo htmlspecialchars($ratingData['review']); ?>"
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($ratingData['nama_produk'])): ?>
                    <div style="color: #6c757d; font-size: 12px; margin-top: 5px;">
                        <i class="fas fa-box"></i> <?php echo htmlspecialchars($ratingData['nama_produk']); ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php 
                } else {
                    // Belum ada rating
            ?>
            <div class="order-info-item" style="grid-column: span 2;">
                <span class="info-label">Rating & Ulasan</span>
                <div style="background: #f8f9fa; padding: 12px; border-radius: 8px; color: #6c757d; font-size: 13px;">
                    <i class="fas fa-star" style="color: #e0e0e0;"></i> Belum ada rating dari customer
                </div>
            </div>
            <?php 
                }
            }
            ?>
        </div>

        <div class="order-footer">
            <div class="order-total">
                <i class="fas fa-tag"></i> <?php echo $order['total_harga_formatted']; ?>
            </div>
            <div class="order-actions">
                <a href="/NexusFigure/admin/detail-pesanan.php?id=<?php echo $order['id_order']; ?>" class="btn-action btn-view">
                    <i class="fas fa-eye"></i> Detail
                </a>
                
                <?php if ($isCancelRequest): ?>
                    <button class="btn-action btn-cancel-action" onclick="showCancelApprovalModal(
                        <?php echo $order['id_order']; ?>, 
                        '<?php echo htmlspecialchars($display_id); ?>', 
                        '<?php echo htmlspecialchars($order['cancel_request_reason']); ?>',
                        '<?php echo htmlspecialchars($order['customer_name'] ?? $order['username']); ?>'
                    )">
                        <i class="fas fa-gavel"></i> Tinjau Pembatalan
                    </button>
                <?php else: ?>
                    <form method="POST" class="status-form">
                        <input type="hidden" name="order_id" value="<?php echo $order['id_order']; ?>">
                        <select name="status" class="status-select">
                            <option value="paid" <?php echo $order['order_status'] === 'paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="processing" <?php echo $order['order_status'] === 'processing' ? 'selected' : ''; ?>>Diproses</option>
                            <option value="shipped" <?php echo $order['order_status'] === 'shipped' ? 'selected' : ''; ?>>Dikirim</option>
                            <option value="delivered" <?php echo $order['order_status'] === 'delivered' ? 'selected' : ''; ?>>Selesai</option>
                            <?php if (!$isCancelRequest): ?>
                            <option value="cancelled" <?php echo $order['order_status'] === 'cancelled' ? 'selected' : ''; ?>>Dibatalkan</option>
                            <?php endif; ?>
                        </select>
                        <button type="submit" name="update_status" class="btn-update">
                            <i class="fas fa-sync-alt"></i> Update
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endwhile; ?>
<?php else: ?>
    <div class="empty-state">
        <div class="empty-state-icon"><i class="fas fa-shopping-cart"></i></div>
        <h3>Tidak ada pesanan ditemukan</h3>
        <p>Coba ubah filter pencarian Anda.</p>
    </div>
<?php endif; ?>
        </div>
    </div>

    <!-- Cancel Approval Modal -->
    <div id="cancelApprovalModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-gavel"></i> Tinjau Permintaan Pembatalan</h2>
            </div>
            <div id="cancelApprovalContent">
                <!-- Content akan diisi oleh JavaScript -->
            </div>
        </div>
    </div>
    <div id="imageModal" class="image-modal" onclick="closeImageModal()">
        <span class="image-modal-close" onclick="closeImageModal()">&times;</span>
        <img id="imageModalContent" class="image-modal-content">
    </div>

    <script>
        // Show cancel confirmation modal
        function showCancelConfirmModal(orderId) {
            // Reset form
            document.getElementById('cancelConfirmForm').reset();
            document.getElementById('confirm_order_id').value = orderId;
            
            // Show modal
            document.getElementById('cancelConfirmModal').style.display = 'flex';
        }
        
        // Update form status untuk handle pembatalan
        document.addEventListener('DOMContentLoaded', function() {
            // Intercept form submission untuk status cancelled
            document.querySelectorAll('.status-form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    const statusSelect = this.querySelector('select[name="status"]');
                    if (statusSelect && statusSelect.value === 'cancelled') {
                        e.preventDefault(); // Prevent default form submission
                        
                        const orderId = this.querySelector('input[name="id_order"]').value;
                        showCancelConfirmModal(orderId);
                    }
                });
            });
        });
        
        // Close modal when clicking outside
        window.addEventListener('click', function(e) {
            const cancelModal = document.getElementById('cancelConfirmModal');
            if (e.target === cancelModal) {
                cancelModal.style.display = 'none';
            }
            
            const approvalModal = document.getElementById('cancelApprovalModal');
            if (e.target === approvalModal) {
                approvalModal.style.display = 'none';
            }
        });
        
        // Close with ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal('cancelConfirmModal');
                closeModal('cancelApprovalModal');
            }
        });
        
        // Update function closeModal
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Auto hide alert after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => {
                    if (alert.parentNode) {
                        alert.parentNode.removeChild(alert);
                    }
                }, 500);
            });
        }, 5000);

        // Mobile menu toggle
        function toggleSidebar() {
            document.querySelector('.sidebar').classList.toggle('active');
        }

        // Add animation to stat cards on load
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
            });
        });

        // Print functionality
        function printReport() {
            window.print();
        }

        // Show cancel approval modal
        function showCancelApprovalModal(orderId, orderNumber, cancelReason, customerName) {
            const content = `
                <div style="margin-bottom: 20px;">
                    <p>Tinjau permintaan pembatalan untuk <strong>${orderNumber}</strong></p>
                    <p><strong>Pelanggan:</strong> ${customerName}</p>
                    
                    <div style="background: #fff9e6; padding: 15px; border-radius: 10px; margin: 15px 0;">
                        <h4 style="margin-bottom: 10px; color: #f57c00;">
                            <i class="fas fa-comment"></i> Alasan Pelanggan:
                        </h4>
                        <p>${cancelReason || 'Tidak ada alasan yang diberikan'}</p>
                    </div>
                    
                    <form method="POST" id="cancelApprovalForm">
                        <input type="hidden" name="id_order" value="${orderId}">
                        <input type="hidden" name="approve_cancel" value="1">
                        
                        <div class="form-group">
                            <label for="cancel_reason">
                                <i class="fas fa-sticky-note"></i> Catatan Admin (Wajib)
                            </label>
                            <textarea 
                                id="cancel_reason" 
                                name="cancel_reason" 
                                class="form-control" 
                                placeholder="Berikan penjelasan mengapa menyetujui/menolak..." 
                                rows="3"
                                required></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="cancel_admin_note">
                                <i class="fas fa-edit"></i> Catatan Tambahan (Opsional)
                            </label>
                            <textarea 
                                id="cancel_admin_note" 
                                name="cancel_admin_note" 
                                class="form-control" 
                                placeholder="Catatan tambahan untuk pelanggan..." 
                                rows="2"></textarea>
                        </div>
                        
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" onclick="closeModal('cancelApprovalModal')">
                                <i class="fas fa-times"></i> Tutup
                            </button>
                            <button type="button" class="btn btn-reject" onclick="submitCancelAction('reject')">
                                <i class="fas fa-times-circle"></i> Tolak
                            </button>
                            <button type="button" class="btn btn-approve" onclick="submitCancelAction('approve')">
                                <i class="fas fa-check-circle"></i> Setujui
                            </button>
                        </div>
                    </form>
                </div>
            `;
            
            document.getElementById('cancelApprovalContent').innerHTML = content;
            document.getElementById('cancelApprovalModal').style.display = 'flex';
        }

        function submitCancelAction(action) {
            const form = document.getElementById('cancelApprovalForm');
            const cancelReason = document.getElementById('cancel_reason').value.trim();
            
            if (!cancelReason) {
                alert('Catatan admin wajib diisi!');
                return;
            }
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'cancel_action';
            actionInput.value = action;
            form.appendChild(actionInput);
            
            form.submit();
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Image modal functions
        function showImageModal(imageSrc) {
            event.stopPropagation();
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('imageModalContent');
            modal.style.display = 'flex';
            modalImg.src = imageSrc;
        }
        
        function closeImageModal() {
            document.getElementById('imageModal').style.display = 'none';
        }
        
        // Close with ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeImageModal();
            }
        });

        // Close modal when clicking outside
        window.addEventListener('click', function(e) {
            const modal = document.getElementById('cancelApprovalModal');
            if (e.target === modal) {
                modal.style.display = 'none';
            }
        });

        // Auto-refresh page every 60 seconds jika ada cancel requests
        setInterval(() => {
            if (!document.hidden) {
                const hasCancelRequests = <?php echo $stats['cancel_requests']; ?>;
                if (hasCancelRequests > 0) {
                    console.log('Ada permintaan pembatalan - refresh dalam 60 detik...');
                    // Di production, bisa gunakan AJAX untuk cek tanpa reload full page
                }
            }
        }, 60000);
    </script>
</body>
</html>

<?php $conn->close(); ?>