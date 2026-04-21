<?php
session_start();
$isLoggedIn = isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true;
$full_name = $isLoggedIn ? $_SESSION['full_name'] : '';
$userEmail = $isLoggedIn ? $_SESSION['user_email'] : '';
$userRole = $isLoggedIn ? $_SESSION['role'] : '';
$userId = $isLoggedIn ? $_SESSION['user_id'] : 0;

// Get cart count dan wishlist count (hanya untuk pembeli)
$cartCount = 0;
$wishlistCount = 0;
$isBuyer = $isLoggedIn && ($userRole !== 'admin' && $userRole !== 'seller');

if ($isBuyer) {
    include 'db.php';
    $conn = get_db_connection();
    if ($conn) {
        // Get cart count
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE id_account = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $cartCount = $row['count'];
        }
        $stmt->close();
        
        // Get wishlist count
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM wishlist WHERE id_account = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $wishlistCount = $row['count'];
        }
        $stmt->close();
        
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus Figura - Koleksi Figur Terlengkap</title>
    <link rel="stylesheet" href="/NexusFigure/css/Nexus.css">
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
            color: #2c3e50;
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
        }

        .logo {
            font-size: 20px;
            font-weight: 700;
            color: #8b6f47;
            display: flex;
            align-items: center;
            gap: 10px;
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

        .dropdown-item.logout {
            color: #e74c3c;
            font-weight: 600;
        }

        .dropdown-item.logout:hover {
            background: #ffebee;
        }

        /* Container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        /* Hero Section */
        .hero {
            text-align: center;
            margin-bottom: 50px;
            background: #ffffff;
            padding: 80px 30px;
            border-radius: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .hero h1 {
            font-size: 56px;
            background: linear-gradient(135deg, #8b6f47, #bfe9e7);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 20px;
            line-height: 1.2;
        }

        .hero p {
            font-size: 20px;
            color: #6c757d;
            margin-bottom: 40px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.6;
        }

        .cta-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            padding: 15px 40px;
            border-radius: 12px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.3s ease;
            font-size: 16px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #8b6f47, #a67c52);
            color: #ffffff;
            border: none;
            box-shadow: 0 4px 15px rgba(139, 111, 71, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(139, 111, 71, 0.4);
        }

        .btn-secondary {
            background: transparent;
            color: #8b6f47;
            border: 2px solid #8b6f47;
        }

        .btn-secondary:hover {
            background: #8b6f47;
            color: white;
            transform: translateY(-3px);
        }

        /* Features Grid */
        .features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            margin-bottom: 50px;
        }

        .feature-card {
            background: #ffffff;
            padding: 40px 30px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            border-color: #8b6f47;
        }

        .feature-icon {
            font-size: 60px;
            margin-bottom: 20px;
            color: #8b6f47;
        }

        .feature-card h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 22px;
        }

        .feature-card p {
            color: #6c757d;
            line-height: 1.6;
            font-size: 16px;
        }

        /* How It Works */
        .how-it-works {
            margin-bottom: 50px;
        }

        .section-title {
            text-align: center;
            font-size: 32px;
            color: #2c3e50;
            margin-bottom: 40px;
        }

        .steps {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            text-align: center;
        }

        .step {
            background: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        .step-number {
            display: inline-block;
            width: 50px;
            height: 50px;
            background: #8b6f47;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 20px;
            margin-left: auto;
            margin-right: auto;
        }

        .step h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 20px;
        }

        .step p {
            color: #6c757d;
            line-height: 1.6;
        }

        /* Testimonials */
        .testimonials {
            margin-bottom: 50px;
        }

        .testimonial-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .testimonial {
            background: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        .testimonial-content {
            font-style: italic;
            color: #6c757d;
            margin-bottom: 20px;
            line-height: 1.6;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .author-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #bfe9e7, #f5d5e0);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: #8b6f47;
        }

        .author-info h4 {
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .author-info p {
            color: #6c757d;
            font-size: 14px;
        }

        /* Stats */
        .stats {
            margin-bottom: 50px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: #ffffff;
            padding: 25px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }

        .stat-icon {
            font-size: 40px;
            color: #8b6f47;
            margin-bottom: 15px;
        }

        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #6c757d;
            font-size: 14px;
        }

        /* Newsletter */
        .newsletter {
            background: #ffffff;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            text-align: center;
            margin-bottom: 50px;
        }

        .newsletter h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 28px;
        }

        .newsletter p {
            color: #6c757d;
            margin-bottom: 30px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .newsletter-form {
            display: flex;
            gap: 10px;
            max-width: 500px;
            margin: 0 auto;
        }

        .newsletter-input {
            flex: 1;
            padding: 12px 20px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 16px;
        }

        .newsletter-input:focus {
            outline: none;
            border-color: #8b6f47;
        }

        /* Footer */
        .footer {
            background: #ffffff;
            padding: 40px 30px;
            border-radius: 15px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            text-align: center;
            color: #6c757d;
        }

        .footer-links {
            display: flex;
            justify-content: center;
            gap: 30px;
            margin-bottom: 30px;
            flex-wrap: wrap;
        }

        .footer-link {
            color: #8b6f47;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }

        .footer-link:hover {
            color: #a67c52;
        }

        .copyright {
            margin-top: 20px;
            font-size: 14px;
            opacity: 0.8;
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

            .nav-btn {
                padding: 8px 15px;
                font-size: 14px;
            }

            .hero {
                padding: 50px 20px;
                margin: 15px;
            }

            .hero h1 {
                font-size: 36px;
            }

            .hero p {
                font-size: 16px;
            }

            .btn {
                padding: 12px 30px;
                font-size: 14px;
            }

            .features {
                grid-template-columns: 1fr;
                padding: 0 15px;
            }

            .steps {
                grid-template-columns: 1fr;
            }

            .newsletter-form {
                flex-direction: column;
            }
        }

        @media (max-width: 480px) {
            .hero h1 {
                font-size: 28px;
            }

            .cta-buttons {
                flex-direction: column;
                align-items: center;
            }

            .btn {
                width: 100%;
                max-width: 300px;
            }

            .feature-card {
                padding: 30px 20px;
            }

            .footer-links {
                flex-direction: column;
                gap: 15px;
            }

            .dropdown-menu {
                min-width: 200px;
                right: -50%;
                transform: translateX(50%);
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar">
        <div class="logo">
            🏛️ Nexus Figura Shop
        </div>
        <div class="nav-buttons">
            <a href="/NexusFigure/index.php" class="nav-btn active"><i class="fa-solid fa-house"></i> Home</a>
            
            <?php if ($isLoggedIn): ?>
                <a href="/NexusFigure/pages/marketplace.php" class="nav-btn"><i class="fa-solid fa-bag-shopping"></i>️ Marketplace</a>
            <?php else: ?>
                <a href="/NexusFigure/pages/marketplace-guest.php" class="nav-btn"><i class="fa-solid fa-bag-shopping"></i>️ Marketplace</a>
            <?php endif; ?>
            
            <?php if ($isLoggedIn): ?>
                
                <?php if ($isBuyer): ?>
                    <a href="/NexusFigure/pages/wishlist.php" class="nav-btn wishlist-badge">
                        <i class="fa-solid fa-heart"></i> Wishlist
                        <?php if ($wishlistCount > 0): ?>
                            <span class="badge"><?php echo $wishlistCount; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="/NexusFigure/pages/cart.php" class="nav-btn cart-badge">
                        <i class="fa-solid fa-cart-shopping"></i> Cart
                        <?php if ($cartCount > 0): ?>
                            <span class="badge"><?php echo $cartCount; ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                
                <div class="user-profile">
                    <div class="profile-icon" onclick="toggleDropdown()">
                        <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                    </div>
                    <div class="dropdown-menu" id="userDropdown">
                        <div class="dropdown-header">
                            <h4><?php echo htmlspecialchars($full_name); ?></h4>
                            <p><?php echo htmlspecialchars($userEmail); ?></p>
                            <span class="user-role">
                                <?php echo $userRole === 'admin' || $userRole === 'seller' ? '🏪 Penjual' : '<i class="fa-solid fa-bag-shopping"></i>️ Pembeli'; ?>
                            </span>
                        </div>
                        
                        <?php if ($userRole === 'admin' || $userRole === 'seller'): ?>
                            <a href="/NexusFigure/admin/dashboard.php" class="dropdown-item">
                                <span><i class="fa-solid fa-chart-column"></i></span><span>Dashboard</span>
                            </a>
                            <a href="/NexusFigure/admin/kelola-product.php" class="dropdown-item">
                                <span><i class="fa-solid fa-list-check"></i></span><span>Kelola Produk</span>
                            </a>
                            <a href="/NexusFigure/admin/kelola-pesanan.php" class="dropdown-item">
                                <span>🛒</span><span>Kelola Pesanan</span>
                            </a>
                        <?php else: ?>
                            <a href="/NexusFigure/pages/wishlist.php" class="dropdown-item">
                                <span><i class="fa-solid fa-heart"></i></span><span>Wishlist</span>
                            </a>
                            <a href="/NexusFigure/pages/cart.php" class="dropdown-item">
                                <span><i class="fa-solid fa-cart-plus"></i></span><span>Keranjang</span>
                            </a>
                            <a href="/NexusFigure/pages/purchase-history.php" class="dropdown-item">
                                <span><i class="fa-solid fa-clock-rotate-left"></i></span><span>Riwayat Pembelian</span>
                            </a>
                        <?php endif; ?>
                        
                        <a href="/NexusFigure/pages/profile.php" class="dropdown-item">
                            <span><i class="fa-solid fa-user"></i></span><span>Profil</span>
                        </a>
                        
                        <a href="/NexusFigure/Account/logout.php" class="dropdown-item logout">
                            <span>⏻</span><span>Logout</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a href="/NexusFigure/Account/login.php" class="nav-btn"><i class="fa-solid fa-arrow-right-to-bracket"></i> Login</a>
                <a href="/NexusFigure/Account/register.php" class="nav-btn"> <i class="fas fa-user-plus"></i> Register</a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container">
        <!-- Hero Section -->
        <div class="hero">
            <h1>🎭 Koleksi Figur Terlengkap</h1>
            <p>Temukan figur Marvel, DC, Anime, dan karakter populer lainnya dengan kualitas terbaik dan harga terjangkau di Nexus Figura Shop</p>
            <div class="cta-buttons">
                <?php if ($isLoggedIn): ?>
                    <a href="/NexusFigure/pages/marketplace.php" class="btn btn-primary">
                        <i class="fas fa-shopping-bag"></i> Mulai Belanja
                    </a>
                <?php else: ?>
                    <a href="/NexusFigure/pages/marketplace-guest.php" class="btn btn-primary">
                        <i class="fas fa-shopping-bag"></i> Mulai Belanja
                    </a>
                    <a href="/NexusFigure/Account/register.php" class="btn btn-secondary">
                        <i class="fas fa-user-plus"></i> Daftar Gratis
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Features -->
        <div class="features">
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-truck"></i></div>
                <h3>Pengiriman Cepat & Aman</h3>
                <p>Gratis ongkir untuk pembelian di atas Rp 500.000 dengan pengiriman ekspres ke seluruh Indonesia</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-certificate"></i></div>
                <h3>Produk 100% Original</h3>
                <p>Semua produk kami adalah barang original dengan sertifikat keaslian dan garansi resmi</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-credit-card"></i></div>
                <h3>Pembayaran Aman</h3>
                <p>Transaksi aman dengan berbagai metode pembayaran: transfer bank, e-wallet, dan kartu kredit</p>
            </div>
        </div>

        <!-- Stats -->
        

        <!-- Footer -->
        <div class="footer">
            
            <p>© <?php echo date('Y'); ?> Nexus Figura Shop. All rights reserved.</p>
            <p class="copyright">Koleksi figur terlengkap untuk para kolektor dan penggemar</p>
        </div>
    </div>

    <script>
        // Toggle dropdown menu
        function toggleDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('show');
        }

        // Close dropdown when clicking outside
        window.addEventListener('click', function(e) {
            const dropdown = document.getElementById('userDropdown');
            const profileIcon = document.querySelector('.profile-icon');
            
            if (dropdown && !profileIcon.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.remove('show');
            }
        });

        // Newsletter subscription
        document.querySelector('.btn-primary').addEventListener('click', function() {
            const email = document.querySelector('.newsletter-input').value;
            if (email && email.includes('@')) {
                alert('Terima kasih! Anda telah berlangganan newsletter Nexus Figura.');
                document.querySelector('.newsletter-input').value = '';
            } else {
                alert('Harap masukkan alamat email yang valid.');
            }
        });

        // Enter key for newsletter
        document.querySelector('.newsletter-input').addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                document.querySelector('.btn-primary').click();
            }
        });
    </script>
</body>
</html>