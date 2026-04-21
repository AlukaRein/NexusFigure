<?php
session_start();
$isLoggedIn = isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true;
$username = $isLoggedIn ? $_SESSION['username'] : '';
$userEmail = $isLoggedIn ? $_SESSION['user_email'] : '';
$userRole = $isLoggedIn ? $_SESSION['role'] : '';
$userId = $isLoggedIn ? $_SESSION['user_id'] : 0;

// Get cart count
$cartCount = 0;
if ($isLoggedIn) {
    include 'db.php';
    $conn = get_db_connection();
    if ($conn) {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE id_account = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $cartCount = $row['count'];
        }
        $stmt->close();
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nexus - Tempat Jualan Figur</title>
    <link rel="stylesheet" href="/NexusFigure/style-simple.css">
    <style>
        /* User Profile Dropdown Styles */
        .user-profile {
            position: relative;
            display: inline-block;
        }

        .profile-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid rgba(255, 193, 112, 0.4);
        }

        .profile-icon:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.4);
        }

        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 50px;
            background: white;
            min-width: 250px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            z-index: 1000;
            overflow: hidden;
            border: 2px solid rgba(255, 193, 112, 0.3);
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
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
            padding: 20px;
            border-bottom: 2px solid rgba(255, 193, 112, 0.3);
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
            background: rgba(255, 255, 255, 0.2);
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
            color: #3e220f;
            transition: all 0.3s ease;
            border-bottom: 1px solid rgba(255, 193, 112, 0.2);
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: rgba(255, 193, 112, 0.1);
            padding-left: 25px;
        }

        .dropdown-item i {
            font-size: 18px;
            width: 20px;
            text-align: center;
        }

        .dropdown-item.logout {
            color: #d32f2f;
            font-weight: 600;
        }

        .dropdown-item.logout:hover {
            background: rgba(211, 47, 47, 0.1);
        }

        /* Cart Badge */
        .cart-badge {
            position: relative;
        }

        .cart-badge .badge {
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
        }

        /* Navbar adjustments */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 30px;
            background: white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .nav-buttons {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .nav-btn {
            padding: 10px 20px;
            text-decoration: none;
            color: #3e220f;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 600;
            position: relative;
        }

        .nav-btn:hover {
            background: rgba(255, 193, 112, 0.2);
        }

        .nav-btn.active {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
        }

        /* Mobile responsive */
        @media (max-width: 768px) {
            .dropdown-menu {
                min-width: 220px;
            }

            .navbar {
                flex-wrap: wrap;
                gap: 10px;
            }

            .nav-buttons {
                flex-wrap: wrap;
                gap: 10px;
            }
        }
    </style>
</head>
<body>
    
    <div class="welcome-overlay" id="welcomeOverlay">
        <div class="welcome-text">
            <?php echo $isLoggedIn ? "Selamat Datang Kembali, " . htmlspecialchars($username) . "!" : "Welcome"; ?>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="navbar">
        <div class="logo">Home</div>
        <div class="nav-buttons">
            <a href="/NexusFigure/index.php" class="nav-btn active">Home</a>
            <a href="/NexusFigure/marketplace.php" class="nav-btn">Marketplace</a>
            
            <?php if ($isLoggedIn): ?>
                <a href="/NexusFigure/cart.php" class="nav-btn cart-badge">
                    <i class="fa-solid fa-cart-plus"></i> Cart
                    <?php if ($cartCount > 0): ?>
                        <span class="badge"><?php echo $cartCount; ?></span>
                    <?php endif; ?>
                </a>
                <a href="/NexusFigure/wishlist.php" class="nav-btn"><i class="fa-solid fa-heart"></i> Wishlist</a>
                <a href="/NexusFigure/purchase-history.php" class="nav-btn"><i class="fa-solid fa-clock-rotate-left"></i> Riwayat</a>
                
                <!-- User Profile Dropdown -->
                <div class="user-profile">
                    <div class="profile-icon" onclick="toggleDropdown()">
                        <?php echo strtoupper(substr($username, 0, 1)); ?>
                    </div>
                    <div class="dropdown-menu" id="userDropdown">
                        <div class="dropdown-header">
                            <h4><?php echo htmlspecialchars($username); ?></h4>
                            <p><?php echo htmlspecialchars($userEmail); ?></p>
                            <span class="user-role">
                                <?php echo $userRole === 'admin' || $userRole === 'penjual' ? 'Penjual' : 'Pembeli'; ?>
                            </span>
                        </div>
                        
                        <?php if ($userRole === 'admin' || $userRole === 'penjual'): ?>
                            <a href="/NexusFigure/admin/dashboard.php" class="dropdown-item">
                                <i><i class="fa-solid fa-chart-column"></i></i>
                                <span>Dashboard Admin</span>
                            </a>
                            <a href="/NexusFigure/admin/products.php" class="dropdown-item">
                                <i><i class="fa-solid fa-list-check"></i></i>
                                <span>Kelola Produk</span>
                            </a>
                            <a href="/NexusFigure/admin/orders.php" class="dropdown-item">
                                <i><i class="fa-solid fa-cart-arrow-down"></i></i>
                                <span>Kelola Pesanan</span>
                            </a>
                        <?php endif; ?>
                        
                        <a href="/NexusFigure/profile.php" class="dropdown-item">
                            <i><i class="fa-solid fa-user"></i></i>
                            <span>Profil Saya</span>
                        </a>
                        <a href="/NexusFigure/settings.php" class="dropdown-item">
                            <i>⚙️</i>
                            <span>Pengaturan</span>
                        </a>
                        <a href="/NexusFigure/Account/logout.php" class="dropdown-item logout">
                            <i>⏻</i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a href="/NexusFigure/Account/login.php" class="nav-btn">Login</a>
                <a href="/NexusFigure/Account/register.php" class="nav-btn">Register</a>
            <?php endif; ?>

        </div>
    </nav>

    <!-- Main Content -->
    <main class="container">
        <h1 class="text-center">Nexus Figura Shop</h1>

        <?php if ($isLoggedIn): ?>
            <p class="text-center">
                Halo, <?php echo htmlspecialchars($username); ?>! 
                <?php if ($userRole === 'admin' || $userRole === 'penjual'): ?>
                    Kelola toko Anda dengan mudah.
                <?php else: ?>
                    Ayo belanja figur favoritmu!
                <?php endif; ?>
            </p>
        <?php else: ?>
            <p class="text-center">Masuk atau daftar untuk mulai berbelanja figur keren dari Marvel & DC!</p>
        <?php endif; ?>

        <!-- Search Bar -->
        <div class="search-container">
            <input type="text" id="searchInput" placeholder="Cari Figur..." class="form-group input">
        </div>

        <!-- Product Grid -->
        <div class="product-grid" id="productGrid">
            <!-- produk akan dimuat lewat JS -->
        </div>
    </main>

    <footer class="footer">
        <div class="footer-container">
            <div class="footer-section">
                <h3>Tentang Nexus Figura Shop</h3>
                <p>Toko Figur terpercaya untuk koleksi. Kami menawarkan produk berkualitas dan pengiriman cepat.</p>
            </div>
            <div class="footer-section">
                <h3>Contact Us</h3>
                <p>Email: <a href="mailto:support@nexusfigura.com">support@nexusfigura.com</a></p>
                <p>Phone: +62 812-3456-7890</p>
            </div>
            <div class="footer-section">
                <h3>Address</h3>
                <p>Jl. Ketintang Barat, Surabaya, Indonesia</p>
            </div>
        </div>
        <div class="footer-bottom">
            &copy; 2025 Nexus Figura Shop. All rights reserved.
        </div>
    </footer>

    <script src="/NexusFigure/script-marketplace.js"></script>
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

        window.addEventListener('load', function() {
            const overlay = document.getElementById('welcomeOverlay');
            setTimeout(() => {
                overlay.style.opacity = '0';
                setTimeout(() => {
                    overlay.style.display = 'none';
                }, 500);
            }, 2000);
        });
    </script>
</body>
</html>