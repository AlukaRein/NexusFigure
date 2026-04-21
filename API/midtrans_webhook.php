<?php
// File: /NexusFigure/api/midtrans_webhook.php
// FIXED VERSION

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../config/midtrans_config.php';

// Get POST data from Midtrans
$json = file_get_contents('php://input');
$notification = json_decode($json, true);

// Log for debugging
error_log('Midtrans Webhook: ' . $json);

if (!$notification) {
    http_response_code(400);
    exit('Invalid JSON');
}

$orderNumber = $notification['order_id'] ?? null;
$statusCode = $notification['status_code'] ?? null;
$grossAmount = $notification['gross_amount'] ?? null;
$signatureKey = $notification['signature_key'] ?? null;
$transactionStatus = $notification['transaction_status'] ?? null;
$fraudStatus = $notification['fraud_status'] ?? null;
$paymentType = $notification['payment_type'] ?? 'unknown';

if (!$orderNumber || !$statusCode || !$grossAmount || !$signatureKey) {
    http_response_code(400);
    exit('Missing required parameters');
}

$mysqli = get_db_connection();

if (!$mysqli) {
    http_response_code(500);
    exit('Database connection failed');
}

// ✅ FIXED: Sesuaikan dengan struktur tabel orders
$stmt = $mysqli->prepare("SELECT id_order, payment_status, order_status FROM orders WHERE order_number = ?");
$stmt->bind_param("s", $orderNumber);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
    http_response_code(404);
    error_log('Order not found: ' . $orderNumber);
    exit('Order not found');
}

$orderId = $order['id_order']; // ✅ FIXED: id_order bukan id
$currentPaymentStatus = $order['payment_status'];
$currentOrderStatus = $order['order_status'];

// Determine new status based on Midtrans response
// ✅ FIXED: Setelah pembayaran berhasil, order_status tetap 'pending'
// Admin yang akan mengubah ke 'processing', 'shipped', 'delivered', 'completed'
$newPaymentStatus = null;
$newOrderStatus = null;

if ($transactionStatus == 'capture') {
    if ($fraudStatus == 'accept') {
        $newPaymentStatus = 'paid';
        $newOrderStatus = 'pending'; // ✅ FIXED: Tetap pending, menunggu admin proses
    } else if ($fraudStatus == 'challenge') {
        $newPaymentStatus = 'challenge';
        $newOrderStatus = 'pending';
    } else {
        $newPaymentStatus = 'fraud';
        $newOrderStatus = 'cancelled';
    }
} else if ($transactionStatus == 'settlement') {
    $newPaymentStatus = 'paid';
    $newOrderStatus = 'pending'; // ✅ FIXED: Tetap pending, menunggu admin proses
} else if ($transactionStatus == 'pending') {
    $newPaymentStatus = 'waiting_payment';
    $newOrderStatus = 'pending';
} else if ($transactionStatus == 'deny') {
    $newPaymentStatus = 'failed';
    $newOrderStatus = 'cancelled';
} else if ($transactionStatus == 'expire') {
    $newPaymentStatus = 'expired';
    $newOrderStatus = 'cancelled';
} else if ($transactionStatus == 'cancel') {
    $newPaymentStatus = 'cancelled';
    $newOrderStatus = 'cancelled';
}

// Update order status jika ada perubahan
if ($newPaymentStatus && $newOrderStatus) {
    // ✅ FIXED: Update orders table sesuai struktur
    $stmt = $mysqli->prepare("
        UPDATE orders 
        SET payment_status = ?, 
            order_status = ?,
            updated_at = NOW()
        WHERE id_order = ?
    ");
    
    $stmt->bind_param("ssi", $newPaymentStatus, $newOrderStatus, $orderId);
    
    if ($stmt->execute()) {
        error_log("Order {$orderNumber} updated: Payment={$newPaymentStatus}, Order={$newOrderStatus}");
        
        // Jika pembayaran berhasil dan sebelumnya pending, kembalikan stok jika dibatalkan
        if (in_array($newOrderStatus, ['cancelled']) && $currentOrderStatus != 'cancelled') {
            // Kembalikan stok produk
            $itemsStmt = $mysqli->prepare("
                SELECT id_produk, quantity 
                FROM order_items 
                WHERE id_order = ?
            ");
            $itemsStmt->bind_param("i", $orderId);
            $itemsStmt->execute();
            $itemsResult = $itemsStmt->get_result();
            
            while ($item = $itemsResult->fetch_assoc()) {
                $updateStockStmt = $mysqli->prepare("
                    UPDATE produk 
                    SET stok = stok + ? 
                    WHERE id_produk = ?
                ");
                $updateStockStmt->bind_param("ii", $item['quantity'], $item['id_produk']);
                $updateStockStmt->execute();
                $updateStockStmt->close();
            }
            
            $itemsStmt->close();
        }
        
        http_response_code(200);
        echo json_encode([
            'status' => 'success', 
            'message' => 'Notification processed',
            'order_number' => $orderNumber,
            'payment_status' => $newPaymentStatus,
            'order_status' => $newOrderStatus
        ]);
    } else {
        error_log("Failed to update order {$orderNumber}: " . $stmt->error);
        http_response_code(500);
        echo json_encode([
            'status' => 'error', 
            'message' => 'Failed to update order'
        ]);
    }
    
    $stmt->close();
} else {
    error_log("Unknown transaction status for order {$orderNumber}: {$transactionStatus}");
    http_response_code(400);
    echo json_encode([
        'status' => 'error', 
        'message' => 'Unknown transaction status'
    ]);
}

$mysqli->close();
?>