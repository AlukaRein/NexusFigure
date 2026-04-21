<?php
// Simple smoke test for API/recreate_order.php logic (non-destructive)
require_once __DIR__ . '/../db.php';

$argvOrderId = isset($argv[1]) ? intval($argv[1]) : 0;

try {
    $conn = get_db_connection();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'DB connection failed: ' . $e->getMessage()]);
    exit(1);
}

if ($argvOrderId <= 0) {
    // Try to pick a recent order
    $res = $conn->query("SELECT id_order FROM orders ORDER BY created_at DESC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $orderId = intval($row['id_order']);
    } else {
        echo json_encode(['success' => false, 'message' => 'No order_id provided and no orders found in DB']);
        $conn->close();
        exit(1);
    }
} else {
    $orderId = $argvOrderId;
}

// Mimic recreate_order logic (read-only)
$stmt = $conn->prepare("SELECT o.*, p.nama_produk, p.harga, p.gambar, p.kategori FROM orders o LEFT JOIN produk p ON o.id_produk = p.id_produk WHERE o.id_order = ? LIMIT 1");
$stmt->bind_param('i', $orderId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Order not found', 'order_id' => $orderId]);
    $stmt->close();
    $conn->close();
    exit(0);
}

$oldOrder = $result->fetch_assoc();
$stmt->close();

$response = ['success' => true, 'order_id' => $orderId];

if (!empty($oldOrder['id_produk'])) {
    $response['direct_buy'] = true;
    $response['product_id'] = intval($oldOrder['id_produk']);
    $response['quantity'] = intval($oldOrder['quantity'] ?? 1);
} else {
    // fetch order_items if exists
    $stmt2 = $conn->prepare("SELECT oi.id_produk, oi.quantity, p.nama_produk, p.harga FROM order_items oi JOIN produk p ON oi.id_produk = p.id_produk WHERE oi.id_order = ?");
    $stmt2->bind_param('i', $orderId);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    $items = [];
    while ($r = $res2->fetch_assoc()) {
        $items[] = $r;
    }
    $stmt2->close();

    $response['direct_buy'] = false;
    $response['items_count'] = count($items);
    $response['items_preview'] = array_slice($items, 0, 5);
}

$conn->close();

echo json_encode($response, JSON_PRETTY_PRINT);
