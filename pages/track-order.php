<?php
session_start();

// Proteksi: Hanya user yang login
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'User';
$userEmail = $_SESSION['user_email'];
$userRole = $_SESSION['role'];

// Get order_id from URL
$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

if ($orderId === 0) {
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

include '../db.php';
$conn = get_db_connection();

// Get order details with verification
$stmt = $conn->prepare("
    SELECT o.*, 
           GROUP_CONCAT(DISTINCT p.nama_produk SEPARATOR ', ') as product_names
    FROM orders o
    LEFT JOIN order_items oi ON o.id_order = oi.id_order
    LEFT JOIN produk p ON oi.id_produk = p.id_produk
    WHERE o.id_order = ? AND o.id_account = ?
    GROUP BY o.id_order
");
$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();
$stmt->close();

if (!$order) {
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}

// Get order items
$stmt = $conn->prepare("
    SELECT oi.*, p.nama_produk, p.gambar, k.nama_kategori
    FROM order_items oi
    JOIN produk p ON oi.id_produk = p.id_produk
    LEFT JOIN kategori k ON p.id_kategori = k.id_kategori
    WHERE oi.id_order = ?
");
$stmt->bind_param("i", $orderId);
$stmt->execute();
$result = $stmt->get_result();
$orderItems = [];
while ($row = $result->fetch_assoc()) {
    $orderItems[] = $row;
}
$stmt->close();

$conn->close();

// Status tracking data
$statusSteps = [
    'pending' => ['label' => 'Menunggu Pembayaran', 'icon' => 'fa-clock', 'color' => '#f39c12', 'order' => 1],
    'paid' => ['label' => 'Pembayaran Diterima', 'icon' => 'fa-check-circle', 'color' => '#27ae60', 'order' => 2],
    'processing' => ['label' => 'Diproses', 'icon' => 'fa-box', 'color' => '#3498db', 'order' => 3],
    'shipped' => ['label' => 'Dikirim', 'icon' => 'fa-truck', 'color' => '#9b59b6', 'order' => 4],
    'delivered' => ['label' => 'Selesai', 'icon' => 'fa-home', 'color' => '#2ecc71', 'order' => 5],
    'cancelled' => ['label' => 'Dibatalkan', 'icon' => 'fa-times-circle', 'color' => '#e74c3c', 'order' => 0]
];

$currentStatus = $order['order_status'];
$paymentStatus = $order['payment_status'];
$currentStep = $statusSteps[$currentStatus]['order'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lacak Pesanan - <?php echo htmlspecialchars($order['order_number']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .header h1 {
            color: #2c3e50;
            font-size: 32px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .header p {
            color: #6c757d;
            font-size: 16px;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: #f8f9fa;
            color: #2c3e50;
            text-decoration: none;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }

        .back-button:hover {
            background: #e9ecef;
            transform: translateX(-5px);
        }

        .tracking-section {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .tracking-section h2 {
            color: #2c3e50;
            font-size: 24px;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        /* Timeline Tracking */
        .timeline {
            position: relative;
            padding: 20px 0;
        }

        .timeline-item {
            position: relative;
            padding-left: 80px;
            padding-bottom: 50px;
        }

        .timeline-item:last-child {
            padding-bottom: 0;
        }

        .timeline-icon {
            position: absolute;
            left: 0;
            top: 0;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            z-index: 2;
            transition: all 0.3s ease;
        }

        .timeline-line {
            position: absolute;
            left: 30px;
            top: 60px;
            width: 4px;
            height: calc(100% - 60px);
            background: #e0e0e0;
        }

        .timeline-item:last-child .timeline-line {
            display: none;
        }

        .timeline-content {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 15px;
            border-left: 4px solid #e0e0e0;
        }

        .timeline-title {
            font-size: 18px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .timeline-date {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 10px;
        }

        .timeline-description {
            font-size: 14px;
            color: #495057;
            line-height: 1.6;
        }

        /* Active/Completed Status */
        .timeline-item.completed .timeline-icon {
            background: linear-gradient(135deg, #27ae60, #2ecc71);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
            animation: pulse 2s infinite;
        }

        .timeline-item.completed .timeline-line {
            background: linear-gradient(180deg, #27ae60, #e0e0e0);
        }

        .timeline-item.completed .timeline-content {
            background: #e8f5e9;
            border-left-color: #27ae60;
        }

        .timeline-item.active .timeline-icon {
            background: linear-gradient(135deg, #3498db, #2980b9);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
            animation: pulse 2s infinite;
        }

        .timeline-item.active .timeline-content {
            background: #e3f2fd;
            border-left-color: #3498db;
        }

        .timeline-item.cancelled .timeline-icon {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
        }

        .timeline-item.cancelled .timeline-content {
            background: #ffebee;
            border-left-color: #e74c3c;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        /* Order Info */
        .order-info {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .order-info h3 {
            color: #2c3e50;
            font-size: 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .info-item {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 10px;
            border-left: 4px solid #8b6f47;
        }

        .info-label {
            font-size: 12px;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .info-value {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
        }

        /* Product List */
        .product-list {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .product-list h3 {
            color: #2c3e50;
            font-size: 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .product-item {
            display: flex;
            gap: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }

        .product-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }

        .product-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
        }

        .product-details {
            flex: 1;
        }

        .product-name {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .product-category {
            font-size: 12px;
            color: #6c757d;
            margin-bottom: 10px;
        }

        .product-quantity {
            font-size: 14px;
            color: #495057;
        }

        .product-price {
            font-size: 18px;
            font-weight: 700;
            color: #8b6f47;
            text-align: right;
        }

        /* Status Badge */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-paid { background: #d4edda; color: #155724; }
        .status-processing { background: #d1ecf1; color: #0c5460; }
        .status-shipped { background: #e2d9f3; color: #5a2d82; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }

            .header, .tracking-section, .order-info, .product-list {
                padding: 20px;
            }

            .timeline-item {
                padding-left: 60px;
            }

            .timeline-icon {
                width: 50px;
                height: 50px;
                font-size: 20px;
            }

            .timeline-line {
                left: 25px;
            }

            .product-item {
                flex-direction: column;
            }

            .product-price {
                text-align: left;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Back Button -->
        <a href="/NexusFigure/pages/purchase-history.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Kembali ke Riwayat Pembelian
        </a>

        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-map-marker-alt"></i> Lacak Pesanan</h1>
            <p>Pantau status pengiriman pesanan Anda secara real-time</p>
        </div>

        <!-- Order Info -->
        <div class="order-info">
            <h3><i class="fas fa-info-circle"></i> Informasi Pesanan</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Nomor Pesanan</div>
                    <div class="info-value"><?php echo htmlspecialchars($order['order_number']); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Tanggal Pesanan</div>
                    <div class="info-value"><?php echo date('d F Y, H:i', strtotime($order['created_at'])); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Total Pembayaran</div>
                    <div class="info-value">Rp <?php echo number_format($order['total_price'] ?? 0, 0, ',', '.'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Status Saat Ini</div>
                    <div class="info-value">
                        <span class="status-badge status-<?php echo $currentStatus; ?>">
                            <i class="fas <?php echo $statusSteps[$currentStatus]['icon']; ?>"></i>
                            <?php echo $statusSteps[$currentStatus]['label']; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tracking Timeline -->
        <div class="tracking-section">
            <h2><i class="fas fa-route"></i> Status Pengiriman</h2>
            <div class="timeline">
                <?php if ($currentStatus === 'cancelled'): ?>
                    <!-- Cancelled Status -->
                    <div class="timeline-item cancelled">
                        <div class="timeline-icon">
                            <i class="fas fa-times-circle"></i>
                        </div>
                        <div class="timeline-content">
                            <div class="timeline-title">Pesanan Dibatalkan</div>
                            <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['updated_at'])); ?></div>
                            <div class="timeline-description">
                                Pesanan Anda telah dibatalkan. Jika ada pembayaran yang sudah dilakukan, dana akan dikembalikan sesuai kebijakan.
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Normal Flow: Pending -> Paid -> Processing -> Shipped -> Delivered -->
                    
                    <!-- Step 1: Pending -->
                    <div class="timeline-item <?php echo $currentStep >= 1 ? 'completed' : ''; ?>">
                        <div class="timeline-icon" style="background: <?php echo $statusSteps['pending']['color']; ?>;">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="timeline-line"></div>
                        <div class="timeline-content">
                            <div class="timeline-title">Menunggu Pembayaran</div>
                            <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['created_at'])); ?></div>
                            <div class="timeline-description">
                                Pesanan telah dibuat. Silakan lakukan pembayaran untuk melanjutkan proses.
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: Paid -->
                    <div class="timeline-item <?php echo $currentStep >= 2 ? ($currentStep == 2 ? 'active' : 'completed') : ''; ?>">
                        <div class="timeline-icon" style="background: <?php echo $currentStep >= 2 ? $statusSteps['paid']['color'] : '#e0e0e0'; ?>;">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="timeline-line"></div>
                        <div class="timeline-content">
                            <div class="timeline-title">Pembayaran Diterima</div>
                            <?php if ($currentStep >= 2): ?>
                                <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['updated_at'])); ?></div>
                                <div class="timeline-description">
                                    Pembayaran Anda telah dikonfirmasi. Pesanan akan segera diproses oleh penjual.
                                </div>
                            <?php else: ?>
                                <div class="timeline-description" style="color: #999;">
                                    Menunggu konfirmasi pembayaran...
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Step 3: Processing -->
                    <div class="timeline-item <?php echo $currentStep >= 3 ? ($currentStep == 3 ? 'active' : 'completed') : ''; ?>">
                        <div class="timeline-icon" style="background: <?php echo $currentStep >= 3 ? $statusSteps['processing']['color'] : '#e0e0e0'; ?>;">
                            <i class="fas fa-box"></i>
                        </div>
                        <div class="timeline-line"></div>
                        <div class="timeline-content">
                            <div class="timeline-title">Pesanan Diproses</div>
                            <?php if ($currentStep >= 3): ?>
                                <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['updated_at'])); ?></div>
                                <div class="timeline-description">
                                    Pesanan Anda sedang dikemas dan dipersiapkan untuk pengiriman.
                                </div>
                            <?php else: ?>
                                <div class="timeline-description" style="color: #999;">
                                    Pesanan akan diproses setelah pembayaran dikonfirmasi...
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Step 4: Shipped -->
                    <div class="timeline-item <?php echo $currentStep >= 4 ? ($currentStep == 4 ? 'active' : 'completed') : ''; ?>">
                        <div class="timeline-icon" style="background: <?php echo $currentStep >= 4 ? $statusSteps['shipped']['color'] : '#e0e0e0'; ?>;">
                            <i class="fas fa-truck"></i>
                        </div>
                        <div class="timeline-line"></div>
                        <div class="timeline-content">
                            <div class="timeline-title">Pesanan Dikirim</div>
                            <?php if ($currentStep >= 4): ?>
                                <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['updated_at'])); ?></div>
                                <div class="timeline-description">
                                    Pesanan Anda sedang dalam perjalanan. Kurir akan segera mengirimkan paket ke alamat tujuan.
                                    <?php if (!empty($order['tracking_number'])): ?>
                                        <br><strong>Nomor Resi:</strong> <?php echo htmlspecialchars($order['tracking_number']); ?>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="timeline-description" style="color: #999;">
                                    Pesanan akan dikirim setelah proses pengemasan selesai...
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Step 5: Delivered -->
                    <div class="timeline-item <?php echo $currentStep >= 5 ? 'completed' : ''; ?>">
                        <div class="timeline-icon" style="background: <?php echo $currentStep >= 5 ? $statusSteps['delivered']['color'] : '#e0e0e0'; ?>;">
                            <i class="fas fa-home"></i>
                        </div>
                        <div class="timeline-content">
                            <div class="timeline-title">Pesanan Selesai</div>
                            <?php if ($currentStep >= 5): ?>
                                <div class="timeline-date"><?php echo date('d F Y, H:i', strtotime($order['updated_at'])); ?></div>
                                <div class="timeline-description">
                                    Pesanan telah sampai di tujuan. Terima kasih telah berbelanja!
                                </div>
                            <?php else: ?>
                                <div class="timeline-description" style="color: #999;">
                                    Pesanan akan selesai setelah diterima oleh penerima...
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Product List -->
        <div class="product-list">
            <h3><i class="fas fa-shopping-bag"></i> Produk yang Dipesan</h3>
            <?php foreach ($orderItems as $item): ?>
                <div class="product-item">
                    <img src="<?php echo htmlspecialchars($item['gambar']); ?>" alt="<?php echo htmlspecialchars($item['nama_produk']); ?>" class="product-image" onerror="this.src='/NexusFigure/assets/no-image.jpg'">
                    <div class="product-details">
                        <div class="product-name"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                        <div class="product-category">
                            <i class="fas fa-tag"></i> <?php echo htmlspecialchars($item['nama_kategori'] ?? 'Tidak ada kategori'); ?>
                        </div>
                        <div class="product-quantity">
                            <i class="fas fa-box"></i> Jumlah: <?php echo $item['quantity']; ?> pcs
                        </div>
                    </div>
                    <div class="product-price">
                        Rp <?php echo number_format($item['price'] * $item['quantity'], 0, ',', '.'); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>
