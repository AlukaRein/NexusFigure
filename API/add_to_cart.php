<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode([
        'success' => false,
        'message' => 'Silakan login terlebih dahulu'
    ]);
    exit;
}

require_once __DIR__ . '/../db.php';

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['id_produk']) || !isset($input['quantity'])) {
        throw new Exception('Data tidak lengkap');
    }
    
    $productId = (int)$input['id_produk'];
    $quantity = (int)$input['quantity'];
    $userId = $_SESSION['user_id'];
    
    if ($quantity < 1) {
        throw new Exception('Jumlah tidak valid');
    }
    
    $mysqli = get_db_connection();
    
    if (!$mysqli) {
        throw new Exception('Database connection failed');
    }
    
    // Check product stock
    $stmt = $mysqli->prepare("SELECT stok, nama_produk FROM produk WHERE id_produk = ?");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    
    if (!$product) {
        throw new Exception('Produk tidak ditemukan');
    }
    
    if ($product['stok'] < $quantity) {
        throw new Exception('Stok tidak mencukupi');
    }
    
    // Check if product already in cart
    $stmt = $mysqli->prepare("SELECT id_cart, quantity FROM cart WHERE id_account = ? AND id_produk = ?");
    $stmt->bind_param("ii", $userId, $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $existingCart = $result->fetch_assoc();
    $stmt->close();
    
    if ($existingCart) {
        // Update quantity
        $newQuantity = $existingCart['quantity'] + $quantity;
        
        if ($newQuantity > $product['stok']) {
            throw new Exception('Total quantity melebihi stok');
        }
        
        $stmt = $mysqli->prepare("UPDATE cart SET quantity = ? WHERE id_cart = ?");
        $stmt->bind_param("ii", $newQuantity, $existingCart['id_cart']);
        $stmt->execute();
        $stmt->close();
    } else {
        // Insert new cart item
        $stmt = $mysqli->prepare("INSERT INTO cart (id_account, id_produk, quantity) VALUES (?, ?, ?)");
        $stmt->bind_param("iii", $userId, $productId, $quantity);
        $stmt->execute();
        $stmt->close();
    }
    
    $mysqli->close();
    
    echo json_encode([
        'success' => true,
        'message' => 'Produk berhasil ditambahkan ke keranjang'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
?>