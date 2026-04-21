<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user_id'];
$orderId = $_GET['order_id'] ?? 0;

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

$conn = get_db_connection();

// Ambil detail order dengan timeline
$stmt = $conn->prepare("
    SELECT 
        o.*,
        DATE_FORMAT(o.created_at, '%d %M %Y %H:%i') as order_created,
        DATE_FORMAT(o.expiry_time, '%d %M %Y %H:%i') as order_expiry,
        DATE_FORMAT(o.updated_at, '%d %M %Y %H:%i') as last_updated,
        CASE 
            WHEN o.payment_status IN ('paid', 'settlement', 'capture') AND o.order_status = 'completed' THEN 'completed'
            WHEN o.payment_status IN ('paid', 'settlement', 'capture') AND o.order_status = 'processing' THEN 'processing'
            WHEN o.payment_status IN ('paid', 'settlement', 'capture') AND o.order_status = 'shipped' THEN 'shipped'
            WHEN o.payment_status IN ('paid', 'settlement', 'capture') THEN 'payment_success'
            WHEN o.cancel_request = 1 AND o.order_status = 'cancel_requested' THEN 'cancel_requested'
            WHEN o.cancel_request = 1 AND o.order_status = 'cancelled' THEN 'cancelled'
            WHEN o.payment_status = 'waiting_payment' THEN 'order_created'
            ELSE 'pending'
        END as current_status
    FROM orders o
    WHERE o.id_order = ? AND o.id_account = ?
");
$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $order = $result->fetch_assoc();
    
    // Buat timeline berdasarkan status
    $timeline = [];
    
    // Pesanan dibuat
    $timeline[] = [
        'status' => 'order_created',
        'title' => 'Pesanan Dibuat',
        'description' => 'Pesanan Anda telah dibuat dan menunggu pembayaran',
        'date' => $order['order_created'],
        'completed' => true,
        'current' => $order['current_status'] === 'order_created'
    ];
    
    // Jika sudah bayar
    if (in_array($order['payment_status'], ['paid', 'settlement', 'capture'])) {
        $timeline[] = [
            'status' => 'payment_success',
            'title' => 'Pembayaran Berhasil',
            'description' => 'Pembayaran Anda telah berhasil diverifikasi',
            'date' => $order['last_updated'],
            'completed' => true,
            'current' => $order['current_status'] === 'payment_success'
        ];
    }
    
    // Status processing
    if ($order['order_status'] === 'processing') {
        $timeline[] = [
            'status' => 'processing',
            'title' => 'Sedang Diproses',
            'description' => 'Pesanan Anda sedang diproses oleh penjual',
            'date' => $order['last_updated'],
            'completed' => true,
            'current' => $order['current_status'] === 'processing'
        ];
    }
    
    // Status shipped
    if ($order['order_status'] === 'shipped') {
        $timeline[] = [
            'status' => 'shipped',
            'title' => 'Dikirim',
            'description' => 'Pesanan Anda telah dikirim',
            'date' => $order['last_updated'],
            'completed' => true,
            'current' => $order['current_status'] === 'shipped'
        ];
    }
    
    // Status completed/delivered
    if (in_array($order['order_status'], ['completed', 'delivered'])) {
        $timeline[] = [
            'status' => 'delivered',
            'title' => 'Terkirim',
            'description' => 'Pesanan Anda telah sampai',
            'date' => $order['last_updated'],
            'completed' => true,
            'current' => $order['current_status'] === 'completed'
        ];
    }
    
    echo json_encode([
        'success' => true,
        'order' => $order,
        'timeline' => $timeline,
        'current_status' => $order['current_status']
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
}

$stmt->close();
$conn->close();
?>