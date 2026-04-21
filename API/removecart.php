<?php
session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode([
        'success' => false,
        'message' => 'Anda harus login terlebih dahulu'
    ]);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['cart_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Data tidak lengkap'
    ]);
    exit;
}

$cartId = intval($input['cart_id']);
$userId = $_SESSION['user_id'];

include '../db.php';
$conn = get_db_connection();

if (!$conn) {
    echo json_encode([
        'success' => false,
        'message' => 'Koneksi database gagal'
    ]);
    exit;
}

// Delete cart item
$stmt = $conn->prepare("DELETE FROM cart WHERE id_cart = ? AND id_account = ?");
$stmt->bind_param("ii", $cartId, $userId);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'Item berhasil dihapus dari keranjang'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Item tidak ditemukan'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Gagal menghapus item'
    ]);
}

$stmt->close();
$conn->close();
?>