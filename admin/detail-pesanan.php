<?php
session_start();

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

include '../db.php';

// Cek apakah user adalah admin/penjual
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

// **HANDLE STATUS UPDATE - DENGAN PRG PATTERN**
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $orderId = intval($_POST['order_id']);
    $newStatus = $_POST['status'];
    
    $conn = get_db_connection();
    
    if ($conn) {
        // Update status berdasarkan struktur tabel orders yang ada
        $updateQuery = "UPDATE orders SET order_status = ? WHERE id_order = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param("si", $newStatus, $orderId);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Status pesanan berhasil diupdate menjadi: " . ucfirst($newStatus);
            
            // Update updated_at timestamp
            $timestampQuery = "UPDATE orders SET updated_at = NOW() WHERE id_order = ?";
            $tsStmt = $conn->prepare($timestampQuery);
            $tsStmt->bind_param("i", $orderId);
            $tsStmt->execute();
            $tsStmt->close();
        } else {
            $_SESSION['error_message'] = "Gagal mengupdate status pesanan!";
        }
        $stmt->close();
        $conn->close();
        
        // ✅ PRG PATTERN: Redirect dengan 303 untuk mencegah POST resubmission
        header("Location: detail-pesanan.php?id=" . $orderId, true, 303);
        exit;
    } else {
        $_SESSION['error_message'] = "Koneksi database gagal!";
        header("Location: detail-pesanan.php?id=" . $orderId, true, 303);
        exit;
    }
}

// Cek parameter id pesanan
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: kelola-pesanan.php");
    exit;
}

$order_id = intval($_GET['id']);

// Ambil data pesanan
$order = null;
$customer = null;
$orderProducts = [];

$conn = get_db_connection();
if ($conn) {
    // Ambil data pesanan utama dari tabel orders
    $order_sql = "SELECT * FROM orders WHERE id_order = ?";
    $order_stmt = $conn->prepare($order_sql);
    
    if ($order_stmt) {
        $order_stmt->bind_param("i", $order_id);
        $order_stmt->execute();
        $order_result = $order_stmt->get_result();
        
        if ($order_result->num_rows === 1) {
            $order = $order_result->fetch_assoc();
            
            // Format data pesanan
            $order['created_at_formatted'] = date('d F Y H:i', strtotime($order['created_at'] ?? ''));
            $order['total_harga_formatted'] = 'Rp ' . number_format($order['total_price'] ?? 0, 0, ',', '.');
            
            // Status formatting
            switch(strtolower($order['order_status'] ?? '')) {
                case 'pending':
                    $order['status_color'] = 'warning';
                    $order['status_text'] = 'Menunggu Pembayaran';
                    $order['status_badge'] = '<span class="badge badge-warning">Menunggu</span>';
                    break;
                case 'processing':
                    $order['status_color'] = 'info';
                    $order['status_text'] = 'Sedang Diproses';
                    $order['status_badge'] = '<span class="badge badge-info">Diproses</span>';
                    break;
                case 'shipped':
                    $order['status_color'] = 'primary';
                    $order['status_text'] = 'Sedang Dikirim';
                    $order['status_badge'] = '<span class="badge badge-primary">Dikirim</span>';
                    break;
                case 'delivered':
                    $order['status_color'] = 'success';
                    $order['status_text'] = 'Pesanan Selesai';
                    $order['status_badge'] = '<span class="badge badge-success">Selesai</span>';
                    break;
                case 'cancelled':
                    $order['status_color'] = 'danger';
                    $order['status_text'] = 'Pesanan Dibatalkan';
                    $order['status_badge'] = '<span class="badge badge-danger">Dibatalkan</span>';
                    break;
                default:
                    $order['status_color'] = 'secondary';
                    $order['status_text'] = $order['order_status'] ?? 'Unknown';
                    $order['status_badge'] = '<span class="badge badge-secondary">' . ($order['order_status'] ?? 'Unknown') . '</span>';
            }
            
            // Ambil data customer
            $customer_id = $order['id_account'] ?? null;
            if ($customer_id) {
                $customer_sql = "SELECT * FROM account WHERE id_account = ?";
                $customer_stmt = $conn->prepare($customer_sql);
                if ($customer_stmt) {
                    $customer_stmt->bind_param("i", $customer_id);
                    $customer_stmt->execute();
                    $customer_result = $customer_stmt->get_result();
                    if ($customer_result->num_rows === 1) {
                        $customer = $customer_result->fetch_assoc();
                    }
                    $customer_stmt->close();
                }
            }
            
            // Ambil data produk dari order_items table (cart checkout dengan multiple items)
            // atau fallback ke orders.id_produk (single product direct buy)
            
            // First, try to get items from order_items table
            $items_stmt = $conn->prepare("
                SELECT oi.id_produk, oi.quantity, oi.unit_price, oi.subtotal, 
                       oi.product_name, p.gambar, p.nama_produk, p.harga as harga_produk
                FROM order_items oi 
                LEFT JOIN produk p ON oi.id_produk = p.id_produk 
                WHERE oi.id_order = ?
            ");
            
            if ($items_stmt) {
                $items_stmt->bind_param("i", $order_id);
                $items_stmt->execute();
                $items_result = $items_stmt->get_result();
                
                if ($items_result && $items_result->num_rows > 0) {
                    while ($item_row = $items_result->fetch_assoc()) {
                        // Pastikan field yang diperlukan ada
                        $item_row['nama_produk'] = $item_row['nama_produk'] ?? $item_row['product_name'] ?? 'Produk tidak diketahui';
                        $item_row['harga'] = $item_row['unit_price'] ?? $item_row['harga_produk'] ?? 0;
                        $item_row['gambar'] = $item_row['gambar'] ?? '/NexusFigure/assets/no-image.jpg';
                        $item_row['quantity'] = $item_row['quantity'] ?? 1;
                        $item_row['subtotal'] = $item_row['subtotal'] ?? ($item_row['quantity'] * $item_row['harga']);
                        
                        $orderProducts[] = $item_row;
                    }
                }
                $items_stmt->close();
            }
            
            // Fallback: If no items in order_items, use single product from orders table
            if (empty($orderProducts) && !empty($order['id_produk'])) {
                $product_sql = "SELECT * FROM produk WHERE id_produk = ?";
                $product_stmt = $conn->prepare($product_sql);
                if ($product_stmt) {
                    $product_stmt->bind_param("i", $order['id_produk']);
                    $product_stmt->execute();
                    $product_result = $product_stmt->get_result();
                    if ($product_result->num_rows === 1) {
                        $product = $product_result->fetch_assoc();
                        // Convert to format matching order_items
                        $orderProducts[] = [
                            'id_produk' => $product['id_produk'],
                            'nama_produk' => $product['nama_produk'],
                            'gambar' => $product['gambar'] ?? '/NexusFigure/assets/no-image.jpg',
                            'harga' => $product['harga'],
                            'quantity' => 1,
                            'price' => $product['harga'],
                            'subtotal' => $product['harga']
                        ];
                    }
                    $product_stmt->close();
                }
            }
            
            // Final fallback: If still no products, create a dummy entry
            if (empty($orderProducts)) {
                $orderProducts[] = [
                    'id_produk' => $order['id_produk'] ?? 'N/A',
                    'nama_produk' => 'Produk tidak ditemukan',
                    'gambar' => '/NexusFigure/assets/no-image.jpg',
                    'harga' => $order['total_price'] ?? 0,
                    'quantity' => 1,
                    'subtotal' => $order['total_price'] ?? 0
                ];
            }
            
        } else {
            header("Location: kelola-pesanan.php");
            exit;
        }
        $order_stmt->close();
    }
    
    $conn->close();
} else {
    die("Koneksi database gagal.");
}

// Pastikan order ditemukan sebelum render HTML
if (!$order) {
    header("Location: kelola-pesanan.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan #<?php echo $order_id; ?> - Nexus Figura Shop</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            font-weight: 600;
            animation: slideIn 0.3s ease;
            position: relative;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #4caf50;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #f44336;
        }

        .alert-close {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
        }

        .alert-close:hover {
            opacity: 1;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e0e0e0;
        }

        .header-left h1 {
            font-size: 28px;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .header-left p {
            color: #666;
            font-size: 14px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            padding: 10px 20px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.3);
        }

        /* Order Info */
        .order-info-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .order-header h2 {
            font-size: 22px;
            color: #3e220f;
        }

        .order-id-display {
            font-size: 18px;
            font-weight: 700;
            color: #3e220f;
            background: #f8f9fa;
            padding: 8px 16px;
            border-radius: 8px;
        }

        .order-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .meta-item {
            display: flex;
            flex-direction: column;
        }

        .meta-label {
            font-size: 12px;
            color: #888;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .meta-value {
            font-weight: 600;
            color: #333;
            font-size: 16px;
        }

        /* Customer Info */
        .customer-info-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .customer-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .customer-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            font-weight: bold;
        }

        .customer-details h3 {
            font-size: 18px;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .customer-details p {
            color: #666;
            font-size: 14px;
        }

        .customer-contact {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .contact-item {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .contact-icon {
            width: 36px;
            height: 36px;
            background: #f5f5f5;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #bb773cff;
        }

        .contact-content h4 {
            font-size: 12px;
            color: #888;
            margin-bottom: 2px;
        }

        .contact-content p {
            font-size: 14px;
            color: #333;
            font-weight: 500;
        }

        /* Order Items */
        .order-items-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .section-header h2 {
            font-size: 20px;
            color: #3e220f;
        }

        .product-info {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 12px;
            margin-bottom: 15px;
        }

        .product-info:last-child {
            margin-bottom: 0;
        }

        .product-image {
            width: 100px;
            height: 100px;
            background: #f5f5f5;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-details {
            flex: 1;
        }

        .product-name {
            font-size: 18px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 8px;
        }

        .product-price {
            font-size: 16px;
            color: #bb773cff;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .product-sku {
            font-size: 14px;
            color: #666;
            margin-bottom: 8px;
        }

        /* Order Summary */
        .order-summary {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-top: 20px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
        }

        .summary-row:last-child {
            border-bottom: none;
            font-weight: 700;
            font-size: 18px;
            color: #3e220f;
        }

        .summary-label {
            color: #666;
        }

        .summary-value {
            font-weight: 600;
            color: #333;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            min-width: 80px;
        }

        .badge-warning {
            background: #fff3e0;
            color: #f57c00;
        }

        .badge-info {
            background: #e3f2fd;
            color: #1976d2;
        }

        .badge-primary {
            background: #e8eaf6;
            color: #3949ab;
        }

        .badge-success {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .badge-danger {
            background: #ffebee;
            color: #c62828;
        }

        .badge-secondary {
            background: #f5f5f5;
            color: #757575;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 30px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
        }

        .btn-print {
            background: #e3f2fd;
            color: #1976d2;
        }

        .btn-print:hover {
            background: #bbdefb;
        }

        .btn-update {
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            color: white;
        }

        .btn-update:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.3);
        }

        .btn-cancel {
            background: #ffebee;
            color: #c62828;
        }

        .btn-cancel:hover {
            background: #ffcdd2;
        }

        /* Status Timeline */
        .status-timeline {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .timeline {
            position: relative;
            padding: 20px 0;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e0e0e0;
        }

        .timeline-item {
            display: flex;
            align-items: flex-start;
            margin-bottom: 20px;
            position: relative;
        }

        .timeline-dot {
            width: 12px;
            height: 12px;
            background: #ddd;
            border-radius: 50%;
            margin-right: 15px;
            position: relative;
            z-index: 1;
            margin-top: 5px;
        }

        .timeline-dot.active {
            background: #4caf50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.2);
        }

        .timeline-content {
            flex: 1;
        }

        .timeline-content h4 {
            font-size: 14px;
            color: #333;
            margin-bottom: 5px;
        }

        .timeline-content p {
            font-size: 12px;
            color: #888;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #888;
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #ddd;
        }

        .empty-state h3 {
            font-size: 18px;
            margin-bottom: 10px;
            color: #666;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .order-meta {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .product-info {
                flex-direction: column;
                text-align: center;
            }
            
            .product-image {
                width: 120px;
                height: 120px;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 15px;
            }
            
            .order-info-card, .customer-info-card, .order-items-card, .status-timeline {
                padding: 20px;
            }
            
            .product-name {
                font-size: 16px;
            }
            
            .product-price {
                font-size: 14px;
            }
        }

        /* Status Dialog */
        .status-dialog-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .status-dialog {
            background: white;
            padding: 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Alert Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
            <button class="alert-close" onclick="this.parentElement.style.display='none'">&times;</button>
        </div>
        <?php 
            unset($_SESSION['success_message']);
        endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message']; ?>
            <button class="alert-close" onclick="this.parentElement.style.display='none'">&times;</button>
        </div>
        <?php 
            unset($_SESSION['error_message']);
        endif; ?>

        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <h1><i class="fas fa-file-invoice"></i> Detail Pesanan</h1>
                <p>Kelola dan pantau detail pesanan pelanggan</p>
            </div>
            <a href="javascript:history.back()" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>

        <!-- Order Information -->
        <div class="order-info-card">
            <div class="order-header">
                <h2><i class="fas fa-info-circle"></i> Informasi Pesanan</h2>
                <div class="order-id-display">#<?php echo str_pad($order_id, 4, '0', STR_PAD_LEFT); ?></div>
            </div>
            
            <div class="order-meta">
                <div class="meta-item">
                    <span class="meta-label"><i class="fas fa-calendar"></i> Tanggal Pesanan</span>
                    <span class="meta-value"><?php echo $order['created_at_formatted']; ?></span>
                </div>
                
                <div class="meta-item">
                    <span class="meta-label"><i class="fas fa-tag"></i> Status Pesanan</span>
                    <div class="meta-value">
                        <?php echo $order['status_badge']; ?>
                        <span style="margin-left: 10px;"><?php echo $order['status_text']; ?></span>
                    </div>
                </div>
                
                <div class="meta-item">
                    <span class="meta-label"><i class="fas fa-money-bill-wave"></i> Total Pembayaran</span>
                    <span class="meta-value" style="color: #bb773cff; font-size: 20px;">
                        <?php echo $order['total_harga_formatted']; ?>
                    </span>
                </div>
                
                <?php if (isset($order['payment_method']) && !empty($order['payment_method'])): ?>
                <div class="meta-item">
                    <span class="meta-label"><i class="fas fa-credit-card"></i> Metode Pembayaran</span>
                    <span class="meta-value"><?php echo htmlspecialchars($order['payment_method']); ?></span>
                </div>
                <?php endif; ?>
                
                <?php if (isset($order['payment_status']) && !empty($order['payment_status'])): ?>
                <div class="meta-item">
                    <span class="meta-label"><i class="fas fa-credit-card"></i> Status Pembayaran</span>
                    <span class="meta-value"><?php echo htmlspecialchars($order['payment_status']); ?></span>
                </div>
                <?php endif; ?>
                
                <?php if (isset($order['notes']) && !empty($order['notes'])): ?>
                <div class="meta-item" style="grid-column: 1 / -1;">
                    <span class="meta-label"><i class="fas fa-sticky-note"></i> Catatan</span>
                    <span class="meta-value"><?php echo htmlspecialchars($order['notes']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Customer Information -->
        <?php if ($customer): ?>
        <div class="customer-info-card">
            <div class="customer-header">
                <div class="customer-avatar">
                    <?php 
                    $customer_name = $customer['username'] ?? $customer['nama'] ?? $customer['full_name'] ?? 'CU';
                    echo strtoupper(substr($customer_name, 0, 2)); 
                    ?>
                </div>
                <div class="customer-details">
                    <h3><i class="fas fa-user"></i> <?php echo htmlspecialchars($customer_name); ?></h3>
                    <p>ID Pelanggan: <?php echo $customer['id_account']; ?></p>
                </div>
            </div>
            
            <div class="customer-contact">
                <div class="contact-item">
                    <div class="contact-icon"><i class="fas fa-envelope"></i></div>
                    <div class="contact-content">
                        <h4>Email</h4>
                        <p><?php echo htmlspecialchars($customer['email'] ?? '-'); ?></p>
                    </div>
                </div>
                
                <div class="contact-item">
                    <div class="contact-icon"><i class="fas fa-phone"></i></div>
                    <div class="contact-content">
                        <h4>Telepon</h4>
                        <p><?php echo htmlspecialchars($customer['phone'] ?? $customer['no_hp'] ?? '-'); ?></p>
                    </div>
                </div>
                
                <?php if (!empty($order['address'])): ?>
                <div class="contact-item">
                    <div class="contact-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <div class="contact-content">
                        <h4>Alamat Pengiriman</h4>
                        <p><?php echo htmlspecialchars($order['address']); ?></p>
                        <?php if (!empty($order['city'])): ?>
                        <p style="font-size: 12px; color: #666;">
                            <?php echo htmlspecialchars($order['city']); ?>, 
                            <?php echo htmlspecialchars($order['province'] ?? ''); ?> 
                            <?php echo htmlspecialchars($order['postal_code'] ?? ''); ?>
                        </p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Order Items -->
        <div class="order-items-card">
            <div class="section-header">
                <h2><i class="fas fa-shopping-bag"></i> Item Pesanan</h2>
                <span><?php echo count($orderProducts); ?> item<?php echo count($orderProducts) > 1 ? 's' : ''; ?></span>
            </div>
            
            <?php if (!empty($orderProducts)): ?>
                <?php foreach ($orderProducts as $item): ?>
                <div class="product-info">
                    <div class="product-image">
                        <?php
                        $imagePath = $item['gambar'] ?? '/NexusFigure/assets/no-image.jpg';
                        // Perbaiki path gambar jika diperlukan
                        if (strpos($imagePath, '/NexusFigure/') === false && strpos($imagePath, 'http') === false) {
                            if (file_exists('/NexusFigure/uploads/' . $imagePath)) {
                                $imagePath = '/NexusFigure/uploads/' . $imagePath;
                            } elseif (file_exists('../uploads/' . $imagePath)) {
                                $imagePath = '../uploads/' . $imagePath;
                            }
                        }
                        ?>
                        <img src="<?php echo htmlspecialchars($imagePath); ?>"
                             alt="<?php echo htmlspecialchars($item['nama_produk'] ?? 'Produk'); ?>"
                             onerror="this.src='/NexusFigure/assets/no-image.jpg'">
                    </div>
                    <div class="product-details">
                        <div class="product-name">
                            <?php echo htmlspecialchars($item['nama_produk']); ?>
                        </div>
                        <?php if (!empty($item['id_produk'])): ?>
                        <div class="product-sku">
                            ID Produk: <?php echo htmlspecialchars($item['id_produk']); ?>
                        </div>
                        <?php endif; ?>
                        <div class="product-price">
                            <strong>Rp <?php echo number_format($item['harga'] ?? 0, 0, ',', '.'); ?></strong> 
                            <span style="margin-left: 10px; color: #666;">x <?php echo $item['quantity'] ?? 1; ?> unit</span>
                            <span style="margin-left: 15px; color: #3e220f; font-weight: 700;">
                                = Rp <?php echo number_format($item['subtotal'] ?? 0, 0, ',', '.'); ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>Tidak ada item pesanan</h3>
                    <p>Pesanan ini tidak memiliki item atau data item tidak ditemukan dalam database</p>
                </div>
            <?php endif; ?>
            
            <!-- Order Summary -->
            <div class="order-summary">
                <?php
                // Hitung subtotal dari semua item
                $subtotal = 0;
                foreach ($orderProducts as $item) {
                    $subtotal += $item['subtotal'] ?? 0;
                }
                ?>
                <div class="summary-row">
                    <span class="summary-label">Subtotal Produk</span>
                    <span class="summary-value">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                </div>
                <?php if (isset($order['ongkir']) && $order['ongkir'] > 0): ?>
                <div class="summary-row">
                    <span class="summary-label">Ongkos Kirim</span>
                    <span class="summary-value">Rp <?php echo number_format($order['ongkir'], 0, ',', '.'); ?></span>
                </div>
                <?php endif; ?>
                <?php if (isset($order['diskon']) && $order['diskon'] > 0): ?>
                <div class="summary-row">
                    <span class="summary-label">Diskon</span>
                    <span class="summary-value">- Rp <?php echo number_format($order['diskon'], 0, ',', '.'); ?></span>
                </div>
                <?php endif; ?>
                <div class="summary-row">
                    <span class="summary-label">Total Pembayaran</span>
                    <span class="summary-value" style="color: #bb773cff; font-size: 18px;">
                        <?php echo $order['total_harga_formatted']; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Status Timeline -->
        <div class="status-timeline">
            <div class="section-header">
                <h2><i class="fas fa-stream"></i> Status Pesanan</h2>
            </div>
            
            <div class="timeline">
                <?php
                $status_timeline = [
                    ['status' => 'paid', 'label' => 'Pesanan Dibayar', 'desc' => 'Pesanan telah dibayar'],
                    ['status' => 'processing', 'label' => 'Pesanan Diproses', 'desc' => 'Pesanan sedang disiapkan'],
                    ['status' => 'shipped', 'label' => 'Pesanan Dikirim', 'desc' => 'Pesanan dalam pengiriman'],
                    ['status' => 'delivered', 'label' => 'Pesanan Selesai', 'desc' => 'Pesanan telah sampai']
                ];
                
                $current_status = strtolower($order['order_status'] ?? '');
                
                foreach ($status_timeline as $timeline_item):
                    $is_active = false;
                    if ($current_status === 'cancelled') {
                        $is_active = $timeline_item['status'] === 'paid';
                    } else {
                        $status_order = ['paid', 'processing', 'shipped', 'delivered'];
                        $current_index = array_search($current_status, $status_order);
                        $item_index = array_search($timeline_item['status'], $status_order);
                        
                        $is_active = $item_index !== false && $item_index <= $current_index;
                    }
                ?>
                <div class="timeline-item">
                    <div class="timeline-dot <?php echo $is_active ? 'active' : ''; ?>"></div>
                    <div class="timeline-content">
                        <h4><?php echo $timeline_item['label']; ?></h4>
                        <p><?php echo $timeline_item['desc']; ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
                
                <?php if ($current_status === 'cancelled'): ?>
                <div class="timeline-item">
                    <div class="timeline-dot active" style="background: #c62828;"></div>
                    <div class="timeline-content">
                        <h4>Pesanan Dibatalkan</h4>
                        <p>Pesanan telah dibatalkan</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <button class="btn btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Cetak Invoice
            </button>
            
            <button class="btn btn-update" onclick="showStatusDialog()">
                <i class="fas fa-sync-alt"></i> Update Status
            </button>
            
            <?php if ($current_status !== 'cancelled' && $current_status !== 'delivered'): ?>
            <button class="btn btn-cancel" onclick="cancelOrder()">
                <i class="fas fa-times"></i> Batalkan Pesanan
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Dialog -->
    <div class="status-dialog-overlay" id="statusDialog">
        <div class="status-dialog">
            <h2 style="margin-bottom: 20px; color: #3e220f;"><i class="fas fa-sync-alt"></i> Update Status Pesanan</h2>
            <form id="statusForm" method="POST">
                <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                <input type="hidden" name="update_status" value="1">
                
                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; color: #666;"><i class="fas fa-tag"></i> Pilih Status:</label>
                    <select name="status" style="width: 100%; padding: 12px; border: 2px solid #f0f0f0; border-radius: 8px; font-size: 16px;">
                        <option value="paid" <?php echo $current_status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                        <option value="processing" <?php echo $current_status === 'processing' ? 'selected' : ''; ?>>Diproses</option>
                        <option value="shipped" <?php echo $current_status === 'shipped' ? 'selected' : ''; ?>>Dikirim</option>
                        <option value="delivered" <?php echo $current_status === 'delivered' ? 'selected' : ''; ?>>Selesai</option>
                        <option value="cancelled" <?php echo $current_status === 'cancelled' ? 'selected' : ''; ?>>Dibatalkan</option>
                    </select>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button type="submit" style="flex: 1; padding: 12px; background: linear-gradient(135deg, #bb773cff, #8d6749ff); color: white; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
                        <i class="fas fa-check"></i> Update
                    </button>
                    <button type="button" onclick="hideStatusDialog()" style="flex: 1; padding: 12px; background: #f5f5f5; color: #333; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">
                        <i class="fas fa-times"></i> Batal
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showStatusDialog() {
            document.getElementById('statusDialog').style.display = 'flex';
        }
        
        function hideStatusDialog() {
            document.getElementById('statusDialog').style.display = 'none';
        }
        
        function cancelOrder() {
            if (confirm('Batalkan pesanan ini? Tindakan ini tidak dapat dibatalkan!')) {
                // Set form status ke cancelled dan submit
                const form = document.getElementById('statusForm');
                form.querySelector('select[name="status"]').value = 'cancelled';
                form.submit();
            }
        }
        
        // Auto-hide alert setelah 5 detik
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => {
                    if (alert.parentNode) {
                        alert.parentNode.removeChild(alert);
                    }
                }, 500);
            });
        }, 5000);
        
        // Close dialog when clicking outside
        document.getElementById('statusDialog').addEventListener('click', function(e) {
            if (e.target === this) {
                hideStatusDialog();
            }
        });
        
        // Print styles
        const style = document.createElement('style');
        style.innerHTML = `
            @media print {
                .header, .back-btn, .action-buttons, .alert, .btn-update, .btn-cancel {
                    display: none !important;
                }
                .container {
                    padding: 0;
                }
                body {
                    background: white;
                }
                .order-info-card, .customer-info-card, .order-items-card, .status-timeline {
                    box-shadow: none !important;
                    border: 1px solid #ddd !important;
                }
            }
        `;
        document.head.appendChild(style);
        
        // Handle image loading errors
        document.addEventListener('DOMContentLoaded', function() {
            const images = document.querySelectorAll('.product-image img');
            images.forEach(img => {
                img.addEventListener('error', function() {
                    this.src = '/NexusFigure/assets/no-image.jpg';
                });
            });
        });
    </script>
</body>
</html>