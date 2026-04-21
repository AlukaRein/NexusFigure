<?php
session_start();
include '../db.php';

// Cek auth
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Cek request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get JSON data
$data = json_decode(file_get_contents('php://input'), true);
$customer_id = intval($data['id'] ?? 0);

if ($customer_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid customer ID']);
    exit;
}

$conn = get_db_connection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Cek apakah customer punya pesanan aktif
$check_stmt = $conn->prepare("SELECT COUNT(*) as order_count FROM orders WHERE id_account = ? AND status NOT IN ('cancelled', 'delivered')");
$check_stmt->bind_param("i", $customer_id);
$check_stmt->execute();
$result = $check_stmt->get_result();
$row = $result->fetch_assoc();
$check_stmt->close();

if ($row['order_count'] > 0) {
    echo json_encode(['success' => false, 'message' => 'Customer has active orders. Cannot delete.']);
    $conn->close();
    exit;
}

// Soft delete (update status) atau hard delete
$delete_stmt = $conn->prepare("UPDATE account SET status = 'inactive', updated_at = NOW() WHERE id_account = ?");
$delete_stmt->bind_param("i", $customer_id);

if ($delete_stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Customer deactivated successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $delete_stmt->error]);
}

$delete_stmt->close();
$conn->close();
?>