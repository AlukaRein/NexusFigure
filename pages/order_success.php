<?php
session_start();

// Proteksi: Hanya pembeli yang bisa akses
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

// Redirect admin/penjual ke dashboard
if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'penjual') {
    header("Location: /NexusFigure/admin/dashboard.php");
    exit;
}

include '../db.php';

$userId = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'User';

// Get order ID or order number from URL
$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$orderNumber = isset($_GET['order_number']) ? $_GET['order_number'] : '';

if ($orderId === 0 && empty($orderNumber)) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

$conn = get_db_connection();

// Get order details by order_id or order_number
$stmt = null;
$order = null;

if ($orderId > 0) {
    $stmt = $conn->prepare("
        SELECT * FROM orders 
        WHERE id_order = ? AND id_account = ?
    ");
    $stmt->bind_param("ii", $orderId, $userId);
} else {
    $stmt = $conn->prepare("
        SELECT * FROM orders 
        WHERE order_number = ? AND id_account = ?
    ");
    $stmt->bind_param("si", $orderNumber, $userId);
}

$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    $conn->close();
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

// Get the order number for reference
$orderNumber = $order['order_number'];
$orderId = $order['id_order'];

// ============ PERBAIKAN: QUERY ORDER ITEMS ============
$orderItems = [];

error_log("=== FETCHING ORDER ITEMS ===");
error_log("Order ID: " . $orderId);

// Query order_items dengan INNER JOIN untuk memastikan dapat produk
$stmt1 = $conn->prepare("
    SELECT 
        oi.id_order_item,
        oi.id_produk,
        oi.product_name,
        oi.quantity,
        oi.unit_price,
        oi.subtotal,
        p.gambar,
        p.nama_produk,
        p.harga as harga_produk
    FROM order_items oi
    LEFT JOIN produk p ON oi.id_produk = p.id_produk
    WHERE oi.id_order = ?
    ORDER BY oi.id_order_item ASC
");

if ($stmt1) {
    $stmt1->bind_param("i", $orderId);
    
    if ($stmt1->execute()) {
        $result = $stmt1->get_result();
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                // Gunakan nama dari order_items, fallback ke produk
                $row['product_name'] = $row['product_name'] ?: $row['nama_produk'];
                
                // Pastikan ada nilai default
                if (empty($row['gambar'])) {
                    $row['gambar'] = '';
                }
                
                $orderItems[] = $row;
                error_log("✅ Item loaded: {$row['product_name']} x{$row['quantity']}");
            }
            error_log("✅ Found " . count($orderItems) . " items from order_items");
        } else {
            error_log("⚠️ No items found in order_items for order ID: $orderId");
        }
    } else {
        error_log("❌ Query execution failed: " . $stmt1->error);
    }
    
    $stmt1->close();
} else {
    error_log("❌ Failed to prepare statement: " . $conn->error);
}

// Fallback: Jika tidak ada items, coba dari items_data JSON
if (empty($orderItems) && isset($order['items_data']) && !empty($order['items_data'])) {
    error_log("⚠️ Trying items_data JSON fallback...");
    
    $itemsData = json_decode($order['items_data'], true);
    if (is_array($itemsData) && !empty($itemsData)) {
        foreach ($itemsData as $item) {
            $productId = $item['id_produk'] ?? $item['product_id'] ?? 0;
            
            // Ambil data produk dari database dengan JOIN kategori
            if ($productId > 0) {
                $prodStmt = $conn->prepare("
                    SELECT p.nama_produk, p.gambar, p.harga, p.id_kategori, COALESCE(k.nama_kategori, 'Tidak ada kategori') as kategori 
                    FROM produk p 
                    LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
                    WHERE p.id_produk = ?
                ");
                $prodStmt->bind_param("i", $productId);
                $prodStmt->execute();
                $prodResult = $prodStmt->get_result();
                
                if ($prodResult->num_rows > 0) {
                    $prodData = $prodResult->fetch_assoc();
                    
                    $orderItems[] = [
                        'id_produk' => $productId,
                        'product_name' => $prodData['nama_produk'],
                        'gambar' => $prodData['gambar'],
                        'kategori' => $prodData['kategori'],
                        'quantity' => $item['quantity'] ?? 1,
                        'price' => $item['price'] ?? $prodData['harga'],
                        'subtotal' => ($item['quantity'] ?? 1) * ($item['price'] ?? $prodData['harga'])
                    ];
                    
                    error_log("✅ Loaded from JSON: {$prodData['nama_produk']} - {$prodData['kategori']}");
                }
                $prodStmt->close();
            }
        }
        
        if (!empty($orderItems)) {
            error_log("✅ Loaded " . count($orderItems) . " items from items_data JSON");
        }
    }
}

// Last resort: Buat dummy item
if (empty($orderItems)) {
    error_log("❌ NO ITEMS FOUND - Creating dummy item");
    
    $shippingCost = $order['shipping_cost'] ?? 0;
    $productTotal = max(0, ($order['total_price'] ?? 0) - $shippingCost);
    
    $orderItems[] = [
        'product_name' => 'Order #' . $orderNumber,
        'quantity' => 1,
        'price' => $productTotal,
        'subtotal' => $productTotal,
        'gambar' => ''
    ];
}

error_log("=== FINAL ITEMS COUNT: " . count($orderItems) . " ===");

// If no items found with id_order, try with order_id foreign key
if (empty($orderItems)) {
    $stmt1b = $conn->prepare("
        SELECT 
            oi.*,
            p.nama_produk as product_name,
            p.gambar,
            p.harga as harga_produk,
            p.deskripsi
        FROM order_items oi
        LEFT JOIN produk p ON oi.id_produk = p.id_produk
        WHERE oi.id_order = ?
        ORDER BY oi.id_order_item ASC
    ");
    
    if ($stmt1b) {
        $stmt1b->bind_param("i", $orderId);
        if ($stmt1b->execute()) {
            $result = $stmt1b->get_result();
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $orderItems[] = $row;
                }
                error_log("[SUCCESS] Found " . count($orderItems) . " items in order_items table");
            }
        }
        $stmt1b->close();
    }
}

// 2. Jika order_items kosong, coba data JSON di orders
if (empty($orderItems) && isset($order['items_data']) && !empty($order['items_data'])) {
    try {
        $itemsData = json_decode($order['items_data'], true);
        if (is_array($itemsData) && !empty($itemsData)) {
            $orderItems = $itemsData;
            error_log("[SUCCESS] Loaded " . count($orderItems) . " items from items_data JSON");
        }
    } catch (Exception $e) {
        error_log("[ERROR] Failed to decode items_data JSON: " . $e->getMessage());
    }
}

// 3. Jika masih kosong, coba langsung dari tabel produk via id_produk di orders
if (empty($orderItems) && isset($order['id_produk']) && $order['id_produk'] > 0) {
    $stmt3 = $conn->prepare("
        SELECT 
            p.id_produk,
            p.nama_produk as product_name,
            p.gambar,
            p.harga as unit_price,
            p.deskripsi,
            1 as quantity,
            p.harga as subtotal
        FROM produk p
        WHERE p.id_produk = ?
    ");
    
    if ($stmt3) {
        $stmt3->bind_param("i", $order['id_produk']);
        if ($stmt3->execute()) {
            $result3 = $stmt3->get_result();
            if ($result3->num_rows > 0) {
                while ($row = $result3->fetch_assoc()) {
                    $orderItems[] = $row;
                }
                error_log("[SUCCESS] Found product from legacy id_produk field");
            }
        }
        $stmt3->close();
    }
}

// 4. Jika masih kosong, buat item minimal dari total
if (empty($orderItems) && isset($order['total_price']) && $order['total_price'] > 0) {
    $shippingCost = $order['shipping_cost'] ?? 0;
    $productTotal = max(0, $order['total_price'] - $shippingCost);
    
    $orderItems[] = [
        'product_name' => 'Order #' . $orderNumber,
        'quantity' => 1,
        'unit_price' => $productTotal,
        'subtotal' => $productTotal,
        'gambar' => '',
        'deskripsi' => 'Order items unavailable'
    ];
    error_log("[FALLBACK] Created minimal item from order total");
}

// ============ FUNGSI HELPER UNTUK GAMBAR ============
function get_fixed_image_path($image_path, $product_id = null) {
    if (empty($image_path)) {
        return 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22%3E%3Crect fill=%22%23f0f0f0%22 width=%22100%22 height=%22100%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 font-family=%22Arial%22 font-size=%2214%22 fill=%22%23999%22 text-anchor=%22middle%22 dy=%22.3em%22%3ENo Image%3C/text%3E%3C/svg%3E';
    }
    
    // Jika sudah full URL, gunakan langsung
    if (strpos($image_path, 'http') === 0 || strpos($image_path, 'data:') === 0) {
        return $image_path;
    }
    
    // Normalize path - remove leading/trailing slashes
    $image_path = trim($image_path, '/');
    
    // Jika path sudah berawal dari /NexusFigure, gunakan apa adanya
    if (strpos($image_path, 'NexusFigure') === 0) {
        $path = '/' . $image_path;
        $full_path = $_SERVER['DOCUMENT_ROOT'] . $path;
        if (file_exists($full_path)) {
            return $path;
        }
    }
    
    // Cek beberapa lokasi umum
    $possible_paths = [
        '/' . $image_path,                              // Direct root
        '/NexusFigure/' . $image_path,                  // Under NexusFigure
        '/NexusFigure/images/' . basename($image_path), // Images folder
        '/NexusFigure/images/uploads/' . basename($image_path),
        '/NexusFigure/uploads/' . basename($image_path),
    ];
    
    // Coba setiap path
    foreach ($possible_paths as $path) {
        $path = str_replace('//', '/', $path); // Clean double slashes
        $full_path = $_SERVER['DOCUMENT_ROOT'] . $path;
        
        if (@file_exists($full_path)) {
            error_log("[IMAGE FOUND] Using path: " . $path . " for image: " . $image_path);
            return $path;
        }
    }
    
    // Jika tidak ketemu, log tapi tetap kembalikan path yang diminta untuk debugging
    error_log("[IMAGE NOT FOUND] Could not find image: " . $image_path . " in any location");
    
    // Return the most likely path instead of fallback to avoid 404 errors
    if (strpos($image_path, 'NexusFigure') === 0) {
        return '/' . $image_path;
    }
    return '/NexusFigure/images/' . basename($image_path);
}

// ============ PERHITUNGAN SUBTOTAL ============
$subtotalItems = 0;
$itemQuantities = 0;

foreach ($orderItems as $item) {
    $quantity = $item['quantity'] ?? $item['jumlah'] ?? $item['qty'] ?? 1;
    $price = $item['price'] ?? $item['harga'] ?? $item['amount'] ?? $item['unit_price'] ?? 0;
    
    $quantity = is_numeric($quantity) ? $quantity : 1;
    $price = is_numeric($price) ? $price : 0;
    
    $subtotal = $item['subtotal'] ?? ($quantity * $price);
    $subtotal = is_numeric($subtotal) ? $subtotal : 0;
    
    $subtotalItems += $subtotal;
    $itemQuantities += $quantity;
    
    // Debug log
    error_log("Item: " . ($item['product_name'] ?? 'Unknown') . 
              ", Qty: $quantity, Price: $price, Subtotal: $subtotal");
}

// Hitung ongkos kirim
if (isset($order['total_price'])) {
    $shippingCost = $order['shipping_cost'] ?? ($order['total_price'] - $subtotalItems);
    if ($shippingCost < 0) {
        $shippingCost = 0;
        $subtotalItems = $order['total_price'];
    }
} else {
    $shippingCost = 0;
}

// ============ JANGAN UPDATE STATUS DI SINI ============
// Halaman ini hanya untuk MENAMPILKAN informasi order success
// Status akan diupdate oleh:
// 1. Callback Midtrans (payment_status: paid, order_status: pending)
// 2. Admin (order_status: processing/shipped/delivered/completed)
// 
// REMOVED: Auto-update ke completed (ini yang menyebabkan bug!)
// if (isset($order['order_status']) && $order['order_status'] !== 'completed') {
//     $updateStmt = $conn->prepare("UPDATE orders SET order_status = 'completed', payment_status = 'success', updated_at = NOW() WHERE id_order = ?");
//     $updateStmt->bind_param("i", $orderId);
//     $updateStmt->execute();
//     $updateStmt->close();
// }

$conn->close();

// Format data untuk ditampilkan
$orderStatus = $order['order_status'] ?? 'completed';
$orderDate = $order['created_at'] ?? $order['order_date'] ?? date('Y-m-d H:i:s');
$customerName = $order['full_name'] ?? $full_name;
$customerPhone = $order['phone'] ?? $_SESSION['phone'] ?? '-';
$customerEmail = $order['email'] ?? $_SESSION['email'] ?? '-';

// Debug info
error_log("=== ORDER SUCCESS FINAL ===");
error_log("Order ID: " . $orderId);
error_log("Order Number: " . $orderNumber);
error_log("Total Items Found: " . count($orderItems));
error_log("Subtotal: " . $subtotalItems);
error_log("Shipping Cost: " . $shippingCost);
error_log("Total Price: " . ($order['total_price'] ?? 0));
error_log("Item Quantities: " . $itemQuantities);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Berhasil - Nexus Figura Shop</title>
    <link rel="stylesheet" href="/NexusFigure/css/Nexus.css">
    <link rel="stylesheet" href="/NexusFigure/css/nexus-pro.css">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="/NexusFigure/Javascript/theme.js"></script>
    <style>
        /* STYLE TIDAK BERUBAH (sama seperti sebelumnya) */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            min-height: 100vh;
            padding-bottom: 40px;
        }

        .navbar {
            background: #ffffff;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .navbar-title {
            font-size: 18px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .back-btn {
            padding: 10px 20px;
            background: #a8edea;
            color: #2c3e50;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            background: #fed6e3;
            transform: translateX(-5px);
        }

        .success-badge {
            background: linear-gradient(135deg, #d4fc79, #96e6a1);
            color: #2c3e50;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .container {
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .page-header {
            text-align: center;
            margin-bottom: 50px;
        }

        .success-icon {
            font-size: 120px;
            margin-bottom: 20px;
            animation: scaleIn 0.6s ease-out;
            display: inline-block;
            color: #28a745;
        }

        @keyframes scaleIn {
            from {
                transform: scale(0);
                opacity: 0;
            }
            to {
                transform: scale(1);
                opacity: 1;
            }
        }

        .page-header h1 {
            font-size: 48px;
            color: #2c3e50;
            margin-bottom: 15px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
        }

        .page-header p {
            color: #6c757d;
            font-size: 18px;
            margin-bottom: 20px;
        }

        .order-number-highlight {
            display: inline-block;
            background: #f0fdff;
            padding: 15px 25px;
            border-radius: 10px;
            border: 2px solid #a8edea;
            font-family: 'Courier New', monospace;
            font-size: 20px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .success-message {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            border: 2px solid #28a745;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 40px;
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .success-message-icon {
            font-size: 50px;
            flex-shrink: 0;
            color: #28a745;
        }

        .success-message-content h3 {
            color: #155724;
            font-size: 20px;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .success-message-content p {
            color: #155724;
            font-size: 16px;
        }

        .info-sections {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 40px;
        }

        .info-card {
            background: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .info-card h3 {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #a8edea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
            align-items: center;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            font-size: 14px;
            color: #6c757d;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-value {
            font-size: 14px;
            color: #2c3e50;
            font-weight: 500;
            text-align: right;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .order-items-section {
            background: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 40px;
        }

        .order-items-section h3 {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #a8edea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-item {
            display: flex;
            gap: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 15px;
            align-items: center;
        }

        .order-item:last-child {
            margin-bottom: 0;
        }

        .order-item img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #e0e0e0;
        }

        .item-details {
            flex: 1;
        }

        .item-details h4 {
            font-size: 16px;
            color: #2c3e50;
            margin-bottom: 5px;
            font-weight: 600;
        }

        .item-details p {
            font-size: 14px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .item-price {
            font-size: 18px;
            font-weight: 700;
            color: #2c3e50;
            text-align: right;
            min-width: 150px;
            display: flex;
            align-items: center;
            gap: 5px;
            justify-content: flex-end;
        }

        .price-summary {
            background: linear-gradient(135deg, #f0fdff, #fff5f8);
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            font-size: 16px;
            align-items: center;
        }

        .price-row:last-child {
            border-bottom: none;
            font-size: 20px;
            font-weight: 700;
            color: #2c3e50;
            margin-top: 10px;
            padding-top: 15px;
            border-top: 2px solid #a8edea;
        }

        .price-row span:first-child {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .next-steps {
            background: #e8f5e9;
            border: 2px solid #81c784;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 40px;
        }

        .next-steps h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .next-steps ol {
            margin-left: 20px;
        }

        .next-steps li {
            color: #495057;
            margin-bottom: 12px;
            line-height: 1.8;
            font-size: 15px;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .next-steps li:before {
            content: "→";
            color: #81c784;
            font-weight: bold;
        }

        .button-group {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #a8edea, #fed6e3);
            color: #2c3e50;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(168, 237, 234, 0.4);
        }

        .btn-secondary {
            background: #f8f9fa;
            color: #495057;
        }

        .btn-secondary:hover {
            background: #e9ecef;
            transform: translateY(-2px);
        }

        .empty-order {
            text-align: center;
            padding: 40px 20px;
            background: #f8f9fa;
            border-radius: 15px;
            border: 2px dashed #dee2e6;
        }

        .empty-order-icon {
            font-size: 60px;
            color: #6c757d;
            margin-bottom: 20px;
        }

        .empty-order h4 {
            color: #495057;
            margin-bottom: 10px;
            font-size: 18px;
        }

        .empty-order p {
            color: #6c757d;
            margin-bottom: 15px;
            font-size: 14px;
        }

        .debug-info {
            background: #e9ecef;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            font-size: 12px;
            color: #495057;
            border-left: 4px solid #6c757d;
        }

        .debug-info h5 {
            margin-bottom: 10px;
            color: #495057;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .debug-info pre {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            overflow-x: auto;
            font-size: 11px;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        @media (max-width: 768px) {
            .info-sections {
                grid-template-columns: 1fr;
            }

            .order-item {
                flex-direction: column;
                text-align: center;
            }

            .item-price {
                text-align: center;
                min-width: auto;
                justify-content: center;
            }

            .info-item {
                flex-direction: column;
                gap: 5px;
            }

            .info-value {
                text-align: left;
            }

            .page-header h1 {
                font-size: 36px;
            }

            .success-icon {
                font-size: 80px;
            }

            .button-group {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }
        }

        @media print {
            .navbar, .button-group, .back-btn, .next-steps {
                display: none;
            }
            body {
                background: white;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/NexusFigure/pages/marketplace.php" class="back-btn">
            <i class="fas fa-arrow-left"></i> Ke Marketplace
        </a>
        <span class="navbar-title">
            <i class="fas fa-check-circle"></i> Order Success
        </span>
        <span class="success-badge">
            <i class="fas fa-check"></i> BERHASIL
        </span>
    </nav>

    <div class="container">
        <div class="page-header">
            <div class="success-icon"><i class="fas fa-check-circle"></i></div>
            <h1><i class="fas fa-check-circle"></i> Pesanan Anda Berhasil Dibuat!</h1>
            <p>Terima kasih telah berbelanja di Nexus Figura Shop</p>
            <div class="order-number-highlight">
                <i class="fas fa-hashtag"></i> Order #<?php echo htmlspecialchars($orderNumber); ?>
            </div>
        </div>

        <div class="success-message">
            <div class="success-message-icon"><i class="fas fa-party-horn"></i></div>
            <div class="success-message-content">
                <h3><i class="fas fa-check"></i> Pembayaran Anda Sedang Diproses!</h3>
                <p>Terima kasih! Pesanan Anda telah berhasil dibuat dan pembayaran sedang diproses. Anda akan diarahkan ke riwayat pesanan dalam beberapa saat.</p>
            </div>
        </div>

        <div class="info-sections">
            <!-- Informasi Pesanan -->
            <div class="info-card">
                <h3><i class="fas fa-box"></i> Informasi Pesanan</h3>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-calendar"></i> Tanggal Pesanan</span>
                    <span class="info-value"><?php echo date('d M Y, H:i', strtotime($orderDate)); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-info-circle"></i> Status Pesanan</span>
                    <span class="info-value">
                        <i class="fas fa-<?php echo $orderStatus === 'completed' ? 'check' : 'shipping-fast'; ?>"></i>
                        <?php echo ucfirst($orderStatus); ?>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-shopping-bag"></i> Jumlah Item</span>
                    <span class="info-value">
                        <i class="fas fa-hashtag"></i> <?php echo count($orderItems); ?> Produk (<?php echo $itemQuantities; ?> item)
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-money-bill-wave"></i> Total Pesanan</span>
                    <span class="info-value" style="color: #d4fc79; font-weight: 700;">
                        <i class="fas fa-tag"></i> Rp <?php echo number_format($order['total_price'] ?? 0, 0, ',', '.'); ?>
                    </span>
                </div>
            </div>

            <!-- Informasi Penerima -->
            <div class="info-card">
                <h3><i class="fas fa-address-card"></i> Informasi Penerima</h3>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-user"></i> Nama</span>
                    <span class="info-value"><?php echo htmlspecialchars($customerName); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-phone"></i> Nomor Telepon</span>
                    <span class="info-value"><?php echo htmlspecialchars($customerPhone); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                    <span class="info-value"><?php echo htmlspecialchars($customerEmail); ?></span>
                </div>
            </div>
        </div>

        <!-- Detail Produk -->
        <div class="order-items-section">
            <h3><i class="fas fa-bag-shopping"></i> Detail Produk yang Dipesan</h3>
            
            <?php if (!empty($orderItems)): ?>
                <?php foreach ($orderItems as $index => $item): ?>
                <?php 
                // Tentukan nama produk
                $productName = $item['product_name'] ?? $item['nama_produk'] ?? $item['description'] ?? $item['produk_nama'] ?? 'Produk #' . ($index + 1);
                
                // Tentukan gambar dengan fungsi helper
                $image = get_fixed_image_path($item['gambar'] ?? '', $item['id_produk'] ?? null);
                
                // Tentukan quantity
                $quantity = $item['quantity'] ?? $item['jumlah'] ?? $item['qty'] ?? 1;
                $quantity = is_numeric($quantity) ? $quantity : 1;
                
                // Tentukan harga
                $price = $item['price'] ?? $item['harga'] ?? $item['amount'] ?? $item['unit_price'] ?? 0;
                $price = is_numeric($price) ? $price : 0;
                
                // Tentukan subtotal
                $subtotal = $item['subtotal'] ?? ($quantity * $price);
                $subtotal = is_numeric($subtotal) ? $subtotal : 0;
                ?>
                <div class="order-item">
                    <img src="<?php echo htmlspecialchars($image); ?>" 
                         alt="<?php echo htmlspecialchars($productName); ?>"
                         onerror="this.src='/NexusFigure/assets/no-image.jpg'"
                         style="object-fit: cover;">
                    <div class="item-details">
                        <h4><?php echo htmlspecialchars($productName); ?></h4>
                        <p>
                            <i class="fas fa-hashtag"></i> <?php echo $quantity; ?>x 
                            <i class="fas fa-tag"></i> Rp <?php echo number_format($price, 0, ',', '.'); ?>
                        </p>
                        <?php if (!empty($item['id_produk'])): ?>
                        <p style="font-size: 12px; color: #888;">
                            <i class="fas fa-id-card"></i> ID Produk: <?php echo $item['id_produk']; ?>
                        </p>
                        <?php endif; ?>
                    </div>
                    <div class="item-price">
                        <i class="fas fa-money-bill-wave"></i> Rp <?php echo number_format($subtotal, 0, ',', '.'); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-order">
                    <div class="empty-order-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h4>Tidak ada item yang ditemukan untuk pesanan ini.</h4>
                    <p>Silakan cek halaman riwayat pesanan atau hubungi administrator.</p>
                    <p style="margin-top: 15px; font-size: 13px; color: #495057;">
                        <strong>Order ID:</strong> <?php echo $orderId; ?><br>
                        <strong>Order Number:</strong> <?php echo $orderNumber; ?><br>
                        <strong>Total Harga:</strong> Rp <?php echo number_format($order['total_price'] ?? 0, 0, ',', '.'); ?>
                    </p>
                    
                    <!-- Debug Information -->
                    <div class="debug-info">
                        <h5><i class="fas fa-bug"></i> Debug Information</h5>
                        <p>Struktur database:</p>
                        <pre><?php 
                        // Untuk debugging, kita buat koneksi lagi
                        $debug_conn = get_db_connection();
                        if ($debug_conn) {
                            $tables = ['orders', 'order_items', 'detail_transaksi', 'produk'];
                            foreach ($tables as $table) {
                                echo "Table: $table\n";
                                $result = $debug_conn->query("SHOW COLUMNS FROM $table");
                                if ($result) {
                                    echo "Columns found: " . $result->num_rows . "\n";
                                    if ($result->num_rows > 0) {
                                        while ($col = $result->fetch_assoc()) {
                                            echo "  - {$col['Field']} ({$col['Type']})\n";
                                        }
                                    }
                                } else {
                                    echo "  Table tidak ditemukan\n";
                                }
                                echo "\n";
                            }
                            $debug_conn->close();
                        } else {
                            echo "Failed to connect to database for debugging";
                        }
                        ?></pre>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Summary Harga -->
            <?php if (!empty($orderItems) || isset($order['total_price'])): ?>
            <div class="price-summary">
                <div class="price-row">
                    <span><i class="fas fa-shopping-bag"></i> Subtotal Produk</span>
                    <span>Rp <?php echo number_format($subtotalItems, 0, ',', '.'); ?></span>
                </div>
                <div class="price-row">
                    <span><i class="fas fa-shipping-fast"></i> Ongkos Kirim</span>
                    <span>Rp <?php echo number_format($shippingCost, 0, ',', '.'); ?></span>
                </div>
                <div class="price-row">
                    <span><i class="fas fa-calculator"></i> Total Pembayaran</span>
                    <span>Rp <?php echo number_format($order['total_price'] ?? ($subtotalItems + $shippingCost), 0, ',', '.'); ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Informasi Penting -->
        <div class="next-steps">
            <h3><i class="fas fa-list-alt"></i> Apa yang Terjadi Selanjutnya:</h3>
            <ol>
                <li><i class="fas fa-credit-card"></i> <strong>Pembayaran Diproses</strong> - Sistem kami sedang memproses pembayaran Anda melalui Midtrans</li>
                <li><i class="fas fa-check-circle"></i> <strong>Konfirmasi Otomatis</strong> - Status pesanan akan diperbarui secara otomatis setelah pembayaran dikonfirmasi</li>
                <li><i class="fas fa-cogs"></i> <strong>Pesanan Diproses</strong> - Setelah pembayaran diterima, pesanan akan segera diproses</li>
                <li><i class="fas fa-truck"></i> <strong>Pengiriman</strong> - Produk akan dikemas dan dikirim ke alamat Anda dengan cepat</li>
                <li><i class="fas fa-map-marker-alt"></i> <strong>Lacak Pesanan</strong> - Anda dapat melacak status pesanan di halaman "Riwayat Pesanan"</li>
            </ol>
        </div>

        <div class="button-group">
            <a href="/NexusFigure/pages/purchase-history.php" class="btn btn-primary">
                <i class="fas fa-history"></i> Lihat Riwayat Pesanan
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="btn btn-secondary">
                <i class="fas fa-shopping-cart"></i> Belanja Lagi
            </a>
            <button class="btn btn-secondary" onclick="window.print()">
                <i class="fas fa-print"></i> Cetak
            </button>
        </div>
    </div>
</body>
</html>