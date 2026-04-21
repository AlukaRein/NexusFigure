<?php
session_start();

// Check if user is admin/penjual
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? '';
$userRole = $_SESSION['role'];
$conn = get_db_connection();

// Buat tabel ratings jika belum ada
$createRatingsTable = "CREATE TABLE IF NOT EXISTS ratings (
    id_rating INT AUTO_INCREMENT PRIMARY KEY,
    id_account INT NOT NULL,
    id_produk INT NOT NULL,
    id_order INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_account) REFERENCES account(id_account) ON DELETE CASCADE,
    FOREIGN KEY (id_produk) REFERENCES produk(id_produk) ON DELETE CASCADE,
    FOREIGN KEY (id_order) REFERENCES orders(id_order) ON DELETE CASCADE,
    UNIQUE KEY unique_rating (id_order, id_produk, id_account)
)";
$conn->query($createRatingsTable);

// Get reviews statistics
$stats = [
    'total_reviews' => 0,
    'avg_rating' => 0,
    'five_star' => 0,
    'recent_reviews' => 0
];

// Total reviews
$result = $conn->query("SELECT COUNT(*) as count FROM ratings");
if ($result) {
    $stats['total_reviews'] = $result->fetch_assoc()['count'];
}

// Average rating
$result = $conn->query("SELECT AVG(rating) as avg FROM ratings");
if ($result) {
    $row = $result->fetch_assoc();
    $stats['avg_rating'] = round($row['avg'] ?: 0, 1);
}

// Five star reviews
$result = $conn->query("SELECT COUNT(*) as count FROM ratings WHERE rating = 5");
if ($result) {
    $stats['five_star'] = $result->fetch_assoc()['count'];
}

// Recent reviews (last 7 days)
$result = $conn->query("SELECT COUNT(*) as count FROM ratings WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
if ($result) {
    $stats['recent_reviews'] = $result->fetch_assoc()['count'];
}

// Get all reviews with product and customer info
$reviews = [];
$query = "SELECT 
    r.id_rating,
    r.rating,
    r.review,
    r.created_at,
    r.id_produk,
    r.id_account,
    r.id_order,
    COALESCE(p.nama_produk, 'Produk Tidak Ditemukan') as nama_produk,
    p.gambar as product_image,
    COALESCE(a.full_name, a.username, 'Customer') as customer_name,
    COALESCE(a.user_email, a.email, 'N/A') as customer_email,
    COALESCE(o.order_number, CONCAT('#', r.id_order)) as order_number
FROM ratings r
LEFT JOIN produk p ON r.id_produk = p.id_produk
LEFT JOIN account a ON r.id_account = a.id_account
LEFT JOIN orders o ON r.id_order = o.id_order
ORDER BY r.created_at DESC";

$result = $conn->query($query);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $reviews[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Reviews & Rating - Nexus Figura Shop</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%);
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: #ffffff;
            box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            z-index: 100;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            text-align: center;
            color: white;
        }

        .sidebar-header h2 {
            font-size: 24px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .sidebar-header p {
            font-size: 14px;
            opacity: 0.9;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 15px 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            background: #ffffff;
            position: relative;
            overflow: hidden;
        }

        .menu-item::before {
            content: '';
            position: absolute;
            left: -100%;
            top: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, rgba(139, 111, 71, 0.1), rgba(139, 111, 71, 0.05));
            transition: left 0.5s;
        }

        .menu-item:hover::before {
            left: 100%;
        }

        .menu-item:hover, .menu-item.active {
            background: #f9f6f2;
            border-left-color: #8b6f47;
            padding-left: 30px;
            color: #8b6f47;
        }

        .menu-item span:first-child {
            font-size: 20px;
            width: 24px;
            text-align: center;
        }

        .menu-item span:last-child {
            font-weight: 600;
            font-size: 15px;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 30px;
            min-height: 100vh;
        }

        .header {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: #2c3e50;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .welcome-text {
            color: #6c757d;
            font-size: 16px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 2px solid transparent;
            cursor: pointer;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            opacity: 0.1;
            border-radius: 0 20px 0 100%;
        }

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.15);
            border-color: #8b6f47;
        }

        .stat-icon {
            font-size: 48px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 70px;
            height: 70px;
            border-radius: 15px;
            background: linear-gradient(135deg, #f9f6f2 0%, #fff5e6 100%);
            color: #8b6f47;
        }

        .stat-value {
            font-size: 36px;
            font-weight: 800;
            color: #2c3e50;
            margin-bottom: 5px;
            line-height: 1;
        }

        .stat-label {
            color: #6c757d;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        /* Reviews Section */
        .reviews-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .reviews-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .review-card {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 4px solid #8b6f47;
            transition: all 0.3s ease;
        }

        .review-card:hover {
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .review-info {
            flex: 1;
        }

        .customer-name {
            font-weight: 700;
            color: #2c3e50;
            font-size: 16px;
            margin-bottom: 5px;
        }

        .product-name {
            color: #8b6f47;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .order-number {
            color: #6c757d;
            font-size: 12px;
        }

        .rating-stars {
            display: flex;
            gap: 3px;
            margin-bottom: 10px;
        }

        .star {
            color: #ffc107;
            font-size: 18px;
        }

        .star.empty {
            color: #e9ecef;
        }

        .review-text {
            color: #495057;
            line-height: 1.6;
            margin-bottom: 15px;
            font-style: italic;
        }

        .review-date {
            color: #6c757d;
            font-size: 12px;
            text-align: right;
        }

        .product-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
        }

        .empty-reviews {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .empty-reviews i {
            font-size: 64px;
            margin-bottom: 20px;
            color: #dee2e6;
        }

        .empty-reviews h3 {
            margin-bottom: 10px;
            color: #495057;
        }

        /* Filter Buttons */
        .filter-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 10px 20px;
            border: 2px solid #e9ecef;
            background: white;
            color: #6c757d;
            border-radius: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-btn:hover, .filter-btn.active {
            background: #8b6f47;
            color: white;
            border-color: #8b6f47;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-280px);
                transition: transform 0.3s ease;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 15px;
            }

            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
                padding: 20px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .review-header {
                flex-direction: column;
                gap: 15px;
            }

            .filter-buttons {
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-store"></i> Admin Panel</h2>
            <p><?php echo htmlspecialchars($username); ?></p>
            <div style="margin-top: 10px; font-size: 12px; background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 15px; display: inline-block;">
                <i class="fas fa-shield-alt"></i> <?php echo $userRole === 'admin' ? 'Administrator' : 'Penjual'; ?>
            </div>
        </div>
        <div class="sidebar-menu">
            <a href="/NexusFigure/admin/dashboard.php" class="menu-item">
                <span><i class="fa-solid fa-chart-column"></i></span>
                <span>Dashboard</span>
            </a>
            <a href="/NexusFigure/admin/kelola-product.php" class="menu-item">
                <span><i class="fa-solid fa-list-check"></i></span>
                <span>Kelola Produk</span>
            </a>
            <a href="/NexusFigure/admin/kelola-pesanan.php" class="menu-item">
                <span><i class="fas fa-shopping-cart"></i></span>
                <span>Kelola Pesanan</span>
            </a>
            <a href="/NexusFigure/admin/data-pelanggan.php" class="menu-item">
                <span><i class="fas fa-users"></i></span>
                <span>Data Pelanggan</span>
            </a>
            <a href="/NexusFigure/admin/reviews.php" class="menu-item active">
                <span><i class="fas fa-star"></i></span>
                <span>Reviews & Rating</span>
            </a>
            <a href="/NexusFigure/admin/laporan.php" class="menu-item">
                <span><i class="fa-solid fa-chart-line"></i></span>
                <span>Laporan</span>
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="menu-item">
                <span><i class="fas fa-store"></i></span>
                <span>Marketplace</span>
            </a>
            <a href="/NexusFigure/pages/profile.php" class="menu-item">
                <span><i class="fas fa-user"></i></span>
                <span>Profil Saya</span>
            </a>
            <a href="/NexusFigure/Account/logout.php" class="menu-item" style="color: #e74c3c;">
                <span><i class="fas fa-sign-out-alt"></i></span>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div>
                <h1><i class="fas fa-star"></i> Reviews & Rating</h1>
                <p class="welcome-text">
                    <i class="fas fa-comments"></i> Kelola dan pantau review dari pelanggan
                </p>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-comments"></i></div>
                <div class="stat-value"><?php echo $stats['total_reviews']; ?></div>
                <div class="stat-label">Total Reviews</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-star"></i></div>
                <div class="stat-value"><?php echo $stats['avg_rating']; ?></div>
                <div class="stat-label">Rating Rata-rata</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-trophy"></i></div>
                <div class="stat-value"><?php echo $stats['five_star']; ?></div>
                <div class="stat-label">Bintang 5</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?php echo $stats['recent_reviews']; ?></div>
                <div class="stat-label">Review Minggu Ini</div>
            </div>
        </div>

        <!-- Reviews Section -->
        <div class="reviews-section">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                <h2><i class="fas fa-list"></i> Daftar Reviews (<?php echo count($reviews); ?>)</h2>
            </div>

            <!-- Filter Buttons -->
            <div class="filter-buttons">
                <button class="filter-btn active" onclick="filterReviews('all')">
                    <i class="fas fa-list"></i> Semua
                </button>
                <button class="filter-btn" onclick="filterReviews('5')">
                    <i class="fas fa-star"></i> 5 Bintang
                </button>
                <button class="filter-btn" onclick="filterReviews('4')">
                    <i class="fas fa-star"></i> 4 Bintang
                </button>
                <button class="filter-btn" onclick="filterReviews('3')">
                    <i class="fas fa-star"></i> 3 Bintang
                </button>
                <button class="filter-btn" onclick="filterReviews('2')">
                    <i class="fas fa-star"></i> 2 Bintang
                </button>
                <button class="filter-btn" onclick="filterReviews('1')">
                    <i class="fas fa-star"></i> 1 Bintang
                </button>
            </div>
            
            <?php if (count($reviews) > 0): ?>
                <div id="reviewsList">
                    <?php foreach ($reviews as $review): ?>
                        <div class="review-card" data-rating="<?php echo $review['rating']; ?>">
                            <div class="review-header">
                                <div class="review-info">
                                    <div class="customer-name">
                                        <i class="fas fa-user"></i> <?php echo htmlspecialchars($review['customer_name'] ?? 'Customer'); ?>
                                    </div>
                                    <div class="product-name">
                                        <i class="fas fa-box"></i> <?php echo htmlspecialchars($review['nama_produk'] ?? 'Produk Tidak Ditemukan'); ?>
                                    </div>
                                    <div class="order-number">
                                        <i class="fas fa-receipt"></i> Order: <?php echo htmlspecialchars($review['order_number'] ?? 'N/A'); ?>
                                    </div>
                                </div>
                                <?php if (!empty($review['product_image'])): ?>
                                    <img src="<?php echo htmlspecialchars($review['product_image']); ?>" 
                                         alt="<?php echo htmlspecialchars($review['nama_produk']); ?>" 
                                         class="product-image"
                                         onerror="this.style.display='none'">
                                <?php endif; ?>
                            </div>
                            
                            <div class="rating-stars">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star star <?php echo $i <= $review['rating'] ? '' : 'empty'; ?>"></i>
                                <?php endfor; ?>
                                <span style="margin-left: 10px; font-weight: 600; color: #8b6f47;">
                                    <?php echo $review['rating']; ?>/5
                                </span>
                            </div>
                            
                            <?php if (!empty($review['review'])): ?>
                                <div class="review-text">
                                    "<?php echo htmlspecialchars($review['review']); ?>"
                                </div>
                            <?php endif; ?>
                            
                            <div class="review-date">
                                <i class="fas fa-calendar"></i> 
                                <?php echo date('d F Y, H:i', strtotime($review['created_at'])); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-reviews">
                    <i class="fas fa-star"></i>
                    <h3>Belum Ada Reviews</h3>
                    <p>Belum ada customer yang memberikan review untuk produk Anda.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Filter reviews by rating
        function filterReviews(rating) {
            const cards = document.querySelectorAll('.review-card');
            const buttons = document.querySelectorAll('.filter-btn');
            
            // Update active button
            buttons.forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            // Filter cards
            cards.forEach(card => {
                if (rating === 'all' || card.getAttribute('data-rating') === rating) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        // Mobile menu toggle
        function toggleSidebar() {
            document.querySelector('.sidebar').classList.toggle('active');
        }

        // Add animation to stat cards on load
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });
        });
    </script>
</body>
</html>