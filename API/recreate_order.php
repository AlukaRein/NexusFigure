<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user_id'];

// Get JSON data
$data = json_decode(file_get_contents('php://input'), true);
$oldOrderId = isset($data['order_id']) ? intval($data['order_id']) : 0;

if ($oldOrderId <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
    exit;
}

$conn = get_db_connection();

try {
    // 1. Ambil data order lama
    $stmt = $conn->prepare("
        SELECT o.*, p.nama_produk, p.harga, p.gambar, p.kategori
        FROM orders o
        LEFT JOIN produk p ON o.id_produk = p.id_produk
        WHERE o.id_order = ? AND o.id_account = ?
    ");
    $stmt->bind_param("ii", $oldOrderId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }
    
    $oldOrder = $result->fetch_assoc();
    $stmt->close();
    
    // 2. Cek jika ada id_produk (single product order)
    if ($oldOrder['id_produk']) {
        // Direct buy product
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'direct_buy' => true,
            'product_id' => $oldOrder['id_produk'],
            'quantity' => $oldOrder['quantity'],
            'message' => 'Redirecting to checkout'
        ]);
    } else {
        // Multi-product order (from cart)
        // Ambil items dari order_items
        $stmt = $conn->prepare("
            SELECT oi.id_produk, oi.quantity, p.nama_produk, p.harga
            FROM order_items oi
            JOIN produk p ON oi.id_produk = p.id_produk
            WHERE oi.id_order = ?
        ");
        $stmt->bind_param("i", $oldOrderId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
        $stmt->close();
        
        // Kosongkan cart user terlebih dahulu
        $clearStmt = $conn->prepare("DELETE FROM cart WHERE id_account = ?");
        $clearStmt->bind_param("i", $userId);
        $clearStmt->execute();
        $clearStmt->close();
        
        // Tambahkan items ke cart
        $success = true;
        foreach ($items as $item) {
            $insertStmt = $conn->prepare("
                INSERT INTO cart (id_account, id_produk, quantity) 
                VALUES (?, ?, ?)
            ");
            $insertStmt->bind_param("iii", $userId, $item['id_produk'], $item['quantity']);
            
            if (!$insertStmt->execute()) {
                $success = false;
            }
            $insertStmt->close();
        }
        
        if ($success) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'direct_buy' => false,
                'message' => 'Items added to cart'
            ]);
        } else {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Failed to add items to cart'
            ]);
        }
    }
    
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false, 
        'message' => 'Error: ' . $e->getMessage()
    ]);
    
} finally {
    $conn->close();
}
?>