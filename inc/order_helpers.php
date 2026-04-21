<?php
// Shared order helper functions
// safe path to db.php
require_once __DIR__ . '/../db.php';

if (!function_exists('returnStockOnCancel')) {
function returnStockOnCancel($orderId) {
    $conn = get_db_connection();
    
    try {
        error_log("🔄 [returnStockOnCancel] Memulai pengembalian stok untuk Order ID: " . $orderId);
        
        // 1. First, try to get from order_items (multi-product order)
        $stmt = $conn->prepare("\n            SELECT oi.id_produk, oi.quantity \n            FROM order_items oi \n            WHERE oi.id_order = ?\n        ");
        $stmt->bind_param("i", $orderId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $returnedItems = 0;
        
        if ($result && $result->num_rows > 0) {
            // Multi-product order
            error_log("📦 Order multi-item ditemukan, " . $result->num_rows . " item");
            
            while ($row = $result->fetch_assoc()) {
                $productId = $row['id_produk'];
                $quantity = $row['quantity'];
                
                error_log("🔄 Mengembalikan: Produk ID $productId, Quantity: $quantity");
                
                // Get current stock before update
                $checkStmt = $conn->prepare("SELECT stok, nama_produk FROM produk WHERE id_produk = ?");
                $checkStmt->bind_param("i", $productId);
                $checkStmt->execute();
                $checkResult = $checkStmt->get_result();
                
                if ($checkRow = $checkResult->fetch_assoc()) {
                    $oldStock = $checkRow['stok'];
                    $productName = $checkRow['nama_produk'];
                    
                    error_log("📊 Stok lama '$productName' (ID: $productId): $oldStock");
                    
                    // Update stok - TAMBAH stok kembali
                    $updateStmt = $conn->prepare("\n                        UPDATE produk \n                        SET stok = stok + ? \n                        WHERE id_produk = ?\n                    ");
                    $updateStmt->bind_param("ii", $quantity, $productId);
                    
                    if ($updateStmt->execute()) {
                        $affectedRows = $updateStmt->affected_rows;
                        
                        // Get new stock
                        $newCheckStmt = $conn->prepare("SELECT stok FROM produk WHERE id_produk = ?");
                        $newCheckStmt->bind_param("i", $productId);
                        $newCheckStmt->execute();
                        $newResult = $newCheckStmt->get_result();
                        $newRow = $newResult->fetch_assoc();
                        $newStock = $newRow['stok'];
                        $newCheckStmt->close();
                        
                        error_log("✅ Stok '$productName' diperbarui: $oldStock + $quantity = $newStock");
                        $returnedItems++;
                    } else {
                        error_log("❌ Gagal update stok produk ID $productId: " . $updateStmt->error);
                    }
                    $updateStmt->close();
                } else {
                    error_log("⚠️ Produk ID $productId tidak ditemukan di database");
                }
                $checkStmt->close();
            }
        } else {
            // Try to get from orders (single product order)
            error_log("📦 Order single-item, cek dari tabel orders");
            
            $stmt2 = $conn->prepare("\n                SELECT id_produk, quantity \n                FROM orders \n                WHERE id_order = ?\n            ");
            $stmt2->bind_param("i", $orderId);
            $stmt2->execute();
            $result2 = $stmt2->get_result();
            
            if ($result2 && $result2->num_rows > 0) {
                $row = $result2->fetch_assoc();
                if (!empty($row['id_produk'])) {
                    $productId = $row['id_produk'];
                    $quantity = $row['quantity'] ?? 1;
                    
                    error_log("🔄 Mengembalikan: Produk ID $productId, Quantity: $quantity");
                    
                    // Get current stock before update
                    $checkStmt = $conn->prepare("SELECT stok, nama_produk FROM produk WHERE id_produk = ?");
                    $checkStmt->bind_param("i", $productId);
                    $checkStmt->execute();
                    $checkResult = $checkStmt->get_result();
                    
                    if ($checkRow = $checkResult->fetch_assoc()) {
                        $oldStock = $checkRow['stok'];
                        $productName = $checkRow['nama_produk'];
                        
                        error_log("📊 Stok lama '$productName' (ID: $productId): $oldStock");
                        
                        // Update stok
                        $updateStmt = $conn->prepare("\n                            UPDATE produk \n                            SET stok = stok + ? \n                            WHERE id_produk = ?\n                        ");
                        $updateStmt->bind_param("ii", $quantity, $productId);
                        
                        if ($updateStmt->execute()) {
                            // Get new stock
                            $newCheckStmt = $conn->prepare("SELECT stok FROM produk WHERE id_produk = ?");
                            $newCheckStmt->bind_param("i", $productId);
                            $newCheckStmt->execute();
                            $newResult = $newCheckStmt->get_result();
                            $newRow = $newResult->fetch_assoc();
                            $newStock = $newRow['stok'];
                            $newCheckStmt->close();
                            
                            error_log("✅ Stok '$productName' diperbarui: $oldStock + $quantity = $newStock");
                            $returnedItems++;
                        } else {
                            error_log("❌ Gagal update stok produk ID $productId: " . $updateStmt->error);
                        }
                        $updateStmt->close();
                    } else {
                        error_log("⚠️ Produk ID $productId tidak ditemukan di database");
                    }
                    $checkStmt->close();
                } else {
                    error_log("⚠️ Order ID $orderId tidak memiliki id_produk");
                }
            } else {
                error_log("⚠️ Tidak ada data ditemukan untuk order ID: $orderId");
            }
            $stmt2->close();
        }
        
        $stmt->close();
        $conn->close();
        
        error_log("🏁 Pengembalian stok selesai. Total item dikembalikan: $returnedItems");
        
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['stock_return_log'] = [
                'id_order' => $orderId,
                'returned_items' => $returnedItems,
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }
        
        return ($returnedItems > 0);
        
    } catch (Exception $e) {
        error_log("🔥 ERROR dalam returnStockOnCancel: " . $e->getMessage());
        error_log("🔥 Stack trace: " . $e->getTraceAsString());
        
        if ($conn) {
            $conn->close();
        }
        return false;
    }
}
}
