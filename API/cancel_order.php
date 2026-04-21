<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$orderId = $_POST['order_id'] ?? 0;
$userId = $_SESSION['user_id'];

$conn = get_db_connection();

// Check if order belongs to user and is still pending
$checkStmt = $conn->prepare("SELECT id_order, payment_status FROM orders WHERE id_order = ? AND id_account = ?");
$checkStmt->bind_param("ii", $orderId, $userId);
$checkStmt->execute();
$result = $checkStmt->get_result();
$order = $result->fetch_assoc();

if (!$order) {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit;
}

if ($order['payment_status'] !== 'waiting_payment' && $order['payment_status'] !== 'pending') {
    echo json_encode(['success' => false, 'message' => 'Order cannot be cancelled']);
    exit;
}

// Update order status
$updateStmt = $conn->prepare("UPDATE orders SET order_status = 'cancelled', payment_status = 'cancelled' WHERE id_order = ?");
$updateStmt->bind_param("i", $orderId);

if ($updateStmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Order cancelled successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to cancel order']);
}

$updateStmt->close();
$checkStmt->close();
$conn->close();
?>