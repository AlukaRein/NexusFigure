<?php
// File: /NexusFigure/api/handle_cancelled_payment.php

session_start();
require_once '../db.php';

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle OPTIONS request for CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Cek apakah user sudah login
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user_id'];

// Ambil data dari POST atau GET
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    $orderId = isset($input['order_id']) ? intval($input['order_id']) : 0;
    $action = isset($input['action']) ? $input['action'] : 'cancel';
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $orderId = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
    $action = isset($_GET['action']) ? $_GET['action'] : 'cancel';
    $retry = isset($_GET['retry']) ? true : false;
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

if ($orderId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Order ID tidak valid']);
    exit;
}

error_log("🔄 [handle_cancelled_payment] User $userId membatalkan Order ID: $orderId, Action: $action");

$conn = get_db_connection();

try {
    // Mulai transaksi
    $conn->begin_transaction();
    
    // ========== PERBAIKAN UTAMA ==========
    // Query asli: ON o.id_order = oi.order_id (SALAH)
    // Harusnya: ON o.id_order = oi.id_order (BENAR)
    
    // 1. Cek apakah order milik user ini dan statusnya masih bisa dibatalkan
    $checkStmt = $conn->prepare("
        SELECT o.* 
        FROM orders o
        WHERE o.id_order = ? AND o.id_account = ? 
        AND o.payment_status IN ('waiting_payment', 'pending')
    ");
    $checkStmt->bind_param("ii", $orderId, $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows === 0) {
        $checkStmt->close();
        
        // Cek jika sudah cancelled
        $checkCancelled = $conn->prepare("
            SELECT payment_status FROM orders 
            WHERE id_order = ? AND id_account = ?
        ");
        $checkCancelled->bind_param("ii", $orderId, $userId);
        $checkCancelled->execute();
        $cancelledResult = $checkCancelled->get_result();
        if ($row = $cancelledResult->fetch_assoc()) {
            if ($row['payment_status'] === 'cancelled') {
                echo json_encode([
                    'success' => true,
                    'message' => '✅ Order ini sudah dibatalkan sebelumnya',
                    'order_id' => $orderId,
                    'already_cancelled' => true
                ]);
            } else {
                echo json_encode([
                    'success' => false, 
                    'message' => '❌ Order tidak dapat dibatalkan karena status sudah berubah'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false, 
                'message' => '❌ Order tidak ditemukan atau tidak memiliki akses'
            ]);
        }
        $checkCancelled->close();
        exit;
    }
    
    $orderData = $checkResult->fetch_assoc();
    $checkStmt->close();
    
    error_log("📋 Order ditemukan: ID " . $orderData['id_order'] . ", Status: " . $orderData['payment_status']);
    
    // 2. Ambil semua item dari order_items - PERBAIKAN: gunakan id_order bukan order_id
    $itemsStmt = $conn->prepare("
        SELECT id_produk, quantity 
        FROM order_items 
        WHERE id_order = ?
    ");
    $itemsStmt->bind_param("i", $orderId);
    $itemsStmt->execute();
    $itemsResult = $itemsStmt->get_result();
    
    $returnedItems = 0;
    $returnedProducts = [];
    
    // 3. Kembalikan stok untuk setiap produk
    while ($item = $itemsResult->fetch_assoc()) {
        $productId = $item['id_produk'];
        $quantity = $item['quantity'];
        
        error_log("📦 Mengembalikan stok: Produk ID $productId, Quantity: $quantity");
        
        // Update stok
        $stockStmt = $conn->prepare("
            UPDATE produk 
            SET stok = stok + ? 
            WHERE id_produk = ?
        ");
        $stockStmt->bind_param("ii", $quantity, $productId);
        
        if ($stockStmt->execute()) {
            $affectedRows = $stockStmt->affected_rows;
            
            // Get product name for logging
            $nameStmt = $conn->prepare("SELECT nama_produk FROM produk WHERE id_produk = ?");
            $nameStmt->bind_param("i", $productId);
            $nameStmt->execute();
            $nameResult = $nameStmt->get_result();
            $productName = 'Unknown';
            if ($nameRow = $nameResult->fetch_assoc()) {
                $productName = $nameRow['nama_produk'];
            }
            $nameStmt->close();
            
            error_log("✅ Stok '$productName' (ID: $productId) berhasil dikembalikan: +$quantity unit");
            $returnedItems++;
            $returnedProducts[] = [
                'id' => $productId,
                'name' => $productName,
                'quantity' => $quantity
            ];
        } else {
            error_log("❌ Gagal mengembalikan stok produk ID $productId: " . $stockStmt->error);
        }
        $stockStmt->close();
    }
    
    // Jika tidak ada item di order_items, coba dari single product order
    if ($returnedItems === 0 && !empty($orderData['id_produk'])) {
        $productId = $orderData['id_produk'];
        $quantity = $orderData['quantity'] ?? 1;
        
        error_log("📦 Single product order, mengembalikan: Produk ID $productId, Quantity: $quantity");
        
        $stockStmt = $conn->prepare("
            UPDATE produk 
            SET stok = stok + ? 
            WHERE id_produk = ?
        ");
        $stockStmt->bind_param("ii", $quantity, $productId);
        
        if ($stockStmt->execute()) {
            // Get product name
            $nameStmt = $conn->prepare("SELECT nama_produk FROM produk WHERE id_produk = ?");
            $nameStmt->bind_param("i", $productId);
            $nameStmt->execute();
            $nameResult = $nameStmt->get_result();
            $productName = 'Unknown';
            if ($nameRow = $nameResult->fetch_assoc()) {
                $productName = $nameRow['nama_produk'];
            }
            $nameStmt->close();
            
            error_log("✅ Single product '$productName' (ID: $productId) stok dikembalikan: +$quantity unit");
            $returnedItems++;
            $returnedProducts[] = [
                'id' => $productId,
                'name' => $productName,
                'quantity' => $quantity
            ];
        }
        $stockStmt->close();
    }
    
    $itemsStmt->close();
    
    // 4. Update status order menjadi cancelled dengan pesan yang lebih deskriptif
    $status = ($action === 'expire') ? 'expired' : 'cancelled';
    $statusMessage = ($action === 'expire') ? 'kadaluarsa' : 'dibatalkan';
    
    $updateStmt = $conn->prepare("
        UPDATE orders 
        SET payment_status = ?, 
            order_status = ?,
            cancelled_at = NOW(),
            updated_at = NOW()
        WHERE id_order = ?
    ");
    $updateStmt->bind_param("ssi", $status, $status, $orderId);
    
    if ($updateStmt->execute()) {
        $affectedOrders = $updateStmt->affected_rows;
        error_log("✅ Status order berhasil diupdate menjadi $status. Affected rows: $affectedOrders");
    } else {
        error_log("❌ Gagal update status order: " . $updateStmt->error);
        throw new Exception('Gagal mengupdate status order');
    }
    $updateStmt->close();
    
    // 5. Commit transaksi
    $conn->commit();
    
    error_log("🏁 Pembatalan selesai. Total produk dikembalikan: $returnedItems");
    
    // ========== PESAN NOTIFIKASI YANG LEBIH BAIK ==========
    $notificationMessages = [
        'cancelled' => [
            'title' => '✅ Pesanan Berhasil Dibatalkan',
            'message' => 'Pesanan Anda telah berhasil dibatalkan. ' . 
                        ($returnedItems > 0 ? 
                         "Stok $returnedItems produk telah dikembalikan ke marketplace." : 
                         'Semua proses pembatalan telah selesai.') .
                        ' Anda dapat melanjutkan pembelian produk lain atau membuat pesanan baru.',
            'type' => 'success',
            'action' => 'check_history'
        ],
        'expired' => [
            'title' => '⏰ Pesanan Telah Kadaluarsa',
            'message' => 'Waktu pembayaran pesanan Anda telah habis. ' .
                        ($returnedItems > 0 ? 
                         "Stok $returnedItems produk telah dikembalikan." : 
                         '') .
                        ' Anda dapat membuat pesanan baru jika masih menginginkan produk ini.',
            'type' => 'warning',
            'action' => 'reorder'
        ]
    ];
    
    $responseData = [
        'success' => true,
        'message' => 'Order telah berhasil dibatalkan',
        'notification' => $notificationMessages[$action] ?? $notificationMessages['cancelled'],
        'order_id' => $orderId,
        'returned_items' => $returnedItems,
        'returned_products' => $returnedProducts,
        'action' => $action,
        'status' => $status,
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    // Simpan notifikasi ke session untuk ditampilkan di halaman riwayat
    $_SESSION['last_cancellation_notification'] = $responseData;
    
    echo json_encode($responseData);
    
} catch (Exception $e) {
    // Rollback jika ada error
    if ($conn) {
        $conn->rollback();
    }
    
    error_log("🔥 ERROR dalam handle_cancelled_payment: " . $e->getMessage());
    error_log("🔥 Stack trace: " . $e->getTraceAsString());
    
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage(),
        'error_details' => $e->getMessage(),
        'notification' => [
            'title' => '❌ Gagal Membatalkan Pesanan',
            'message' => 'Maaf, terjadi kesalahan sistem saat membatalkan pesanan. Silakan coba lagi atau hubungi administrator.',
            'type' => 'error',
            'action' => 'retry'
        ]
    ]);
} finally {
    if ($conn) {
        $conn->close();
    }
}
?>