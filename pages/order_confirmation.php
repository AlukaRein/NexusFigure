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

// Get order number from URL
$orderNumber = isset($_GET['order_number']) ? $_GET['order_number'] : '';

if (empty($orderNumber)) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

$conn = get_db_connection();

// Get order details
$stmt = $conn->prepare("
    SELECT * FROM orders 
    WHERE order_number = ? AND id_account = ?
");
$stmt->bind_param("si", $orderNumber, $userId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

// Get order items
$stmt = $conn->prepare("
    SELECT oi.* FROM order_items oi
    JOIN orders o ON oi.id_order = o.id_orders
    WHERE o.id_orders = ? AND o.id_account = ?
");
$stmt->bind_param("ii", $order['id_orders'], $userId);
$stmt->execute();
$orderItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
// Get order items (handle different possible column names)
$orderItems = [];

// Determine possible order id from fetched order row
$orderId = $order['id_orders'] ?? $order['id_order'] ?? $order['id'] ?? null;

if ($orderId !== null) {
    // Most order_items tables reference the orders PK as id_order
    $stmt = $conn->prepare("SELECT oi.* FROM order_items oi WHERE oi.id_order = ?");
    $stmt->bind_param("i", $orderId);
} else {
    // Fallback: join via orders table using order_number and account
    $stmt = $conn->prepare("SELECT oi.* FROM order_items oi JOIN orders o ON oi.id_order = o.id_order WHERE o.order_number = ? AND o.id_account = ?");
    $stmt->bind_param("si", $orderNumber, $userId);
}

$stmt->execute();
$orderItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$conn->close();

// Determine status and messages
$isPaid = ($order['payment_status'] === 'paid');
$isPending = ($order['payment_status'] === 'waiting_payment' || $order['payment_status'] === 'pending');
$isFailed = in_array($order['payment_status'], ['failed', 'expired', 'cancelled']);

// Calculate shipping (from total - subtotal)
$subtotalItems = 0;
foreach ($orderItems as $item) {
    $subtotalItems += $item['subtotal'];
}
$shippingCost = $order['total_price'] - $subtotalItems;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - Nexus Figura Shop</title>
    <link rel="stylesheet" href="/NexusFigure/css/Nexus.css">
    <link rel="stylesheet" href="/NexusFigure/css/nexus-pro.css">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="/NexusFigure/Theme/theme.js"></script>
    <style>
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

        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-badge.success {
            background: linear-gradient(135deg, #d4fc79, #96e6a1);
            color: #2c3e50;
        }

        .status-badge.pending {
            background: linear-gradient(135deg, #fed6e3, #ff9a9e);
            color: #2c3e50;
        }

        .status-badge.failed {
            background: linear-gradient(135deg, #ff6b6b, #ee5a6f);
            color: white;
        }

        .container {
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .status-icon {
            font-size: 80px;
            margin-bottom: 20px;
            animation: scaleIn 0.5s ease-out;
        }

        @keyframes scaleIn {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }

        .page-header h1 {
            font-size: 36px;
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .page-header p {
            color: #6c757d;
            font-size: 16px;
        }

        .confirmation-wrapper {
            display: grid;
            grid-template-columns: 1fr;
            gap: 30px;
        }

        .info-card {
            background: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .info-card h3 {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #a8edea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .info-label {
            font-size: 12px;
            color: #6c757d;
            font-weight: 600;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-value {
            font-size: 16px;
            color: #2c3e50;
            font-weight: 500;
        }

        .order-items {
            margin-top: 20px;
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

        .order-item img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 8px;
        }

        .item-details {
            flex: 1;
        }

        .item-details h4 {
            font-size: 16px;
            color: #2c3e50;
            margin-bottom: 5px;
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
            display: flex;
            align-items: center;
            gap: 5px;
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
            align-items: center;
        }

        .price-row span:first-child {
            font-size: 14px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 8px;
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

        .payment-info {
            background: #2c3e50;
            color: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
        }

        .payment-code {
            font-size: 32px;
            font-weight: 700;
            letter-spacing: 3px;
            margin: 15px 0;
            padding: 15px;
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
        }

        .payment-instructions {
            background: #fff9e6;
            border-left: 4px solid #ffc107;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .payment-instructions h4 {
            color: #2c3e50;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .payment-instructions ol {
            margin-left: 20px;
        }

        .payment-instructions li {
            color: #495057;
            margin-bottom: 10px;
            line-height: 1.6;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .payment-instructions li:before {
            content: "•";
            color: #ffc107;
            font-weight: bold;
            font-size: 18px;
        }

        .button-group {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            justify-content: center;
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
        }

        .btn-success {
            background: linear-gradient(135deg, #d4fc79, #96e6a1);
            color: #2c3e50;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(150, 230, 161, 0.4);
        }

        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .alert-success {
            background: #d4edda;
            border-left: 4px solid #28a745;
            color: #155724;
        }

        .alert-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            color: #856404;
        }

        .alert-icon {
            font-size: 24px;
        }

        @media (max-width: 768px) {
            .info-grid {
                grid-template-columns: 1fr;
            }

            .order-item {
                flex-direction: column;
                text-align: center;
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
            .navbar, .button-group, .back-btn {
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
        <span class="status-badge <?php echo $isPaid ? 'success' : ($isPending ? 'pending' : 'failed'); ?>">
            <?php 
            if ($isPaid): ?>
                <i class="fas fa-check-circle"></i> LUNAS
            <?php elseif ($isPending): ?>
                <i class="fas fa-clock"></i> MENUNGGU
            <?php else: ?>
                <i class="fas fa-times-circle"></i> GAGAL
            <?php endif; ?>
        </span>
    </nav>

    <div class="container">
        <div class="page-header">
            <div class="status-icon">
                <?php 
                if ($isPaid) echo '<i class="fas fa-check-circle"></i>';
                else if ($isPending) echo '<i class="fas fa-clock"></i>';
                else echo '<i class="fas fa-times-circle"></i>';
                ?>
            </div>
            <h1>
                <?php 
                if ($isPaid): ?>
                    <i class="fas fa-check-circle"></i> Pembayaran Berhasil!
                <?php elseif ($isPending): ?>
                    <i class="fas fa-clock"></i> Menunggu Pembayaran
                <?php else: ?>
                    <i class="fas fa-times-circle"></i> Pembayaran Gagal
                <?php endif; ?>
            </h1>
            <p><i class="fas fa-hashtag"></i> Order Number: <strong><?php echo htmlspecialchars($orderNumber); ?></strong></p>
        </div>

        <?php if ($isPaid): ?>
        <div class="alert alert-success">
            <span class="alert-icon"><i class="fas fa-party-horn"></i></span>
            <div>
                <strong><i class="fas fa-check"></i> Terima kasih atas pembelian Anda!</strong><br>
                Pesanan Anda sedang diproses dan akan segera dikirim.
            </div>
        </div>
        <?php elseif ($isPending): ?>
        <div class="alert alert-warning">
            <span class="alert-icon"><i class="fas fa-clock"></i></span>
            <div>
                <strong><i class="fas fa-exclamation-triangle"></i> Segera selesaikan pembayaran Anda!</strong><br>
                Pesanan akan dibatalkan otomatis jika pembayaran tidak diselesaikan dalam 24 jam.
            </div>
        </div>
        <?php endif; ?>

        <div class="confirmation-wrapper">
            <!-- Informasi Pesanan -->
            <div class="info-card">
                <h3><i class="fas fa-box"></i> Informasi Pesanan</h3>
                
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-hashtag"></i> Order Number</span>
                        <span class="info-value"><?php echo htmlspecialchars($order['order_number']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar"></i> Tanggal Pesanan</span>
                        <span class="info-value"><?php echo date('d M Y, H:i', strtotime($order['order_date'])); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-credit-card"></i> Status Pembayaran</span>
                        <span class="info-value" style="color: <?php echo $isPaid ? '#28a745' : ($isPending ? '#ffc107' : '#dc3545'); ?>">
                            <?php 
                            if ($isPaid): ?>
                                <i class="fas fa-check-circle"></i> LUNAS
                            <?php elseif ($isPending): ?>
                                <i class="fas fa-clock"></i> MENUNGGU PEMBAYARAN
                            <?php else: ?>
                                <i class="fas fa-times-circle"></i> <?php echo strtoupper($order['payment_status']); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-truck"></i> Status Pesanan</span>
                        <span class="info-value">
                            <i class="fas fa-<?php echo $order['order_status'] === 'completed' ? 'check' : 'shipping-fast'; ?>"></i>
                            <?php echo strtoupper($order['order_status']); ?>
                        </span>
                    </div>
                </div>

                <div class="order-items">
                    <h4 style="margin-bottom: 15px; color: #2c3e50; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-shopping-bag"></i> Item Pesanan
                    </h4>
                    <?php foreach ($orderItems as $item): ?>
                    <div class="order-item">
                        <img src="<?php echo htmlspecialchars($item['gambar'] ?? '/NexusFigure/assets/no-image.jpg'); ?>" 
                             alt="<?php echo htmlspecialchars($item['product_name']); ?>">
                        <div class="item-details">
                            <h4><?php echo htmlspecialchars($item['product_name']); ?></h4>
                            <p>
                                <i class="fas fa-hashtag"></i> <?php echo $item['quantity']; ?>x 
                                <i class="fas fa-tag"></i> Rp <?php echo number_format($item['unit_price'], 0, ',', '.'); ?>
                            </p>
                        </div>
                        <div class="item-price">
                            <i class="fas fa-money-bill-wave"></i> Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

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
                        <span>Rp <?php echo number_format($order['total_price'], 0, ',', '.'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Informasi Pengiriman -->
            <div class="info-card">
                <h3><i class="fas fa-truck"></i> Informasi Pengiriman</h3>
                
                <div class="info-item" style="margin-bottom: 15px;">
                    <span class="info-label"><i class="fas fa-user"></i> Nama Penerima</span>
                    <span class="info-value"><?php echo htmlspecialchars($order['full_name']); ?></span>
                </div>
                
                <div class="info-item" style="margin-bottom: 15px;">
                    <span class="info-label"><i class="fas fa-home"></i> Alamat Lengkap</span>
                    <span class="info-value">
                        <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($order['address']); ?><br>
                        <i class="fas fa-city"></i> <?php echo htmlspecialchars($order['city']); ?>, <?php echo htmlspecialchars($order['province']); ?> 
                        <i class="fas fa-mail-bulk"></i> <?php echo htmlspecialchars($order['postal_code']); ?>
                    </span>
                </div>
                
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-phone"></i> No. Telepon</span>
                        <span class="info-value"><?php echo htmlspecialchars($order['phone']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($order['email']); ?></span>
                    </div>
                </div>

                <?php if (!empty($order['notes'])): ?>
                <div class="info-item" style="margin-top: 15px;">
                    <span class="info-label"><i class="fas fa-sticky-note"></i> Catatan</span>
                    <span class="info-value"><i class="fas fa-quote-left"></i> <?php echo nl2br(htmlspecialchars($order['notes'])); ?></span>
                </div>
                <?php endif; ?>
            </div>

            <!-- Informasi Pembayaran -->
            <div class="info-card">
                <h3><i class="fas fa-credit-card"></i> Informasi Pembayaran</h3>
                
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-money-check-alt"></i> Metode Pembayaran</span>
                        <span class="info-value"><?php echo strtoupper($order['payment_method']); ?></span>
                    </div>
                    <?php if ($isPaid && !empty($order['payment_date'])): ?>
                    <div class="info-item">
                        <span class="info-label"><i class="fas fa-calendar-check"></i> Tanggal Pembayaran</span>
                        <span class="info-value"><?php echo date('d M Y, H:i', strtotime($order['payment_date'])); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($isPending): ?>
                <div class="payment-instructions">
                    <h4><i class="fas fa-list-alt"></i> Cara Pembayaran:</h4>
                    <ol>
                        <li>Silakan selesaikan pembayaran melalui metode yang telah dipilih</li>
                        <li>Setelah pembayaran berhasil, status pesanan akan otomatis diupdate</li>
                        <li>Anda akan menerima konfirmasi melalui email</li>
                        <li>Pesanan akan segera diproses setelah pembayaran diterima</li>
                    </ol>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="button-group">
            <?php if ($isPending && !empty($order['snap_token'])): ?>
            <button class="btn btn-success" onclick="payNow()">
                <i class="fas fa-credit-card"></i> Bayar Sekarang
            </button>
            <?php endif; ?>
            
            <a href="/NexusFigure/pages/order_history.php" class="btn btn-primary">
                <i class="fas fa-history"></i> Lihat Semua Pesanan
            </a>
            
            <a href="/NexusFigure/pages/marketplace.php" class="btn btn-secondary">
                <i class="fas fa-shopping-cart"></i> Belanja Lagi
            </a>
            
            <button class="btn btn-secondary" onclick="window.print()">
                <i class="fas fa-print"></i> Cetak
            </button>
        </div>
    </div>

    <?php if (!empty($order['snap_token'])): ?>
    <!-- Midtrans Snap.js -->
    <script src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="YOUR_CLIENT_KEY_HERE"></script>
    <script>
        function payNow() {
            const snapToken = '<?php echo $order['snap_token']; ?>';
            const orderNumber = '<?php echo $orderNumber; ?>';
            
            window.snap.pay(snapToken, {
                onSuccess: function(result) {
                    console.log('Payment success:', result);
                    alert('Pembayaran berhasil!');
                    location.reload();
                },
                onPending: function(result) {
                    console.log('Payment pending:', result);
                    alert('Pembayaran sedang diproses...');
                    location.reload();
                },
                onError: function(result) {
                    console.error('Payment error:', result);
                    alert('Pembayaran gagal. Silakan coba lagi.');
                },
                onClose: function() {
                    console.log('Payment popup closed');
                }
            });
        }
    </script>
    <?php endif; ?>
</body>
</html>