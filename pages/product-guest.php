<?php
session_start();

// Redirect login users ke product.php
if (isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true) {
    $productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($productId > 0) {
        header("Location: /NexusFigure/pages/product.php?id=$productId");
    }
    exit;
}

$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($productId === 0) {
    header("Location: /NexusFigure/pages/marketplace-guest.php");
    exit;
}

include __DIR__ . '/../db.php';
$conn = get_db_connection();

$product = null;
if ($conn) {
    $stmt = $conn->prepare("SELECT * FROM produk WHERE id_produk = ?"); 
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
}

if (!$product) {
    header("Location: /NexusFigure/pages/marketplace-guest.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($product['nama_produk']); ?> - Nexus Figura Shop</title>
    <link rel="stylesheet" href="/NexusFigure/css/Nexus.css">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        }

        /* Navbar */
        .navbar {
            background: #ffffff;
            padding: 15px 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            color: #6c757d;
            flex-wrap: wrap;
        }

        .breadcrumb a {
            color: #00aa5b;
            text-decoration: none;
            font-weight: 500;
        }

        .breadcrumb a:hover {
            text-decoration: underline;
        }

        .breadcrumb span {
            color: #9e9e9e;
        }

        /* Container */
        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .product-layout {
            display: grid;
            grid-template-columns: 450px 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        /* Left Side: Images */
        .product-images {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        /* Quantity Control (untuk guest, hanya preview) */
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            justify-content: center;
            margin-bottom: 15px;
        }

        .quantity-btn {
            width: 40px;
            height: 40px;
            border: 2px solid #a8edea;
            background: white;
            color: #2c3e50;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            font-size: 18px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .quantity-btn:hover {
            background: linear-gradient(135deg, #a8edea, #7dd3c0);
            transform: scale(1.05);
        }

        .quantity-input {
            width: 80px;
            height: 40px;
            text-align: center;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
            background: #f8f9fa;
        }

        .quantity-input:focus {
            outline: none;
            border-color: #a8edea;
        }

        .main-image-container {
            width: 100%;
            height: 450px;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 15px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .main-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .thumbnail-list {
            display: flex;
            gap: 10px;
            overflow-x: auto;
        }

        .thumbnail {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            cursor: pointer;
            transition: all 0.3s ease;
            flex-shrink: 0;
        }

        .thumbnail:hover,
        .thumbnail.active {
            border-color: #a8edea;
        }

        /* Right: Info Section */
        .product-info {
            background: #ffffff;
            border-radius: 12px;
            padding: 40px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        .product-title {
            font-size: 24px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            line-height: 1.4;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .product-price {
            font-size: 32px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Tabs */
        .tabs {
            display: flex;
            gap: 30px;
            border-bottom: 2px solid #e0e0e0;
            margin-bottom: 20px;
        }

        .tab {
            padding: 12px 0;
            font-size: 15px;
            font-weight: 600;
            color: #6c757d;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab.active {
            color: #00aa5b;
            border-bottom-color: #a8edea;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .product-details {
            font-size: 14px;
            line-height: 1.8;
        }

        .detail-row {
            display: flex;
            padding: 10px 0;
            border-bottom: 1px solid #f0f0f0;
            align-items: center;
        }

        .detail-label {
            width: 150px;
            color: #6c757d;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .detail-value {
            flex: 1;
            color: #2c3e50;
            font-weight: 600;
        }

        .product-description {
            color: #495057;
            line-height: 1.8;
            font-size: 14px;
        }

        /* Seller Info */
        .seller-info {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            background: linear-gradient(135deg, #f0fdff, #fff5f8);
            border-radius: 10px;
            margin: 20px 0;
        }

        .seller-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #a8edea, #fed6e3);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #2c3e50;
            font-size: 20px;
            font-weight: 700;
        }

        .seller-details h4 {
            font-size: 15px;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .seller-stats {
            display: flex;
            gap: 15px;
            font-size: 12px;
            color: #6c757d;
        }

        .seller-stats span {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Right Sidebar - Purchase Box */
        .purchase-box {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            position: sticky;
            top: 100px;
        }

        .box-title {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .stock-info {
            font-size: 13px;
            color: #6c757d;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .stock-available {
            color: #00aa5b;
            font-weight: 600;
        }

        /* Login Message */
        .login-message {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 15px;
        }

        .login-message p {
            color: #495057;
            margin: 0;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #a8edea, #7dd3c0);
            color: #2c3e50;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(168, 237, 234, 0.5);
        }

        .btn-secondary {
            background: linear-gradient(135deg, #fed6e3, #ff9a9e);
            color: #2c3e50;
        }

        .btn-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(254, 214, 227, 0.5);
        }

        .btn-wishlist {
            background: #ffffff;
            border: 2px solid #e0e0e0;
            color: #6c757d;
        }

        .btn-wishlist:hover {
            border-color: #ff6b9d;
            color: #ff6b9d;
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .quick-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }

        .quick-btn {
            flex: 1;
            padding: 10px;
            background: #ffffff;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            text-decoration: none;
            color: #2c3e50;
        }

        .quick-btn:hover {
            border-color: #a8edea;
            background: #f8fdff;
        }

        /* Guest Notice */
        .guest-notice {
            padding: 20px;
            background: #fff3cd;
            border: 2px solid #ffc107;
            border-radius: 10px;
            color: #856404;
            text-align: center;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        /* Subtotal Display */
        .subtotal-display {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .subtotal-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .subtotal-label {
            color: #6c757d;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .subtotal-value {
            font-size: 20px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        @media (max-width: 968px) {
            .product-layout {
                grid-template-columns: 1fr;
            }

            .purchase-box {
                position: static;
            }

            .product-info {
                padding: 25px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar with Breadcrumb -->
    <nav class="navbar">
        <div class="breadcrumb">
            <?php $catParam = urlencode($product['kategori']); ?>
            <a href="/NexusFigure/index.php">
                <i class="fas fa-home"></i> Home
            </a>
            <span>›</span>
            <a href="/NexusFigure/pages/marketplace-guest.php?category=<?php echo $catParam; ?>">
                <i class="fas fa-store"></i> Marketplace
            </a>
            <span>›</span>
            <a href="/NexusFigure/pages/marketplace-guest.php?category=<?php echo $catParam; ?>" style="color: #00aa5b; font-weight: 600; text-decoration: none;">
                <i class="fas fa-tag"></i> <?php echo htmlspecialchars($product['kategori']); ?>
            </a>
            <span>›</span>
            <span style="color: #2c3e50; font-weight: 600; display: flex; align-items: center; gap: 5px;">
                <i class="fas fa-box"></i> <?php echo htmlspecialchars($product['nama_produk']); ?>
            </span>
        </div>
    </nav>

    <div class="container">
        <div class="product-layout">
            <!-- Left Side: Images -->
            <div>
                <div class="product-images">
                    <div class="main-image-container">
                        <img src="<?php echo htmlspecialchars($product['gambar'] ?? '/NexusFigure/images/placeholder.jpg'); ?>" 
                             alt="<?php echo htmlspecialchars($product['nama_produk']); ?>" 
                             class="main-image"
                             id="mainImage">
                    </div>
                    <div class="thumbnail-list">
                        <img src="<?php echo htmlspecialchars($product['gambar'] ?? '/NexusFigure/images/placeholder.jpg'); ?>" 
                             class="thumbnail active" 
                             onclick="changeImage(this.src)">
                    </div>
                </div>
            </div>

            <!-- Middle: Product Info -->
            <div>
                <div class="product-info">
                    <h1 class="product-title">
                        <i class="fas fa-box"></i> <?php echo htmlspecialchars($product['nama_produk']); ?>
                    </h1>

                    <div class="product-price">
                        <i class="fas fa-tag"></i> Rp<?php echo number_format($product['harga'], 0, ',', '.'); ?>
                    </div>

                    <!-- Tabs -->
                    <div class="tabs">
                        <div class="tab active" onclick="switchTab('details')">
                            <i class="fas fa-info-circle"></i> Detail Produk
                        </div>
                        <div class="tab" onclick="switchTab('info')">
                            <i class="fas fa-file-alt"></i> Info Penting
                        </div>
                    </div>

                    <!-- Tab Content: Details -->
                    <div id="details" class="tab-content active">
                        <div class="product-details">
                            <div class="detail-row">
                                <span class="detail-label">
                                    <i class="fas fa-clipboard-check"></i> Kondisi
                                </span>
                                <span class="detail-value">Baru</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">
                                    <i class="fas fa-weight-hanging"></i> Berat Satuan
                                </span>
                                <span class="detail-value">100 g</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">
                                    <i class="fas fa-shopping-cart"></i> Min. Beli
                                </span>
                                <span class="detail-value">1 Buah</span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">
                                    <i class="fas fa-tags"></i> Kategori
                                </span>
                                <span class="detail-value" style="color: #00aa5b;">
                                    <i class="fas fa-tag"></i> <?php echo htmlspecialchars($product['kategori']); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Tab Content: Info -->
                    <div id="info" class="tab-content">
                        <div class="product-description">
                            <strong><i class="fas fa-align-left"></i> Deskripsi Produk:</strong><br><br>
                            <?php echo nl2br(htmlspecialchars($product['deskripsi'] ?? 'Original box dimension: 8 x 4 x 4 cm. Material: High Quality PVC. Produk original dan berkualitas tinggi.')); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Sidebar: Purchase Box -->
        <div style="grid-column: 2; margin-top: -10px;">
            <div class="purchase-box">
                <h3 class="box-title">
                    <i class="fas fa-cogs"></i> Preview Pembelian
                </h3>

                <div class="guest-notice">
                    <i class="fas fa-user-clock"></i> Anda sedang dalam mode Guest
                </div>

                <?php if ($product['stok'] > 0): ?>
                    <!-- Quantity Selector (Preview untuk guest) -->
                    <div style="margin-bottom: 20px;">
                        <label style="display: block; font-size: 14px; color: #6c757d; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-layer-group"></i> Jumlah (contoh)
                        </label>
                        <div class="quantity-control">
                            <button class="quantity-btn" onclick="changeQuantity(-1)" disabled>
                                <i class="fas fa-minus"></i>
                            </button>
                            <input type="number" 
                                   id="quantityInput" 
                                   value="1" 
                                   min="1" 
                                   max="<?php echo $product['stok']; ?>" 
                                   class="quantity-input"
                                   onchange="validateQuantity()"
                                   disabled
                                   readonly>
                            <button class="quantity-btn" onclick="changeQuantity(1)" disabled>
                                <i class="fas fa-plus"></i>
                            </button>
                        </div>
                        <div class="stock-info" style="margin-top: 8px;">
                            <i class="fas fa-box"></i> Stok tersedia: 
                            <span class="stock-available"><?php echo $product['stok']; ?></span>
                        </div>
                    </div>

                    <!-- Subtotal Display -->
                    <div class="subtotal-display">
                        <div class="subtotal-info">
                            <span class="subtotal-label">
                                <i class="fas fa-calculator"></i> Subtotal (contoh)
                            </span>
                            <span class="subtotal-value" id="subtotalDisplay">
                                <i class="fas fa-tag"></i> Rp<?php echo number_format($product['harga'], 0, ',', '.'); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Login Message -->
                    <div class="login-message">
                        <p>
                            <i class="fas fa-lock"></i> Silakan login untuk melanjutkan pembelian
                        </p>
                        <p style="font-size: 13px;">
                            <i class="fas fa-info-circle"></i> Fitur keranjang, wishlist, dan checkout hanya tersedia untuk pengguna terdaftar
                        </p>
                    </div>

                    <!-- Action Buttons -->
                    <div class="action-buttons">
                        <a href="/NexusFigure/Account/login.php" class="btn btn-primary">
                            <i class="fas fa-sign-in-alt"></i> Login untuk Beli
                        </a>
                        <a href="/NexusFigure/Account/login.php" class="btn btn-secondary">
                            <i class="fas fa-heart"></i> Login untuk Wishlist
                        </a>
                        <a href="/NexusFigure/Account/login.php" class="btn btn-wishlist">
                            <i class="fas fa-cart-plus"></i> Login untuk Keranjang
                        </a>
                    </div>

                    <!-- Quick Actions -->
                    <div class="quick-actions">
                        <a href="/NexusFigure/Account/register.php" class="quick-btn">
                            <i class="fas fa-user-plus"></i> Daftar
                        </a>
                        <a href="/NexusFigure/pages/marketplace-guest.php" class="quick-btn">
                            <i class="fas fa-store"></i> Marketplace
                        </a>
                    </div>
                <?php else: ?>
                    <button class="btn" disabled style="background: #e0e0e0; color: #6c757d; display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%;">
                        <i class="fas fa-times-circle"></i> Stok Habis
                    </button>
                    <div class="login-message" style="margin-top: 15px;">
                        <p>
                            <i class="fas fa-bell"></i> Produk ini sedang tidak tersedia
                        </p>
                        <a href="/NexusFigure/pages/marketplace-guest.php" class="quick-btn" style="margin-top: 10px;">
                            <i class="fas fa-store"></i> Lihat Produk Lainnya
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="/NexusFigure/Theme/theme.js"></script>
    <script>
        const productId = <?php echo $productId; ?>;
        const productPrice = <?php echo $product['harga']; ?>;
        const maxStock = <?php echo $product['stok']; ?>;

        function switchTab(tab) {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            event.target.classList.add('active');
            document.getElementById(tab).classList.add('active');
        }

        function changeImage(src) {
            document.getElementById('mainImage').src = src;
            document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
            event.target.classList.add('active');
        }

        // Fungsi untuk preview (non-fungsional untuk guest)
        function changeQuantity(change) {
            // Disabled untuk guest, hanya tampilan
            showGuestNotification('⚠️ Silakan login untuk mengubah jumlah');
        }

        function validateQuantity() {
            // Disabled untuk guest
            showGuestNotification('⚠️ Silakan login untuk mengubah jumlah');
        }

        function updateSubtotal() {
            // Fungsi preview untuk guest
            const quantity = 1; // Default untuk guest
            const subtotal = productPrice * quantity;
            document.getElementById('subtotalDisplay').innerHTML = 
                '<i class="fas fa-tag"></i> Rp' + subtotal.toLocaleString('id-ID');
        }

        function showGuestNotification(message) {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: linear-gradient(135deg, #ffd166, #ff9e6d);
                color: #2c3e50;
                padding: 15px 25px;
                border-radius: 10px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.2);
                z-index: 9999;
                font-weight: 600;
                animation: slideIn 0.3s ease;
                display: flex;
                align-items: center;
                gap: 10px;
            `;
            notification.innerHTML = '<i class="fas fa-user-clock"></i> ' + message;
            document.body.appendChild(notification);

            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Add CSS animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateSubtotal();
        });
    </script>
</body>
</html>