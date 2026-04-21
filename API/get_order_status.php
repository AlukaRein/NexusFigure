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

$userId = $_SESSION['user_id'];
$orderId = intval($_GET['order_id'] ?? 0);

if ($orderId <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID pesanan tidak valid']);
    exit;
}

// Ambil detail pesanan
$query = "SELECT 
    o.id_order,
    o.order_number,
    o.order_status,
    o.payment_status,
    o.total_price,
    o.id_produk,
    o.created_at,
    o.updated_at,
    o.cancel_request,
    o.cancel_request_reason,
    o.cancel_request_at,
    o.cancelled_at,
    a.full_name as customer_name,
    a.user_email as customer_email
FROM orders o
LEFT JOIN account a ON o.id_account = a.id_account
WHERE o.id_order = ? AND o.id_account = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan']);
    exit;
}

$order = $result->fetch_assoc();

// Ambil produk dalam pesanan
$productQuery = "SELECT 
    p.id_produk,
    p.nama_produk,
    p.gambar,
    p.harga,
    oi.quantity,
    (p.harga * oi.quantity) as subtotal,
    r.rating,
    r.review,
    r.created_at as rating_date
FROM order_items oi
LEFT JOIN produk p ON oi.id_produk = p.id_produk
LEFT JOIN ratings r ON (r.id_order = oi.id_order AND r.id_produk = oi.id_produk AND r.id_account = ?)
WHERE oi.id_order = ?";

$productStmt = $conn->prepare($productQuery);
$productStmt->bind_param("ii", $userId, $orderId);
$productStmt->execute();
$productResult = $productStmt->get_result();

$products = [];
while ($product = $productResult->fetch_assoc()) {
    $products[] = $product;
}

// Jika tidak ada di order_items, coba ambil dari field id_produk di orders
if (empty($products) && !empty($order['id_produk'])) {
    $singleProductQuery = "SELECT 
        p.id_produk,
        p.nama_produk,
        p.gambar,
        p.harga,
        1 as quantity,
        p.harga as subtotal,
        r.rating,
        r.review,
        r.created_at as rating_date
    FROM produk p
    LEFT JOIN ratings r ON (r.id_order = ? AND r.id_produk = p.id_produk AND r.id_account = ?)
    WHERE p.id_produk = ?";
    
    $singleStmt = $conn->prepare($singleProductQuery);
    $singleStmt->bind_param("iii", $orderId, $userId, $order['id_produk']);
    $singleStmt->execute();
    $singleResult = $singleStmt->get_result();
    
    if ($singleProduct = $singleResult->fetch_assoc()) {
        $products[] = $singleProduct;
    }
    $singleStmt->close();
}

// Format status untuk display
function getStatusText($status) {
    switch(strtolower($status)) {
        case 'pending':
            return 'Menunggu Pembayaran';
        case 'processing':
            return 'Sedang Diproses';
        case 'shipped':
            return 'Sedang Dikirim';
        case 'delivered':
            return 'Pesanan Selesai';
        case 'cancelled':
            return 'Dibatalkan';
        case 'cancel_requested':
            return 'Permintaan Pembatalan';
        default:
            return ucfirst($status);
    }
}

function getStatusColor($status) {
    switch(strtolower($status)) {
        case 'pending':
            return '#f57c00';
        case 'processing':
            return '#1976d2';
        case 'shipped':
            return '#7b1fa2';
        case 'delivered':
            return '#2e7d32';
        case 'cancelled':
            return '#c62828';
        case 'cancel_requested':
            return '#ff9800';
        default:
            return '#6c757d';
    }
}

// Siapkan response
$response = [
    'success' => true,
    'order' => [
        'id_order' => $order['id_order'],
        'order_number' => $order['order_number'],
        'order_status' => $order['order_status'],
        'order_status_text' => getStatusText($order['order_status']),
        'order_status_color' => getStatusColor($order['order_status']),
        'payment_status' => $order['payment_status'],
        'total_price' => $order['total_price'],
        'total_price_formatted' => 'Rp ' . number_format($order['total_price'], 0, ',', '.'),
        'created_at' => $order['created_at'],
        'created_at_formatted' => date('d F Y H:i', strtotime($order['created_at'])),
        'updated_at' => $order['updated_at'],
        'updated_at_formatted' => date('d F Y H:i', strtotime($order['updated_at'])),
        'cancel_request' => $order['cancel_request'],
        'cancel_request_reason' => $order['cancel_request_reason'],
        'cancel_request_at' => $order['cancel_request_at'],
        'cancelled_at' => $order['cancelled_at'],
        'customer_name' => $order['customer_name'],
        'customer_email' => $order['customer_email'],
        'can_rate' => $order['order_status'] === 'delivered',
        'can_cancel' => in_array($order['order_status'], ['pending', 'processing']) && !$order['cancel_request']
    ],
    'products' => $products
];

echo json_encode($response);

$stmt->close();
$productStmt->close();
$conn->close();
?>