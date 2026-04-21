<?php
session_start();
require_once '../db.php';

// Cek jika user sudah login
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Cek jika request adalah POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get JSON data
$data = json_decode(file_get_contents('php://input'), true);
$orderId = isset($data['order_id']) ? intval($data['order_id']) : 0;
$action = isset($data['action']) ? $data['action'] : 'cancel';

if ($orderId <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
    exit;
}

$conn = get_db_connection();

error_log("🔄 [API update_stock_on_cancel.php] Order ID: $orderId, Action: $action");

try {
    // Mulai transaction
    $conn->begin_transaction();
    
    $returnedItems = 0;
    
    // 1. Ambil detail order items
    $stmt = $conn->prepare("
        SELECT oi.id_produk, oi.quantity 
        FROM order_items oi 
        WHERE oi.id_order = ?
    ");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Coba ambil dari single product order
        $stmt = $conn->prepare("
            SELECT id_produk, quantity 
            FROM orders 
            WHERE id_order = ?
        ");
        $stmt->bind_param("i", $orderId);
        $stmt->execute();
        $result = $stmt->get_result();
    }
    
    // 2. Update stok untuk setiap produk
    while ($row = $result->fetch_assoc()) {
        $productId = $row['id_produk'];
        $quantity = $row['quantity'];
        
        error_log("📦 Mengembalikan stok: Produk ID $productId, Quantity: $quantity");
        
        // Update stok
        $updateStmt = $conn->prepare("
            UPDATE produk 
            SET stok = stok + ? 
            WHERE id_produk = ?
        ");
        $updateStmt->bind_param("ii", $quantity, $productId);
        
        if ($updateStmt->execute()) {
            $returnedItems++;
            error_log("✅ Stok produk ID $productId berhasil dikembalikan");
        } else {
            error_log("❌ Gagal mengembalikan stok produk ID $productId");
        }
        $updateStmt->close();
    }
    $stmt->close();
    
    // 3. Update status order jika diperlukan
    if ($action === 'cancel' || $action === 'expire') {
        $status = ($action === 'expire') ? 'expired' : 'cancelled';
        $updateOrderStmt = $conn->prepare("
            UPDATE orders 
            SET payment_status = ?, 
                order_status = ?, 
                updated_at = NOW() 
            WHERE id_order = ?
        ");
        $updateOrderStmt->bind_param("ssi", $status, $status, $orderId);
        $updateOrderStmt->execute();
        $updateOrderStmt->close();
    }
    
    // 4. Commit transaction
    $conn->commit();
    
    error_log("✅ [API] Selesai. Total produk dikembalikan: $returnedItems");
    
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true, 
        'message' => "Stok untuk $returnedItems produk berhasil dikembalikan",
        'items_returned' => $returnedItems,
        'action' => $action
    ]);
    
} catch (Exception $e) {
    // Rollback jika error
    $conn->rollback();
    
    error_log("❌ [API] Error: " . $e->getMessage());
    
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false, 
        'message' => 'Error updating stock: ' . $e->getMessage()
    ]);
    
} finally {
    $conn->close();
}
?>