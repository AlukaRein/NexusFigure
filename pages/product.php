<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$full_name = $_SESSION['full_name'];
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role'];

$isBuyer = ($userRole !== 'admin' && $userRole !== 'penjual');

$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($productId === 0) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

include __DIR__ . '/../db.php';
$conn = get_db_connection();

$product = null;
if ($conn) {
    // JOIN dengan tabel kategori untuk mendapatkan nama kategori
    $stmt = $conn->prepare("
        SELECT p.*, COALESCE(k.nama_kategori, 'Tidak ada kategori') AS kategori 
        FROM produk p 
        LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
        WHERE p.id_produk = ?
    ");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
}

if (!$product) {
    header("Location: /NexusFigure/pages/marketplace.php");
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

        /* Quantity Control */
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            justify-content: center;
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

        .quantity-btn:active {
            transform: scale(0.95);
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
            padding: 65px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        .product-title {
            font-size: 24px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 15px;
            line-height: 1.4;
        }

        .product-rating {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #e0e0e0;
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
        }

        .btn-cart {
            background: linear-gradient(135deg, #a8edea, #7dd3c0);
            color: #2c3e50;
        }

        .btn-cart:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(168, 237, 234, 0.5);
        }

        .btn-buy {
            background: linear-gradient(135deg, #fed6e3, #ff9a9e);
            color: #2c3e50;
        }

        .btn-buy:hover {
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
        }

        .quick-btn:hover {
            border-color: #a8edea;
            background: #f8fdff;
        }

        .admin-notice {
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
        }

        @media (max-width: 968px) {
            .product-layout {
                grid-template-columns: 1fr;
            }

            .purchase-box {
                position: static;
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
            <a href="/NexusFigure/pages/marketplace.php?category=<?php echo $catParam; ?>">
                <i class="fas fa-store"></i> Marketplace
            </a>
            <span>›</span>
            <a href="/NexusFigure/pages/marketplace.php?category=<?php echo $catParam; ?>" style="color: #00aa5b; font-weight: 600; text-decoration: none;">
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
                
                <!-- Rating & Reviews Section -->
                <div id="ratingsSection" style="margin-top: 30px; background: white; padding: 25px; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
                    <h3 style="font-size: 20px; font-weight: 600; color: #2c3e50; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-star" style="color: #ffc107;"></i> Rating & Ulasan
                    </h3>
                    
                    <!-- Rating Summary -->
                    <div id="ratingSummary" style="display: flex; gap: 30px; padding: 20px; background: linear-gradient(135deg, #fff9e6, #fff5f8); border-radius: 10px; margin-bottom: 25px; flex-wrap: wrap;">
                        <div style="text-align: center; padding: 10px;">
                            <div id="avgRating" style="font-size: 48px; font-weight: 700; color: #2c3e50; line-height: 1;">-</div>
                            <div id="avgStars" style="margin: 10px 0;">
                                <i class="fas fa-star" style="color: #e0e0e0; font-size: 20px;"></i>
                                <i class="fas fa-star" style="color: #e0e0e0; font-size: 20px;"></i>
                                <i class="fas fa-star" style="color: #e0e0e0; font-size: 20px;"></i>
                                <i class="fas fa-star" style="color: #e0e0e0; font-size: 20px;"></i>
                                <i class="fas fa-star" style="color: #e0e0e0; font-size: 20px;"></i>
                            </div>
                            <div id="totalReviews" style="color: #6c757d; font-size: 14px;">0 ulasan</div>
                        </div>
                        
                        <div id="ratingDistribution" style="flex: 1; min-width: 250px;">
                            <!-- Will be filled by JavaScript -->
                        </div>
                    </div>
                    
                    <!-- Reviews List -->
                    <div id="reviewsList">
                        <div style="text-align: center; padding: 40px; color: #6c757d;">
                            <i class="fas fa-spinner fa-spin" style="font-size: 32px; margin-bottom: 10px;"></i>
                            <p>Memuat ulasan...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Sidebar: Purchase Box -->
        <div style="grid-column: 2; margin-top: -10px;">
            <?php if ($isBuyer): ?>
                <div class="purchase-box">
                    <h3 class="box-title">
                        <i class="fas fa-cogs"></i> Atur jumlah dan catatan
                    </h3>

                    <?php if ($product['stok'] > 0): ?>
                        <!-- Quantity Selector -->
                        <div style="margin-bottom: 20px;">
                            <label style="display: block; font-size: 14px; color: #6c757d; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-layer-group"></i> Jumlah (untuk keranjang)
                            </label>
                            <div class="quantity-control">
                                <button class="quantity-btn" onclick="changeQuantity(-1)">
                                    <i class="fas fa-minus"></i>
                                </button>
                                <input type="number" 
                                       id="quantityInput" 
                                       value="1" 
                                       min="1" 
                                       max="<?php echo $product['stok']; ?>" 
                                       class="quantity-input"
                                       onchange="validateQuantity()">
                                <button class="quantity-btn" onclick="changeQuantity(1)">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                            <div class="stock-info" style="margin-top: 8px;">
                                <i class="fas fa-box"></i> Stok tersedia: 
                                <span class="stock-available"><?php echo $product['stok']; ?></span>
                            </div>
                        </div>

                        <!-- Subtotal Display -->
                        <div style="margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span style="color: #6c757d; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-calculator"></i> Subtotal
                                </span>
                                <span style="font-size: 20px; font-weight: 700; color: #2c3e50;" id="subtotalDisplay">
                                    <i class="fas fa-tag"></i> Rp<?php echo number_format($product['harga'], 0, ',', '.'); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="action-buttons">
                            <button class="btn btn-cart" onclick="addToCart(<?php echo $productId; ?>)">
                                <i class="fas fa-cart-plus"></i> + Keranjang
                            </button>
                            <button class="btn btn-buy" onclick="buyNow(<?php echo $productId; ?>)">
                                <i class="fas fa-bolt"></i> Beli Langsung
                            </button>
                        </div>

                        <!-- Quick Actions -->
                        <div class="quick-actions">
                            <button class="quick-btn" onclick="addToWishlist(<?php echo $productId; ?>)">
                                <i class="fas fa-heart"></i> Wishlist
                            </button>
                            <button class="quick-btn" onclick="window.location.href='/NexusFigure/pages/marketplace.php'">
                                <i class="fas fa-store"></i> Marketplace
                            </button>
                        </div>
                    <?php else: ?>
                        <button class="btn" disabled style="background: #e0e0e0; color: #6c757d; display: flex; align-items: center; justify-content: center; gap: 10px;">
                            <i class="fas fa-times-circle"></i> ❌ Stok Habis
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="admin-notice">
                    <i class="fas fa-store"></i> Anda login sebagai <?php echo $userRole === 'admin' ? 'Admin' : 'Penjual'; ?>. 
                    Fitur pembelian tidak tersedia untuk akun ini.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="/NexusFigure/Theme/theme.js"></script>
    <script>
        const productId = <?php echo $productId; ?>;
        const productPrice = <?php echo $product['harga']; ?>;
        const maxStock = <?php echo $product['stok']; ?>;
        
        // Load ratings on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadProductRatings();
        });
        
        // Function to load product ratings
        function loadProductRatings() {
            fetch('/NexusFigure/API/get_product_ratings.php?product_id=' + productId)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayRatingSummary(data.stats);
                        displayReviews(data.reviews);
                    } else {
                        showNoRatings();
                    }
                })
                .catch(error => {
                    console.error('Error loading ratings:', error);
                    showNoRatings();
                });
        }
        
        // Display rating summary
        function displayRatingSummary(stats) {
            const avgRating = stats.avg_rating || 0;
            const totalReviews = stats.total_reviews || 0;
            
            // Update average rating
            document.getElementById('avgRating').textContent = avgRating.toFixed(1);
            document.getElementById('totalReviews').textContent = totalReviews + ' ulasan';
            
            // Update stars
            const starsContainer = document.getElementById('avgStars');
            starsContainer.innerHTML = '';
            for (let i = 1; i <= 5; i++) {
                const star = document.createElement('i');
                star.className = 'fas fa-star';
                star.style.color = i <= Math.round(avgRating) ? '#ffc107' : '#e0e0e0';
                star.style.fontSize = '20px';
                starsContainer.appendChild(star);
            }
            
            // Display rating distribution
            const distribution = stats.rating_distribution;
            let distributionHTML = '<div style="display: flex; flex-direction: column; gap: 8px;">';
            
            for (let i = 5; i >= 1; i--) {
                const count = distribution[i] || 0;
                const percentage = totalReviews > 0 ? (count / totalReviews * 100) : 0;
                
                distributionHTML += `
                    <div style="display: flex; align-items: center; gap: 10px; font-size: 13px;">
                        <span style="width: 60px; color: #6c757d;">${i} <i class="fas fa-star" style="color: #ffc107; font-size: 12px;"></i></span>
                        <div style="flex: 1; height: 8px; background: #e0e0e0; border-radius: 4px; overflow: hidden;">
                            <div style="width: ${percentage}%; height: 100%; background: linear-gradient(90deg, #ffc107, #ff9800); transition: width 0.3s ease;"></div>
                        </div>
                        <span style="width: 40px; text-align: right; color: #6c757d; font-weight: 600;">${count}</span>
                    </div>
                `;
            }
            
            distributionHTML += '</div>';
            document.getElementById('ratingDistribution').innerHTML = distributionHTML;
        }
        
        // Display reviews list
        function displayReviews(reviews) {
            const reviewsList = document.getElementById('reviewsList');
            
            if (reviews.length === 0) {
                reviewsList.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: #6c757d;">
                        <i class="fas fa-star" style="font-size: 48px; color: #e0e0e0; margin-bottom: 15px;"></i>
                        <h4 style="margin-bottom: 10px; color: #495057;">Belum Ada Ulasan</h4>
                        <p>Jadilah yang pertama memberikan ulasan untuk produk ini!</p>
                    </div>
                `;
                return;
            }
            
            let reviewsHTML = '<div style="display: flex; flex-direction: column; gap: 20px;">';
            
            reviews.forEach(review => {
                const stars = Array(5).fill(0).map((_, i) => 
                    `<i class="fas fa-star" style="color: ${i < review.rating ? '#ffc107' : '#e0e0e0'}; font-size: 14px;"></i>`
                ).join('');
                
                reviewsHTML += `
                    <div style="border: 2px solid #f0f0f0; border-radius: 12px; padding: 20px; background: #fafafa; transition: all 0.3s ease;" 
                         onmouseover="this.style.borderColor='#a8edea'; this.style.boxShadow='0 4px 12px rgba(0,0,0,0.08)'" 
                         onmouseout="this.style.borderColor='#f0f0f0'; this.style.boxShadow='none'">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <div style="font-weight: 600; color: #2c3e50; margin-bottom: 5px; display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-user-circle" style="color: #8b6f47;"></i>
                                    ${review.customer_name}
                                </div>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <div>${stars}</div>
                                    <span style="font-weight: 600; color: #f57c00; font-size: 13px;">${review.rating}/5</span>
                                </div>
                            </div>
                            <div style="text-align: right; color: #6c757d; font-size: 12px;">
                                <div><i class="far fa-calendar"></i> ${review.created_at_formatted}</div>
                                ${review.order_number ? `<div style="margin-top: 3px;"><i class="fas fa-receipt"></i> ${review.order_number}</div>` : ''}
                            </div>
                        </div>
                        ${review.review ? `
                            <div style="color: #495057; line-height: 1.6; font-size: 14px; font-style: italic; padding: 12px; background: white; border-radius: 8px; border-left: 3px solid #a8edea;">
                                "${review.review}"
                            </div>
                        ` : ''}
                    </div>
                `;
            });
            
            reviewsHTML += '</div>';
            reviewsList.innerHTML = reviewsHTML;
        }
        
        // Show no ratings message
        function showNoRatings() {
            document.getElementById('ratingSummary').innerHTML = `
                <div style="text-align: center; width: 100%; padding: 20px; color: #6c757d;">
                    <i class="fas fa-star" style="font-size: 48px; color: #e0e0e0; margin-bottom: 10px;"></i>
                    <p>Belum ada rating untuk produk ini</p>
                </div>
            `;
            document.getElementById('reviewsList').innerHTML = '';
        }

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

        function changeQuantity(change) {
            const input = document.getElementById('quantityInput');
            let newValue = parseInt(input.value) + change;
            
            if (newValue < 1) newValue = 1;
            if (newValue > maxStock) {
                showNotification('⚠️ Jumlah melebihi stok yang tersedia');
                newValue = maxStock;
            }
            
            input.value = newValue;
            updateSubtotal();
        }

        function validateQuantity() {
            const input = document.getElementById('quantityInput');
            let value = parseInt(input.value);
            
            if (isNaN(value) || value < 1) {
                input.value = 1;
            } else if (value > maxStock) {
                input.value = maxStock;
                showNotification('⚠️ Jumlah disesuaikan dengan stok tersedia');
            }
            
            updateSubtotal();
        }

        function updateSubtotal() {
            const quantity = parseInt(document.getElementById('quantityInput').value);
            const subtotal = productPrice * quantity;
            document.getElementById('subtotalDisplay').innerHTML = 
                '<i class="fas fa-tag"></i> Rp' + subtotal.toLocaleString('id-ID');
        }

        function addToCart(productId) {
            const quantity = parseInt(document.getElementById('quantityInput').value);

            if (quantity < 1 || quantity > maxStock) {
                showNotification('❌ Jumlah tidak valid');
                return;
            }

            fetch('/NexusFigure/api/add_to_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    id_produk: productId,
                    quantity: quantity
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('✅ Produk berhasil ditambahkan ke keranjang!');
                    document.getElementById('quantityInput').value = 1;
                    updateSubtotal();
                } else {
                    showNotification('❌ ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('❌ Terjadi kesalahan');
            });
        }

        function buyNow(productId) {
            window.location.href = '/NexusFigure/pages/checkout.php?id=' + productId;
        }

        function addToWishlist(productId) {
            fetch('/NexusFigure/api/add_to_wishlist.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                credentials: 'include',
                body: JSON.stringify({
                    id_produk: productId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('✅ Ditambahkan ke wishlist!');
                } else {
                    showNotification('❌ ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('❌ Terjadi kesalahan');
            });
        }

        function showNotification(message) {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: linear-gradient(135deg, #a8edea, #fed6e3);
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
            notification.innerHTML = message;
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
    </script>
</body>
</html>