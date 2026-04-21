<?php
// File: /NexusFigure/api/process_order.php
// FIXED VERSION - Validasi input yang lebih robust

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/process_order_errors.log');

session_start();

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

function logMessage($message) {
    error_log(date('Y-m-d H:i:s') . " - " . $message);
}

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Silakan login terlebih dahulu']);
    exit;
}

logMessage("=== ORDER PROCESS START ===");
logMessage("User ID: " . ($_SESSION['user_id'] ?? 'Unknown'));

$rawInput = file_get_contents('php://input');
logMessage("Raw input: " . substr($rawInput, 0, 500)); // Log first 500 chars

if (empty($rawInput)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No data received']);
    exit;
}

$input = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid JSON: ' . json_last_error_msg(),
        'raw_input_sample' => substr($rawInput, 0, 200)
    ]);
    exit;
}

logMessage("JSON decoded successfully");
logMessage("Input keys: " . implode(', ', array_keys($input)));

try {
    require_once __DIR__ . '/../db.php';
    logMessage("Database config loaded");
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database config error: ' . $e->getMessage()]);
    exit;
}

// Check Midtrans config
$midtransEnabled = false;
$configPath = __DIR__ . '/../config/midtrans_config.php';

if (file_exists($configPath)) {
    try {
        require_once $configPath;
        $midtransEnabled = defined('MIDTRANS_SERVER_KEY') && 
                           defined('MIDTRANS_CLIENT_KEY') &&
                           !empty(MIDTRANS_SERVER_KEY) &&
                           !empty(MIDTRANS_CLIENT_KEY);
        
        logMessage("Midtrans enabled: " . ($midtransEnabled ? 'YES' : 'NO'));
    } catch (Exception $e) {
        logMessage("Midtrans config error: " . $e->getMessage());
    }
} else {
    logMessage("Midtrans config not found");
}

try {
    $userId = $_SESSION['user_id'];
    $mysqli = get_db_connection();
    
    if (!$mysqli) {
        throw new Exception('Database connection failed');
    }
    
    logMessage("Database connected successfully");
    $mysqli->begin_transaction();
    
    $fullName = '';
    $orderNumber = '';
    $totalPrice = 0;
    $midtransItems = [];
    
    // CHECKOUT FROM CART (MULTIPLE ITEMS)
    if (isset($input['from_cart']) && $input['from_cart'] === true) {
        logMessage("Processing CART checkout");
        
        $required = ['full_name', 'email', 'phone', 'address', 'city', 'province', 'postal_code', 'payment_method', 'total_price', 'cart_items'];
        foreach ($required as $field) {
            if (!isset($input[$field])) {
                throw new Exception("Field {$field} tidak ditemukan");
            }
            if (is_string($input[$field]) && empty(trim($input[$field]))) {
                throw new Exception("Field {$field} tidak boleh kosong");
            }
        }
        
        $cartItems = $input['cart_items'];
        $fullName = trim($input['full_name']);
        $email = trim($input['email']);
        $phone = trim($input['phone']);
        $address = trim($input['address']);
        $city = trim($input['city']);
        $province = trim($input['province']);
        $postalCode = trim($input['postal_code']);
        $paymentMethod = $input['payment_method'];
        $totalPrice = (float)$input['total_price'];
        $notes = isset($input['notes']) ? trim($input['notes']) : '';

        logMessage("Cart items count: " . count($cartItems));
        logMessage("Total price: " . $totalPrice);

        if (!is_array($cartItems) || count($cartItems) === 0) {
            throw new Exception('Keranjang belanja kosong');
        }
        
        // Check stock for all items
        foreach ($cartItems as $index => $item) {
            if (!isset($item['id_produk']) || !isset($item['jumlah'])) {
                throw new Exception('Data produk tidak valid pada item ' . ($index + 1));
            }
            
            $stmt = $mysqli->prepare("SELECT stok, nama_produk, harga FROM produk WHERE id_produk = ?");
            $stmt->bind_param("i", $item['id_produk']);
            $stmt->execute();
            $result = $stmt->get_result();
            $product = $result->fetch_assoc();
            $stmt->close();
            
            if (!$product) {
                throw new Exception('Produk tidak ditemukan: ' . $item['id_produk']);
            }
            
            if ($product['stok'] < $item['jumlah']) {
                throw new Exception('Stok tidak cukup untuk produk: ' . $product['nama_produk'] . '. Stok tersedia: ' . $product['stok']);
            }
            
            logMessage("Product " . $product['nama_produk'] . " - Stock OK");
        }
        
        $orderNumber = 'NF' . date('YmdHis') . rand(100, 999);
        $orderStatus = 'pending';
        $paymentStatus = 'waiting_payment';
        $firstProductId = $cartItems[0]['id_produk'];
        
        // Insert into orders table
        // ✅ FIXED: Tambahkan shipping_cost
        $shippingCost = isset($input['shipping_cost']) ? (float)$input['shipping_cost'] : 0;
        
        $stmt = $mysqli->prepare("
            INSERT INTO orders (
                order_number, 
                id_account, 
                id_produk,
                full_name, 
                email, 
                phone, 
                address, 
                city, 
                province, 
                postal_code, 
                payment_method, 
                total_price,
                shipping_cost,
                notes, 
                order_status,
                payment_status,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        if (!$stmt) {
            throw new Exception('Prepare failed: ' . $mysqli->error);
        }
        
        $stmt->bind_param(
            "siissssssssddsss",
            $orderNumber,
            $userId,
            $firstProductId,
            $fullName,
            $email,
            $phone,
            $address,
            $city,
            $province,
            $postalCode,
            $paymentMethod,
            $totalPrice,
            $shippingCost,
            $notes,
            $orderStatus,
            $paymentStatus
        );
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal membuat pesanan: ' . $stmt->error);
        }
        
        $orderId = $mysqli->insert_id;
        $stmt->close();
        
        logMessage("Order created - ID: " . $orderId . ", Number: " . $orderNumber);
        
        // Insert order items
        foreach ($cartItems as $item) {
            $productId = $item['id_produk'];
            $quantity = $item['jumlah'];
            $unitPrice = $item['harga'];
            $itemSubtotal = $unitPrice * $quantity;
            
            $stmt = $mysqli->prepare("
                INSERT INTO order_items (
                    id_order, 
                    id_produk, 
                    quantity, 
                    price, 
                    subtotal
                ) VALUES (?, ?, ?, ?, ?)
            ");
            
            if (!$stmt) {
                throw new Exception('Prepare order_items failed: ' . $mysqli->error);
            }
            
            $stmt->bind_param("iiidd", 
                $orderId,
                $productId,
                $quantity,
                $unitPrice,
                $itemSubtotal
            );
            
            if (!$stmt->execute()) {
                throw new Exception('Gagal menambahkan item pesanan: ' . $stmt->error);
            }
            $stmt->close();
            
            // Midtrans items
            $midtransItems[] = [
                'id' => (string)$productId,
                'price' => (int)$unitPrice,
                'quantity' => (int)$quantity,
                'name' => substr($item['nama_produk'], 0, 50)
            ];
            
            // Update stock
            $stmt = $mysqli->prepare("UPDATE produk SET stok = stok - ? WHERE id_produk = ?");
            $stmt->bind_param("ii", $quantity, $productId);
            $stmt->execute();
            $stmt->close();
            
            logMessage("Updated stock for product " . $productId);
            
            // Remove from cart
            if (isset($item['id_cart']) && $item['id_cart'] > 0) {
                $stmt = $mysqli->prepare("DELETE FROM cart WHERE id_cart = ? AND id_account = ?");
                $stmt->bind_param("ii", $item['id_cart'], $userId);
                $stmt->execute();
                $stmt->close();
                logMessage("Removed cart item: " . $item['id_cart']);
            }
        }
        
        // Add shipping to Midtrans
        if (isset($input['shipping_cost']) && $input['shipping_cost'] > 0) {
            $midtransItems[] = [
                'id' => 'SHIPPING',
                'price' => (int)$input['shipping_cost'],
                'quantity' => 1,
                'name' => 'Ongkos Kirim'
            ];
        }
        
    } 
    // CHECKOUT SINGLE PRODUCT
    else {
        logMessage("Processing SINGLE PRODUCT checkout");
        
        // ✅ FIXED: Validasi field yang lebih baik
        $requiredFields = [
            'id_produk', 'full_name', 'email', 'phone', 'address', 
            'city', 'province', 'postal_code', 'payment_method', 'total_price'
        ];
        
        $missingFields = [];
        foreach ($requiredFields as $field) {
            if (!isset($input[$field])) {
                $missingFields[] = $field;
            }
        }
        
        if (!empty($missingFields)) {
            throw new Exception("Field berikut tidak ditemukan: " . implode(', ', $missingFields));
        }
        
        // Validasi field string tidak kosong
        $stringFields = ['full_name', 'email', 'phone', 'address', 'city', 'province', 'postal_code', 'payment_method'];
        foreach ($stringFields as $field) {
            if (empty(trim($input[$field]))) {
                throw new Exception("Field {$field} tidak boleh kosong");
            }
        }
        
        $productId = (int)$input['id_produk'];
        $quantity = isset($input['quantity']) ? max(1, (int)$input['quantity']) : 1;
        $fullName = trim($input['full_name']);
        $email = trim($input['email']);
        $phone = trim($input['phone']);
        $address = trim($input['address']);
        $city = trim($input['city']);
        $province = trim($input['province']);
        $postalCode = trim($input['postal_code']);
        $paymentMethod = $input['payment_method'];
        $totalPrice = (float)$input['total_price'];
        $notes = isset($input['notes']) ? trim($input['notes']) : '';
        
        logMessage("Single product - ID: " . $productId . ", Qty: " . $quantity . ", Total: " . $totalPrice);

        // Check stock
        $stmt = $mysqli->prepare("SELECT stok, harga, nama_produk FROM produk WHERE id_produk = ?");
        $stmt->bind_param("i", $productId);
        $stmt->execute();
        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        $stmt->close();
        
        if (!$product) {
            throw new Exception('Produk tidak ditemukan');
        }
        
        if ($product['stok'] < $quantity) {
            throw new Exception('Stok produk ' . $product['nama_produk'] . ' tidak cukup. Stok tersedia: ' . $product['stok']);
        }
        
        $orderNumber = 'NF' . date('YmdHis') . rand(100, 999);
        $orderStatus = 'pending';
        $paymentStatus = 'waiting_payment';
        
        // Insert into orders table
        // ✅ FIXED: Tambahkan shipping_cost
        $shippingCost = isset($input['shipping_cost']) ? (float)$input['shipping_cost'] : 0;
        
        $stmt = $mysqli->prepare("
            INSERT INTO orders (
                order_number, 
                id_account, 
                id_produk,
                full_name, 
                email, 
                phone, 
                address, 
                city, 
                province, 
                postal_code, 
                payment_method, 
                total_price,
                shipping_cost,
                notes, 
                order_status,
                payment_status,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        if (!$stmt) {
            throw new Exception('Prepare failed: ' . $mysqli->error);
        }
        
        $stmt->bind_param(
            "siissssssssddsss",
            $orderNumber,
            $userId,
            $productId,
            $fullName,
            $email,
            $phone,
            $address,
            $city,
            $province,
            $postalCode,
            $paymentMethod,
            $totalPrice,
            $shippingCost,
            $notes,
            $orderStatus,
            $paymentStatus
        );
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal membuat pesanan: ' . $stmt->error);
        }
        
        $orderId = $mysqli->insert_id;
        $stmt->close();
        
        logMessage("Order created - ID: " . $orderId);
        
        // Insert order item
        $stmt = $mysqli->prepare("
            INSERT INTO order_items (
                id_order, 
                id_produk, 
                quantity, 
                price, 
                subtotal
            ) VALUES (?, ?, ?, ?, ?)
        ");
        
        if (!$stmt) {
            throw new Exception('Prepare order_items failed: ' . $mysqli->error);
        }
        
        $itemSubtotal = $product['harga'] * $quantity;
        $stmt->bind_param("iiidd", 
            $orderId,
            $productId,
            $quantity,
            $product['harga'],
            $itemSubtotal
        );
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal menambahkan item pesanan: ' . $stmt->error);
        }
        $stmt->close();
        
        // Midtrans items
        $midtransItems = [
            [
                'id' => (string)$productId,
                'price' => (int)$product['harga'],
                'quantity' => (int)$quantity,
                'name' => substr($product['nama_produk'], 0, 50)
            ]
        ];
        
        // Add shipping
        if (isset($input['shipping_cost']) && $input['shipping_cost'] > 0) {
            $midtransItems[] = [
                'id' => 'SHIPPING',
                'price' => (int)$input['shipping_cost'],
                'quantity' => 1,
                'name' => 'Ongkos Kirim'
            ];
        }
        
        // Update stock
        $stmt = $mysqli->prepare("UPDATE produk SET stok = stok - ? WHERE id_produk = ?");
        $stmt->bind_param("ii", $quantity, $productId);
        $stmt->execute();
        $stmt->close();
        
        logMessage("Stock updated");
    }
    
    // Midtrans integration (jika enabled)
    $snapToken = null;
    
    if ($midtransEnabled && !empty($midtransItems)) {
        try {
            logMessage("Attempting Midtrans integration...");
            
            $customerDetails = [
                'first_name' => $fullName,
                'email' => $email,
                'phone' => $phone
            ];
            
            $snapToken = createMidtransSnapToken(
                $orderNumber,
                (int)$totalPrice,
                $customerDetails,
                $midtransItems
            );
            
            if ($snapToken) {
                $stmt = $mysqli->prepare("UPDATE orders SET snap_token = ? WHERE id_order = ?");
                $stmt->bind_param("si", $snapToken, $orderId);
                $stmt->execute();
                $stmt->close();
                
                logMessage("Midtrans Snap Token created: " . substr($snapToken, 0, 50) . "...");
            }
            
        } catch (Exception $e) {
            logMessage('Midtrans Error: ' . $e->getMessage());
            // Jangan throw error, biarkan order tetap dibuat tanpa snap token
        }
    }
    
    $mysqli->commit();
    $mysqli->close();
    
    logMessage("=== ORDER SUCCESS ===");
    
    $response = [
        'success' => true,
        'message' => 'Pesanan berhasil dibuat',
        'order_id' => $orderId,
        'order_number' => $orderNumber,
        'total_price' => $totalPrice
    ];
    
    if ($snapToken) {
        $response['snap_token'] = $snapToken;
        $response['midtrans_enabled'] = true;
    } else {
        $response['midtrans_enabled'] = false;
        $response['message'] = 'Pesanan berhasil dibuat (tanpa pembayaran online)';
    }
    
    echo json_encode($response);
    
} catch (Exception $e) {
    if (isset($mysqli)) {
        $mysqli->rollback();
        $mysqli->close();
    }
    
    logMessage("=== ORDER ERROR ===");
    logMessage("Error: " . $e->getMessage());
    logMessage("File: " . $e->getFile() . " Line: " . $e->getLine());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>