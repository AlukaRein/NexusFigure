<?php
session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Anda harus login terlebih dahulu']);
    exit;
}

include '../db.php';
$conn = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = $_SESSION['user_id'];
    $orderId = intval($_POST['order_id'] ?? 0);
    $productId = intval($_POST['product_id'] ?? 0);
    $rating = intval($_POST['rating'] ?? 0);
    $review = trim($_POST['review'] ?? '');
    
    // Validasi input
    if ($orderId <= 0 || $productId <= 0 || $rating < 1 || $rating > 5) {
        echo json_encode(['success' => false, 'message' => 'Data tidak valid']);
        exit;
    }
    
    // Cek apakah order milik user dan sudah selesai
    $orderCheck = $conn->prepare("SELECT order_status FROM orders WHERE id_order = ? AND id_account = ?");
    $orderCheck->bind_param("ii", $orderId, $userId);
    $orderCheck->execute();
    $orderResult = $orderCheck->get_result();
    
    if ($orderResult->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan']);
        exit;
    }
    
    $order = $orderResult->fetch_assoc();
    
    // PERBAIKAN: Cek payment_status harus 'paid' dan order_status harus 'delivered' atau 'completed'
    $orderCheckPayment = $conn->prepare("SELECT payment_status, order_status FROM orders WHERE id_order = ? AND id_account = ?");
    $orderCheckPayment->bind_param("ii", $orderId, $userId);
    $orderCheckPayment->execute();
    $orderPaymentResult = $orderCheckPayment->get_result();
    $orderData = $orderPaymentResult->fetch_assoc();
    
    if ($orderData['payment_status'] !== 'paid') {
        echo json_encode(['success' => false, 'message' => 'Pesanan belum dibayar']);
        exit;
    }
    
    if (!in_array($orderData['order_status'], ['delivered', 'completed'])) {
        echo json_encode(['success' => false, 'message' => 'Hanya pesanan yang sudah selesai yang bisa diberi rating']);
        exit;
    }
    
    $orderCheckPayment->close();
    
    // Cek apakah sudah pernah memberi rating untuk produk ini di order ini
    $ratingCheck = $conn->prepare("SELECT id_rating FROM ratings WHERE id_order = ? AND id_produk = ? AND id_account = ?");
    $ratingCheck->bind_param("iii", $orderId, $productId, $userId);
    $ratingCheck->execute();
    $ratingResult = $ratingCheck->get_result();
    
    if ($ratingResult->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Anda sudah memberikan rating untuk produk ini']);
        exit;
    }
    
    // Buat tabel ratings jika belum ada
    $createTable = "CREATE TABLE IF NOT EXISTS ratings (
        id_rating INT AUTO_INCREMENT PRIMARY KEY,
        id_account INT NOT NULL,
        id_produk INT NOT NULL,
        id_order INT NOT NULL,
        rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
        review TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (id_account) REFERENCES account(id_account) ON DELETE CASCADE,
        FOREIGN KEY (id_produk) REFERENCES produk(id_produk) ON DELETE CASCADE,
        FOREIGN KEY (id_order) REFERENCES orders(id_order) ON DELETE CASCADE,
        UNIQUE KEY unique_rating (id_order, id_produk, id_account)
    )";
    
    $conn->query($createTable);
    
    // Insert rating
    $insertRating = $conn->prepare("INSERT INTO ratings (id_account, id_produk, id_order, rating, review) VALUES (?, ?, ?, ?, ?)");
    $insertRating->bind_param("iiiis", $userId, $productId, $orderId, $rating, $review);
    
    if ($insertRating->execute()) {
        echo json_encode(['success' => true, 'message' => 'Rating berhasil ditambahkan']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal menambahkan rating: ' . $conn->error]);
    }
    
    $insertRating->close();
    $orderCheck->close();
    $ratingCheck->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan']);
}

$conn->close();
?>