<?php
session_start();

// Redirect ke login jika tidak ada session
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$full_name = $_SESSION['full_name'];
$userEmail = $_SESSION['user_email'];
$userRole = $_SESSION['role'];
$userId = $_SESSION['user_id'];

// Get cart count, wishlist count, and categories
$cartCount = 0;
$wishlistCount = 0;
$categories = [];
include '../db.php';
$conn = get_db_connection();
if ($conn) {
    // Cart count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE id_account = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $cartCount = $row['count'];
    }
    $stmt->close();
    
    // Wishlist count
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM wishlist WHERE id_account = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $wishlistCount = $row['count'];
    }
    $stmt->close();
    
    // Get active categories from database
    // Sort: Others/Lainnya always at the bottom, rest alphabetically
    $result = $conn->query("
        SELECT * FROM kategori 
        WHERE status_kategori = 'aktif' 
        ORDER BY 
            CASE 
                WHEN LOWER(nama_kategori) IN ('others', 'lainnya', 'other', 'lain-lain') THEN 1 
                ELSE 0 
            END,
            nama_kategori ASC
    ");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $categories[] = $row;
        }
    }
    
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marketplace - Nexus Figura Shop</title>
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
            background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%);
            min-height: 100vh;
            transition: all 0.3s ease;
        }

        /* Navbar */
        .navbar {
            background: #ffffff;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            transition: all 0.3s ease;
        }

        .logo {
            font-size: 20px;
            font-weight: 700;
            color: #8b6f47;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo i {
            font-size: 24px;
        }

        .nav-buttons {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .nav-btn {
            padding: 10px 20px;
            text-decoration: none;
            color: #2c3e50;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 600;
            position: relative;
            background: #f8f9fa;
            border: 2px solid transparent;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-btn:hover {
            background: #e9ecef;
            transform: translateY(-2px);
        }

        .nav-btn.active {
            background: #8b6f47;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(139, 111, 71, 0.3);
        }

        /* Cart & Wishlist Badge */
        .cart-badge, .wishlist-badge {
            position: relative;
        }

        .cart-badge .badge, .wishlist-badge .badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #e74c3c;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: bold;
            animation: pulse 2s infinite;
        }

        .wishlist-badge .badge {
            background: #ff6b9d;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        /* User Profile Dropdown */
        .user-profile {
            position: relative;
            display: inline-block;
        }

        .profile-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #8b6f47;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            font-weight: bold;
            font-size: 18px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid rgba(139, 111, 71, 0.3);
        }

        .profile-icon:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.4);
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 50px;
            background: #ffffff;
            min-width: 250px;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            z-index: 1000;
            overflow: hidden;
            border: 2px solid #e9ecef;
        }

        .dropdown-menu.show {
            display: block;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-header {
            background: #8b6f47;
            color: #ffffff;
            padding: 20px;
        }

        .dropdown-header h4 {
            margin: 0 0 5px 0;
            font-size: 18px;
        }

        .dropdown-header p {
            margin: 0;
            font-size: 14px;
            opacity: 0.9;
        }

        .dropdown-header .user-role {
            display: inline-block;
            background: rgba(255, 255, 255, 0.3);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            margin-top: 8px;
            font-weight: 600;
        }

        .dropdown-item {
            padding: 15px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border-bottom: 1px solid #f0f0f0;
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: #f9f6f2;
            padding-left: 25px;
        }

        .dropdown-item i {
            width: 20px;
            text-align: center;
        }

        .dropdown-item.logout {
            color: #e74c3c;
            font-weight: 600;
        }

        .dropdown-item.logout:hover {
            background: #ffebee;
        }

        /* Container */
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        /* Header Section */
        .marketplace-header {
            text-align: center;
            margin-bottom: 40px;
            background: #ffffff;
            padding: 40px 30px;
            border-radius: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .marketplace-header h1 {
            font-size: 48px;
            color: #8b6f47;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .marketplace-header h1 i {
            font-size: 42px;
        }

        .marketplace-header p {
            font-size: 18px;
            color: #6c757d;
        }

        /* Search & Filter Section */
        .search-filter-section {
            background: #ffffff;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .search-box {
            position: relative;
            margin-bottom: 25px;
        }

        .search-box input {
            width: 100%;
            padding: 15px 50px 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 16px;
            background: #f8f9fa;
            color: #2c3e50;
            transition: all 0.3s ease;
        }

        .search-box input:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 4px rgba(139, 111, 71, 0.1);
            background: #ffffff;
        }

        .search-icon {
            position: absolute;
            right: 18px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 20px;
            color: #6c757d;
        }

        /* Filter Tabs */
        .filter-section {
            margin-bottom: 20px;
        }

        .filter-label {
            font-size: 14px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-tabs {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-tab {
            padding: 12px 24px;
            border: 2px solid #e9ecef;
            background: #f8f9fa;
            color: #2c3e50;
            border-radius: 25px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            position: relative;
            overflow: hidden;
        }

        .filter-tab::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .filter-tab:hover::before {
            left: 100%;
        }

        .filter-tab:hover {
            border-color: #8b6f47;
            background: #fff5e6;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(139, 111, 71, 0.2);
        }

        .filter-tab.active {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: #ffffff;
            border-color: #8b6f47;
            box-shadow: 0 4px 15px rgba(139, 111, 71, 0.4);
            transform: translateY(-2px);
        }

        .filter-tab i {
            font-size: 16px;
        }

        /* Sort Section */
        .sort-section {
            display: flex;
            align-items: center;
            gap: 12px;
            padding-top: 20px;
            border-top: 2px solid #f0f0f0;
        }

        .sort-label {
            font-size: 14px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        select.sort-select {
            padding: 12px 40px 12px 16px;
            border: 2px solid #e9ecef;
            background: #f8f9fa;
            color: #2c3e50;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%232c3e50' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
        }

        select.sort-select:hover {
            border-color: #8b6f47;
            background-color: #fff5e6;
        }

        select.sort-select:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1);
        }

        /* Active Filters Display */
        .active-filters {
            display: none;
            margin-top: 15px;
            padding: 15px;
            background: #fff5e6;
            border-radius: 10px;
            border-left: 4px solid #8b6f47;
        }

        .active-filters.show {
            display: block;
        }

        .active-filters-label {
            font-size: 13px;
            font-weight: 600;
            color: #8b6f47;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .active-filter-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #ffffff;
            border: 1px solid #8b6f47;
            border-radius: 20px;
            font-size: 12px;
            margin-right: 8px;
            margin-bottom: 5px;
        }

        .clear-filters-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .clear-filters-btn:hover {
            background: #c0392b;
            transform: translateY(-1px);
        }

        /* Product Grid */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .product-card {
            background: #ffffff;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            cursor: pointer;
            border: 2px solid transparent;
        }

        .product-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            border-color: #8b6f47;
        }

        .product-image {
            width: 100%;
            height: 280px;
            object-fit: cover;
            background: linear-gradient(135deg, #f5f5f5, #e0e0e0);
        }

        .product-info {
            padding: 20px;
        }

        .product-category {
            display: inline-block;
            padding: 5px 12px;
            background: #f9f6f2;
            color: #8b6f47;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
            width: fit-content;
        }

        .product-name {
            font-size: 18px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
            min-height: 50px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .product-description {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 15px;
            min-height: 40px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .product-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 2px solid #f0f0f0;
        }

        .product-price {
            font-size: 24px;
            font-weight: 700;
            color: #8b6f47;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .product-stock {
            font-size: 13px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .product-stock.low {
            color: #e74c3c;
            font-weight: 600;
        }

        /* Loading State */
        .loading {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .loading::after {
            content: '';
            display: inline-block;
            width: 50px;
            height: 50px;
            border: 5px solid #f0f0f0;
            border-top-color: #8b6f47;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-top: 20px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: #ffffff;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .empty-state h3 {
            font-size: 24px;
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .empty-state p {
            color: #6c757d;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .navbar {
                flex-wrap: wrap;
                padding: 15px;
            }

            .nav-buttons {
                flex-wrap: wrap;
                gap: 8px;
            }

            .marketplace-header h1 {
                font-size: 32px;
            }

            .marketplace-header h1 i {
                font-size: 28px;
            }

            .filter-tabs {
                gap: 8px;
            }

            .filter-tab {
                padding: 10px 16px;
                font-size: 13px;
            }

            .product-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
                gap: 15px;
            }

            .sort-section {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            select.sort-select {
                width: 100%;
            }

            .dropdown-menu {
                min-width: 200px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar">
        <div class="logo">
            <i class="fas fa-store"></i> Nexus Figura Shop
        </div>
        <div class="nav-buttons">
            <a href="/NexusFigure/index.php" class="nav-btn">
                <i class="fas fa-home"></i> Home
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="nav-btn active">
                <i class="fas fa-shopping-bag"></i> Marketplace
            </a>
            
            <?php if ($userRole !== 'admin' && $userRole !== 'penjual'): ?>
                <!-- Wishlist & Cart hanya untuk pembeli -->
                <a href="/NexusFigure/pages/wishlist.php" class="nav-btn wishlist-badge">
                    <i class="fas fa-heart"></i> Wishlist
                    <?php if ($wishlistCount > 0): ?>
                        <span class="badge" id="wishlistBadge"><?php echo $wishlistCount; ?></span>
                    <?php endif; ?>
                </a>
                <a href="/NexusFigure/pages/cart.php" class="nav-btn cart-badge">
                    <i class="fas fa-shopping-cart"></i> Cart
                    <?php if ($cartCount > 0): ?>
                        <span class="badge" id="cartBadge"><?php echo $cartCount; ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            
            <!-- User Profile Dropdown -->
            <div class="user-profile">
                <div class="profile-icon" onclick="toggleDropdown()">
                    <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                </div>
                <div class="dropdown-menu" id="userDropdown">
                    <div class="dropdown-header">
                        <h4><?php echo htmlspecialchars($full_name); ?></h4>
                        <p><?php echo htmlspecialchars($userEmail); ?></p>
                        <span class="user-role">
                            <?php echo $userRole === 'admin' || $userRole === 'penjual' ? '<i class="fas fa-store"></i> Penjual' : '<i class="fas fa-shopping-bag"></i> Pembeli'; ?>
                        </span>
                    </div>
                    
                    <?php if ($userRole === 'admin' || $userRole === 'penjual'): ?>
                        <!-- Menu untuk Admin/Penjual -->
                        <a href="/NexusFigure/admin/dashboard.php" class="dropdown-item">
                            <i class="fas fa-chart-line"></i>
                            <span>Dashboard Admin</span>
                        </a>
                        <a href="/NexusFigure/admin/kelola-product.php" class="dropdown-item">
                            <i class="fas fa-boxes"></i>
                            <span>Kelola Produk</span>
                        </a>
                        <a href="/NexusFigure/admin/kelola-pesanan.php" class="dropdown-item">
                            <i class="fas fa-clipboard-list"></i>
                            <span>Kelola Pesanan</span>
                        </a>
                    <?php else: ?>
                        <!-- Menu untuk Pembeli -->
                        <a href="/NexusFigure/pages/wishlist.php" class="dropdown-item">
                            <i class="fas fa-heart"></i>
                            <span>Wishlist</span>
                        </a>
                        <a href="/NexusFigure/pages/cart.php" class="dropdown-item">
                            <i class="fas fa-shopping-cart"></i>
                            <span>Keranjang</span>
                        </a>
                        <a href="/NexusFigure/pages/purchase-history.php" class="dropdown-item">
                            <i class="fas fa-history"></i>
                            <span>Riwayat Pembelian</span>
                        </a>
                    <?php endif; ?>
                    
                    <!-- Menu untuk semua user -->
                    <a href="/NexusFigure/pages/profile.php" class="dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>Profil Saya</span>
                    </a>
                    
                    <a href="/NexusFigure/Account/logout.php" class="dropdown-item logout">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container">
        <!-- Header -->
        <div class="marketplace-header">
            <h1><i class="fas fa-store"></i> Marketplace Figur</h1>
            <p>Temukan koleksi figur Marvel, DC, Anime, dan berbagai franchise terbaik untuk koleksi Anda!</p>
        </div>

        <!-- Search & Filter -->
        <div class="search-filter-section">
            <!-- Search Box -->
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Cari figur favorit Anda...">
                <div class="search-icon">
                    <i class="fas fa-search"></i>
                </div>
            </div>
            
            <!-- Category Filter -->
            <div class="filter-section">
                <div class="filter-label">
                    <i class="fas fa-tags"></i>
                    <span>Kategori</span>
                </div>
                <div class="filter-tabs">
                    <button class="filter-tab active" data-category="all">
                        <i class="fas fa-star"></i>
                        <span>Semua</span>
                    </button>
                    <?php foreach ($categories as $category): ?>
                        <button class="filter-tab" data-category="<?php echo htmlspecialchars($category['nama_kategori']); ?>" style="border-color: <?php echo htmlspecialchars($category['warna_kategori']); ?>20;">
                            <i class="fas <?php echo htmlspecialchars($category['icon_kategori']); ?>" style="color: <?php echo htmlspecialchars($category['warna_kategori']); ?>;"></i>
                            <span><?php echo htmlspecialchars($category['nama_kategori']); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Sort Section -->
            <div class="sort-section">
                <div class="sort-label">
                    <i class="fas fa-sort"></i>
                    <span>Urutkan:</span>
                </div>
                <select class="sort-select" id="sortSelect">
                    <option value="newest"><i class="fas fa-star"></i> Terbaru</option>
                    <option value="price-low"><i class="fas fa-money-bill-wave"></i> Harga Terendah</option>
                    <option value="price-high"><i class="fas fa-gem"></i> Harga Tertinggi</option>
                    <option value="name"><i class="fas fa-sort-alpha-down"></i> Nama A-Z</option>
                </select>
            </div>

            <!-- Active Filters Display -->
            <div class="active-filters" id="activeFilters">
                <div class="active-filters-label">
                    <i class="fas fa-filter"></i>
                    <span>Filter Aktif:</span>
                </div>
                <div id="activeFilterTags"></div>
            </div>
        </div>

        <!-- Product Grid -->
        <div class="product-grid" id="productGrid">
            <div class="loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Memuat produk...</p>
            </div>
        </div>
    </div>

    <script>
        function toggleDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('show');
        }

        window.addEventListener('click', function(e) {
            const dropdown = document.getElementById('userDropdown');
            const profileIcon = document.querySelector('.profile-icon');
            
            if (dropdown && !profileIcon.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.remove('show');
            }
        });

        // Marketplace functionality for logged-in users
        let allProducts = [];
        let currentCategory = 'all';
        let currentSearch = '';
        let currentSort = 'newest';

        // Load products from API
        async function loadProducts() {
            try {
                console.log('Loading products...');
                const response = await fetch('/NexusFigure/api/get_products.php');
                const data = await response.json();
                
                console.log('API Response:', data);
                
                if (data.success && data.products) {
                    allProducts = data.products;
                    console.log('Products loaded:', allProducts.length, 'items');
                    applyCategoryFromURL();
                    applyFilters();
                } else {
                    showEmptyState('Gagal memuat produk');
                }
            } catch (error) {
                console.error('Error loading products:', error);
                showEmptyState('Gagal memuat produk');
            }
        }

        // Apply filters and sorting
        function applyFilters() {
            let filteredProducts = [...allProducts];

            // Category filter
            if (currentCategory !== 'all') {
                filteredProducts = filteredProducts.filter(p => 
                    (p.category || p.kategori || '').toLowerCase() === currentCategory.toLowerCase()
                );
            }

            // Search filter
            if (currentSearch) {
                const searchTerm = currentSearch.toLowerCase();
                filteredProducts = filteredProducts.filter(p =>
                    (p.name || p.nama_produk || '').toLowerCase().includes(searchTerm) ||
                    (p.description || p.deskripsi || '').toLowerCase().includes(searchTerm) ||
                    (p.category || p.kategori || '').toLowerCase().includes(searchTerm)
                );
            }

            // Sorting
            filteredProducts.sort((a, b) => {
                const aPrice = a.price || a.harga || 0;
                const bPrice = b.price || b.harga || 0;
                const aName = a.name || a.nama_produk || '';
                const bName = b.name || b.nama_produk || '';
                const aId = a.id_product || a.id_produk || 0;
                const bId = b.id_product || b.id_produk || 0;

                switch(currentSort) {
                    case 'price-low': return aPrice - bPrice;
                    case 'price-high': return bPrice - aPrice;
                    case 'name': return aName.localeCompare(bName);
                    case 'popular': return bId - aId;
                    default: return bId - aId; // newest
                }
            });

            displayProducts(filteredProducts);
            updateActiveFilters();
        }

        // Update active filters display
        function updateActiveFilters() {
            const activeFiltersDiv = document.getElementById('activeFilters');
            const activeFilterTags = document.getElementById('activeFilterTags');
            
            let filterHTML = '';
            let hasFilters = false;

            if (currentCategory !== 'all') {
                filterHTML += `<span class="active-filter-tag">
                    <i class="fas fa-folder"></i> ${currentCategory}
                </span>`;
                hasFilters = true;
            }

            if (currentSearch) {
                filterHTML += `<span class="active-filter-tag">
                    <i class="fas fa-search"></i> "${currentSearch}"
                </span>`;
                hasFilters = true;
            }

            if (hasFilters) {
                filterHTML += `<button class="clear-filters-btn" onclick="clearAllFilters()">
                    <i class="fas fa-times"></i> Hapus Semua
                </button>`;
                activeFiltersDiv.classList.add('show');
            } else {
                activeFiltersDiv.classList.remove('show');
            }

            activeFilterTags.innerHTML = filterHTML;
        }

        // Clear all filters
        function clearAllFilters() {
            currentCategory = 'all';
            currentSearch = '';
            document.getElementById('searchInput').value = '';
            document.querySelectorAll('.filter-tab').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.category === 'all');
            });
            applyFilters();
        }

        // Display products in grid - FIXED VERSION
function displayProducts(products) {
    const productGrid = document.getElementById('productGrid');
    
    if (products.length === 0) {
        productGrid.innerHTML = `
            <div class="empty-state" style="grid-column: 1 / -1;">
                <h3><i class="fas fa-search"></i> Produk tidak ditemukan</h3>
                <p>Coba ubah filter atau kata kunci pencarian Anda</p>
            </div>
        `;
        return;
    }

    productGrid.innerHTML = products.map(product => {
        const productId = product.id_product || product.id_produk;
        let imageUrl = product.image_url || product.gambar || '/NexusFigure/images/placeholder.jpg';
        
        // Fix image URL
        if (imageUrl && !imageUrl.includes('http')) {
            if (!imageUrl.startsWith('/NexusFigure/')) {
                imageUrl = '/NexusFigure/' + (imageUrl.startsWith('/') ? imageUrl.substring(1) : imageUrl);
            }
        }

        const price = product.price || product.harga || 0;
        const stock = product.stock || product.stok || 0;
        const category = product.category || product.kategori || 'Uncategorized';
        const description = product.description || product.deskripsi || '';
        const productName = product.name || product.nama_produk || 'Product';

        return `
            <div class="product-card" onclick="handleProductClick(${productId})">
                <img src="${imageUrl}" alt="${productName}" class="product-image" onerror="this.src='/NexusFigure/images/placeholder.jpg'">
                <div class="product-info">
                    <span class="product-category">
                        <i class="fas fa-tag"></i> ${category}
                    </span>
                    <h3 class="product-name">${productName}</h3>
                    <p class="product-description">${description}</p>
                    <div class="product-footer">
                        <span class="product-price">
                            <i class="fas fa-tag"></i> Rp ${parseInt(price).toLocaleString('id-ID')}
                        </span>
                        <span class="product-stock ${stock < 5 ? 'low' : ''}">
                            <i class="fas fa-box${stock < 5 ? '-open' : ''}"></i>
                            ${stock > 0 ? `Stok: ${stock}` : 'Habis'}
                        </span>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

        // Handle product click - redirect to product page
        function handleProductClick(productId) {
            window.location.href = `/NexusFigure/pages/product.php?id=${productId}`;
        }

        // Show empty state
        function showEmptyState(message) {
            const productGrid = document.getElementById('productGrid');
            productGrid.innerHTML = `
                <div class="empty-state" style="grid-column: 1 / -1;">
                    <h3><i class="fas fa-exclamation-triangle"></i> ${message}</h3>
                    <p>Silakan refresh halaman atau coba lagi nanti</p>
                </div>
            `;
        }

        // Apply category from URL parameter
        function applyCategoryFromURL() {
            const urlParams = new URLSearchParams(window.location.search);
            const category = urlParams.get('category');
            
            if (category) {
                currentCategory = category;
                document.querySelectorAll('.filter-tab').forEach(btn => {
                    btn.classList.toggle('active', btn.dataset.category === category);
                });
            }
        }

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            // Load products
            loadProducts();
            
            // Category filter buttons
            document.querySelectorAll('.filter-tab').forEach(btn => {
                btn.addEventListener('click', function() {
                    document.querySelectorAll('.filter-tab').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    currentCategory = this.dataset.category;
                    applyFilters();
                });
            });

            // Search input with debounce
            let searchTimeout;
            document.getElementById('searchInput').addEventListener('input', function(e) {
                clearTimeout(searchTimeout);
                currentSearch = e.target.value;
                searchTimeout = setTimeout(() => {
                    applyFilters();
                }, 300);
            });

            // Sort select
            document.getElementById('sortSelect').addEventListener('change', function(e) {
                currentSort = e.target.value;
                applyFilters();
            });

            // Enter key in search
            document.getElementById('searchInput').addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    applyFilters();
                }
            });
        });

        // Global error handling for images
        document.addEventListener('error', function(e) {
            if (e.target.classList.contains('product-image')) {
                e.target.src = '/NexusFigure/images/placeholder.jpg';
            }
        }, true);
    </script>
</body>
</html>