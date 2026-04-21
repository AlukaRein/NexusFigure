<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// Check if user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode([
        'success' => false,
        'message' => 'Silakan login terlebih dahulu'
    ]);
    exit;
}

// Check if user is buyer (not admin/seller)
if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'penjual') {
    echo json_encode([
        'success' => false,
        'message' => 'Fitur wishlist hanya untuk pembeli'
    ]);
    exit;
}

require_once __DIR__ . '/../db.php';

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['id_produk'])) {
        throw new Exception('Product ID tidak ditemukan');
    }
    
    $productId = (int)$input['id_produk'];
    $userId = $_SESSION['user_id'];
    
    $mysqli = get_db_connection();
    
    if (!$mysqli) {
        throw new Exception('Database connection failed');
    }
    
    // Check if product exists
    $stmt = $mysqli->prepare("SELECT id_produk, nama_produk FROM produk WHERE id_produk = ?");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    
    if (!$product) {
        throw new Exception('Produk tidak ditemukan');
    }
    
    // Check if already in wishlist
    $stmt = $mysqli->prepare("SELECT id_wishlist FROM wishlist WHERE id_account = ? AND id_produk = ?");
    $stmt->bind_param("ii", $userId, $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $existing = $result->fetch_assoc();
    $stmt->close();
    
    if ($existing) {
        echo json_encode([
            'success' => false,
            'message' => 'Produk sudah ada di wishlist'
        ]);
        $mysqli->close();
        exit;
    }
    
    // Insert into wishlist
    $stmt = $mysqli->prepare("INSERT INTO wishlist (id_account, id_produk) VALUES (?, ?)");
    $stmt->bind_param("ii", $userId, $productId);
    $stmt->execute();
    $stmt->close();
    
    $mysqli->close();
    
    echo json_encode([
        'success' => true,
        'message' => 'Produk berhasil ditambahkan ke wishlist'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
?>