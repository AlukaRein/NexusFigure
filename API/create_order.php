<?php
// File: /NexusFigure/api/create_order.php

// Aktifkan error reporting untuk debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();

// Set header JSON dulu
header('Content-Type: application/json; charset=utf-8');

// Cek apakah user sudah login
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login first.']);
    exit;
}

// Include dependencies
require_once '../db.php';
require_once 'midtrans_config.php';

// Get JSON input
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

// Validasi input
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON format: ' . json_last_error_msg()]);
    exit;
}

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

// Validasi field wajib
$requiredFields = ['full_name', 'email', 'phone', 'address', 'city', 'province', 'postal_code', 'payment_method'];
foreach ($requiredFields as $field) {
    if (empty($input[$field])) {
        echo json_encode(['success' => false, 'message' => "Field '$field' is required"]);
        exit;
    }
}

// Validasi cart items
if (!isset($input['cart_items']) || !is_array($input['cart_items']) || count($input['cart_items']) === 0) {
    echo json_encode(['success' => false, 'message' => 'Cart is empty']);
    exit;
}

$conn = get_db_connection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

try {
    // Mulai transaksi database
    $conn->begin_transaction();
    
    // Generate order number
    $orderNumber = 'NF' . date('YmdHis') . rand(100, 999);
    $userId = $_SESSION['user_id'];
    
    // Hitung total harga
    $subtotal = 0;
    $shippingCost = $input['shipping_cost'] ?? 8000;
    $cartItems = $input['cart_items'];
    
    foreach ($cartItems as $item) {
        $price = $item['harga'] ?? 0;
        $quantity = $item['quantity'] ?? 1;
        $subtotal += $price * $quantity;
    }
    
    $totalPrice = $subtotal + $shippingCost;
    
    error_log("=== ORDER CREATION START ===");
    error_log("User ID: $userId");
    error_log("Order Number: $orderNumber");
    error_log("Subtotal: $subtotal");
    error_log("Shipping: $shippingCost");
    error_log("Total: $totalPrice");
    
    // **PERUBAHAN PENTING: Tambahkan flag untuk cek apakah perlu mengurangi stok**
    $skipStockReduction = isset($input['skip_stock_reduction']) && $input['skip_stock_reduction'] === true;
    error_log("Skip stock reduction: " . ($skipStockReduction ? 'YES' : 'NO'));
    
    // 1. Simpan order ke database
    $query = "
        INSERT INTO orders 
        (order_number, id_account, full_name, email, phone, address, city, province, 
         postal_code, payment_method, total_price, notes, order_status, payment_status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'waiting_payment')
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }
    
    $notes = $input['notes'] ?? '';
    
    $stmt->bind_param(
        "sissssssssds",
        $orderNumber,
        $userId,
        $input['full_name'],
        $input['email'],
        $input['phone'],
        $input['address'],
        $input['city'],
        $input['province'],
        $input['postal_code'],
        $input['payment_method'],
        $totalPrice,
        $notes
    );
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to save order: ' . $stmt->error);
    }
    
    $orderId = $stmt->insert_id;
$stmt->close();

error_log("Order saved with ID: $orderId");

// ==================== PERBAIKAN: SIMPAN ORDER ITEMS ====================
error_log("=== SAVING ORDER ITEMS TO DATABASE ===");
error_log("Number of cart items: " . count($cartItems));

// Cek apakah tabel order_items ada
$tableCheck = $conn->query("SHOW TABLES LIKE 'order_items'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    error_log("✅ Table order_items exists");
    
    // Prepare statement untuk insert items
    $insertItemStmt = $conn->prepare("
    INSERT INTO order_items 
    (id_order, id_produk, product_name, quantity, unit_price, subtotal) 
    VALUES (?, ?, ?, ?, ?, ?)
");
    
    if (!$insertItemStmt) {
        error_log("❌ Failed to prepare insert statement: " . $conn->error);
    } else {
        $itemCount = 0;
        
        foreach ($cartItems as $index => $item) {
            $productId = isset($item['id_produk']) ? (int)$item['id_produk'] : 0;
            $productName = isset($item['nama_produk']) ? $item['nama_produk'] : 'Unknown Product';
            $quantity = isset($item['quantity']) ? (int)$item['quantity'] : 1;
            $price = isset($item['harga']) ? (float)$item['harga'] : 0;
            $subtotal = $price * $quantity;
            
            error_log("Item #" . ($index + 1) . ":");
            error_log("  - Product ID: $productId");
            error_log("  - Product Name: $productName");
            error_log("  - Quantity: $quantity");
            error_log("  - Price: $price");
            error_log("  - Subtotal: $subtotal");
            
            $insertItemStmt->bind_param(
                "iisidd",
                $orderId,
                $productId,
                $productName,
                $quantity,
                $price,
                $subtotal
            );
            
            if ($insertItemStmt->execute()) {
                $itemCount++;
                error_log("  ✅ Item saved successfully (Insert ID: " . $insertItemStmt->insert_id . ")");
            } else {
                error_log("  ❌ Failed to insert item: " . $insertItemStmt->error);
            }
        }
        
        $insertItemStmt->close();
        error_log("=== TOTAL ITEMS SAVED: $itemCount ===");
        
        if ($itemCount === 0) {
            error_log("⚠️ WARNING: No items were saved to order_items!");
        }
    }
} else {
    error_log("❌ ERROR: Table order_items does not exist!");
    error_log("Please create the table with this SQL:");
    error_log("
        CREATE TABLE IF NOT EXISTS order_items (
            id_order_item INT AUTO_INCREMENT PRIMARY KEY,
            id_order INT NOT NULL,
            id_produk INT NOT NULL,
            product_name VARCHAR(255) NOT NULL,
            quantity INT NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            subtotal DECIMAL(10,2) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (id_order) REFERENCES orders(id_order) ON DELETE CASCADE
        );
    ");
}

// Simpan juga sebagai JSON backup di tabel orders
$itemsDataJson = json_encode($cartItems);
$updateJsonStmt = $conn->prepare("UPDATE orders SET items_data = ? WHERE id_order = ?");
$updateJsonStmt->bind_param("si", $itemsDataJson, $orderId);
$updateJsonStmt->execute();
$updateJsonStmt->close();
error_log("✅ Items data also saved as JSON backup");
// ==================== END PERBAIKAN ====================

    
    // 2. Update product_id jika direct buy
    if (isset($input['is_direct_buy']) && $input['is_direct_buy'] && isset($input['product_id'])) {
        $updateStmt = $conn->prepare("UPDATE orders SET id_produk = ? WHERE id_order = ?");
        $updateStmt->bind_param("ii", $input['product_id'], $orderId);
        $updateStmt->execute();
        $updateStmt->close();
        error_log("Product ID updated: {$input['product_id']}");
    }
    
    // **PERUBAHAN PENTING: Hanya cek stok, tidak langsung kurangi stok**
    // **Stok akan dikurangi hanya saat pembayaran berhasil**
    foreach ($cartItems as $item) {
        $productId = $item['id_produk'] ?? 0;
        $quantity = $item['quantity'] ?? 1;
        
        if ($productId > 0) {
            // Cek stok tersedia dengan FOR UPDATE untuk lock row
            $checkStmt = $conn->prepare("SELECT stok, nama_produk FROM produk WHERE id_produk = ? FOR UPDATE");
            $checkStmt->bind_param("i", $productId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkRow = $checkResult->fetch_assoc()) {
                if ($checkRow['stok'] < $quantity) {
                    throw new Exception("Insufficient stock for {$checkRow['nama_produk']}. Available: {$checkRow['stok']}, Requested: $quantity");
                }
                
                error_log("Stock available for product $productId: {$checkRow['stok']} units");
                
                // **Hanya kurangi stok jika flag skip_stock_reduction adalah false**
                if (!$skipStockReduction) {
                    $updateStockStmt = $conn->prepare("UPDATE produk SET stok = stok - ? WHERE id_produk = ?");
                    $updateStockStmt->bind_param("ii", $quantity, $productId);
                    $updateStockStmt->execute();
                    
                    if ($updateStockStmt->affected_rows > 0) {
                        error_log("Stock reduced for product $productId by $quantity units");
                    }
                    
                    $updateStockStmt->close();
                } else {
                    error_log("Stock reduction SKIPPED for product $productId");
                }
            }
            $checkStmt->close();
        }
    }
    
    // 4. Hapus cart jika bukan direct buy
    if (isset($input['is_direct_buy']) && !$input['is_direct_buy']) {
        $deleteStmt = $conn->prepare("DELETE FROM cart WHERE id_account = ?");
        $deleteStmt->bind_param("i", $userId);
        $deleteStmt->execute();
        $deleteStmt->close();
        error_log("Cart cleared for user $userId");
    }
    
    // 5. Buat Midtrans snap token
    $customerDetails = [
        'first_name' => $input['full_name'],
        'last_name' => '',
        'email' => $input['email'],
        'phone' => $input['phone'],
        'billing_address' => [
            'first_name' => $input['full_name'],
            'last_name' => '',
            'email' => $input['email'],
            'phone' => $input['phone'],
            'address' => $input['address'],
            'city' => $input['city'],
            'postal_code' => $input['postal_code'],
            'country_code' => 'IDN'
        ],
        'shipping_address' => [
            'first_name' => $input['full_name'],
            'last_name' => '',
            'email' => $input['email'],
            'phone' => $input['phone'],
            'address' => $input['address'],
            'city' => $input['city'],
            'postal_code' => $input['postal_code'],
            'country_code' => 'IDN'
        ]
    ];
    
    $itemDetails = [];
    foreach ($cartItems as $item) {
        $itemDetails[] = [
            'id' => (string)($item['id_produk'] ?? '0'),
            'price' => (int)($item['harga'] ?? 0),
            'quantity' => (int)($item['quantity'] ?? 1),
            'name' => $item['nama_produk'] ?? 'Product'
        ];
    }
    
    // Tambahkan shipping sebagai item terpisah
    $itemDetails[] = [
        'id' => 'shipping',
        'price' => (int)$shippingCost,
        'quantity' => 1,
        'name' => 'Ongkos Kirim'
    ];
    
    $snapToken = null;
    $useTestMode = false;
    
   // Coba buat token Midtrans dengan error handling lengkap
try {
    error_log("=== CREATING MIDTRANS TOKEN ===");
    error_log("Order Number: " . $orderNumber);
    error_log("Total Price: " . $totalPrice);
    error_log("Customer Details: " . json_encode($customerDetails));
    error_log("Item Details: " . json_encode($itemDetails));
    
    // Validasi data sebelum kirim ke Midtrans
    if ($totalPrice <= 0) {
        throw new Exception("Invalid total price: $totalPrice");
    }
    
    if (empty($itemDetails)) {
        throw new Exception("Item details is empty");
    }
    
    $snapToken = createMidtransSnapToken($orderNumber, $totalPrice, $customerDetails, $itemDetails);
    
    if (empty($snapToken)) {
        throw new Exception("Snap token is empty");
    }
    
    error_log("✅ Midtrans token created successfully");
    error_log("Token preview: " . substr($snapToken, 0, 30) . "...");
    
} catch (Exception $e) {
    error_log("❌ MIDTRANS TOKEN CREATION FAILED!");
    error_log("Error Type: " . get_class($e));
    error_log("Error Message: " . $e->getMessage());
    error_log("Error File: " . $e->getFile() . " (Line " . $e->getLine() . ")");
    error_log("Full Trace: " . $e->getTraceAsString());
    
    // Rollback transaksi jika token gagal
    $conn->rollback();
    
    echo json_encode([
        'success' => false,
        'message' => 'Gagal membuat token pembayaran: ' . $e->getMessage(),
        'error_detail' => [
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'order_number' => $orderNumber
        ]
    ]);
    exit;
}
    
    // 6. Update order dengan snap token
    $updateTokenStmt = $conn->prepare("UPDATE orders SET snap_token = ? WHERE id_order = ?");
    $updateTokenStmt->bind_param("si", $snapToken, $orderId);
    $updateTokenStmt->execute();
    $updateTokenStmt->close();
    
    // Commit transaksi database
    $conn->commit();
    
    error_log("=== ORDER CREATION COMPLETED ===");
    
    // Response ke frontend
    echo json_encode([
        'success' => true,
        'snap_token' => $snapToken,
        'order_id' => $orderId,
        'order_number' => $orderNumber,
        'total_price' => $totalPrice,
        'use_test_mode' => $useTestMode,
        'message' => 'Order created successfully'
    ]);
    
} catch (Exception $e) {
    // Rollback jika ada error
    if ($conn) {
        $conn->rollback();
    }
    
    error_log("ORDER CREATION ERROR: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
} finally {
    if ($conn) {
        $conn->close();
    }
}