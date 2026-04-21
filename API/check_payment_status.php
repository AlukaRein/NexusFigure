<?php
// File: /NexusFigure/api/check_payment_status.php

session_start();
require_once '../db.php';

header('Content-Type: application/json; charset=utf-8');

// Cek apakah user sudah login
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized', 'status' => 'unauthorized']);
    exit;
}

// Ambil data dari POST
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

$orderId = $input['order_id'] ?? 0;
$userId = $_SESSION['user_id'];

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID tidak valid', 'status' => 'invalid']);
    exit;
}

$conn = get_db_connection();

try {
    // Ambil status order
    $stmt = $conn->prepare("
        SELECT payment_status, order_status 
        FROM orders 
        WHERE id_order = ? AND id_account = ?
    ");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Order tidak ditemukan',
            'status' => 'not_found'
        ]);
        $stmt->close();
        $conn->close();
        exit;
    }
    
    $order = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    
    // Tentukan status berdasarkan payment_status dan order_status
    $status = 'pending';
    
    if ($order['payment_status'] === 'paid' || 
        $order['payment_status'] === 'settlement' || 
        $order['payment_status'] === 'success') {
        $status = 'success';
    } elseif ($order['payment_status'] === 'cancelled' || 
              $order['order_status'] === 'cancelled') {
        $status = 'cancelled';
    } elseif ($order['payment_status'] === 'expired') {
        $status = 'expired';
    } elseif ($order['payment_status'] === 'failed' || 
              $order['payment_status'] === 'deny') {
        $status = 'failed';
    } elseif ($order['payment_status'] === 'waiting_payment' || 
              $order['payment_status'] === 'pending') {
        $status = 'pending';
    }
    
    echo json_encode([
        'success' => true,
        'status' => $status,
        'payment_status' => $order['payment_status'],
        'order_status' => $order['order_status'],
        'order_id' => $orderId
    ]);
    
} catch (Exception $e) {
    error_log("Check payment status error: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage(),
        'status' => 'error'
    ]);
    
    if ($conn) {
        $conn->close();
    }
}
?>