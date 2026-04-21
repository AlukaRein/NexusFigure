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
$username = $_SESSION['full_name'];
$userEmail = $_SESSION['user_email'];
$userRole = $_SESSION['role'];
$conn = get_db_connection();

// Get statistics - DIPERBAIKI sesuai dengan detail-pelanggan.php
$stats = [
    'total_products' => 0,
    'total_orders' => 0,
    'total_revenue' => 0,
    'pending_orders' => 0
];

// Total products
$result = $conn->query("SELECT COUNT(*) as count FROM produk");
$stats['total_products'] = $result->fetch_assoc()['count'];

// **PERBAIKAN: Total orders (hanya yang tidak dibatalkan)**
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_status NOT IN ('cancelled', 'dibatalkan')");
$stats['total_orders'] = $result->fetch_assoc()['count'];

// **PERBAIKAN: Total revenue (hanya yang tidak dibatalkan)**
$result = $conn->query("SELECT SUM(total_price) as total FROM orders WHERE order_status NOT IN ('cancelled', 'dibatalkan')");
$row = $result->fetch_assoc();
$stats['total_revenue'] = $row['total'] ?: 0;

// **PERBAIKAN: Pending orders**
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_status = 'pending'");
$stats['pending_orders'] = $result->fetch_assoc()['count'];

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Dashboard Admin - Nexus Figura Shop</title>
    <style>
        /* [CSS sebelumnya tetap sama] */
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

        /* Quick Actions */
        .quick-actions {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .quick-actions h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .action-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .action-btn {
            padding: 25px 20px;
            background: linear-gradient(135deg, #f9f6f2 0%, #fff5e6 100%);
            border: 2px solid #e9ecef;
            border-radius: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #2c3e50;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
            justify-content: flex-start;
            text-align: left;
        }

        .action-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(139, 111, 71, 0.2);
            border-color: #8b6f47;
            background: white;
            color: #8b6f47;
        }

        .action-btn span:first-child {
            font-size: 32px;
            color: #8b6f47;
        }

        .action-btn span:last-child {
            font-size: 16px;
        }

        /* Recent Orders - STYLE DIPERBAIKI */
        .recent-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .recent-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .orders-table th {
            text-align: left;
            padding: 12px 15px;
            background: #f8f9fa;
            color: #666;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e0e0e0;
        }

        .orders-table td {
            padding: 16px 15px;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }

        .orders-table tr:hover {
            background: #f9f9f9;
        }

        .order-id {
            font-weight: 600;
            color: #3e220f;
        }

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

        .no-data {
            text-align: center;
            padding: 40px 20px;
            color: #888;
        }

        .no-data p {
            margin-bottom: 10px;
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

            .action-buttons {
                grid-template-columns: 1fr;
            }

            .orders-table {
                display: block;
                overflow-x: auto;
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
            <a href="/NexusFigure/admin/dashboard.php" class="menu-item active">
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
                <h1><i class="fas fa-tachometer-alt"></i> Dashboard Admin</h1>
                <p class="welcome-text">
                    <i class="fas fa-hand-wave"></i> Selamat datang kembali, <?php echo htmlspecialchars($username); ?>!
                </p>
            </div>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card" onclick="window.location.href='/NexusFigure/admin/kelola-product.php'">
                <div class="stat-icon"><i class="fas fa-box-open"></i></div>
                <div class="stat-value"><?php echo $stats['total_products']; ?></div>
                <div class="stat-label">Total Produk</div>
            </div>
            <div class="stat-card" onclick="window.location.href='/NexusFigure/admin/kelola-pesanan.php'">
                <div class="stat-icon"><i class="fas fa-shopping-bag"></i></div>
                <div class="stat-value"><?php echo $stats['total_orders']; ?></div>
                <div class="stat-label">Total Pesanan</div>
            </div>
            <div class="stat-card" onclick="window.location.href='/NexusFigure/admin/laporan.php'">
                <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-value">Rp <?php echo number_format($stats['total_revenue'], 0, ',', '.'); ?></div>
                <div class="stat-label">Total Pendapatan</div>
            </div>
            <div class="stat-card" onclick="window.location.href='/NexusFigure/admin/kelola-pesanan.php?status=pending'">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?php echo $stats['pending_orders']; ?></div>
                <div class="stat-label">Pesanan Pending</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
            <div class="action-buttons">
                <a href="/NexusFigure/admin/kelola-product.php?action=add" class="action-btn">
                    <span><i class="fas fa-plus-circle"></i></span>
                    <span>Tambah Produk Baru</span>
                </a>
                <a href="/NexusFigure/admin/kelola-pesanan.php" class="action-btn">
                    <span><i class="fas fa-clipboard-list"></i></span>
                    <span>Lihat Semua Pesanan</span>
                </a>
                <a href="/NexusFigure/admin/laporan.php" class="action-btn">
                    <span><i class="fas fa-chart-pie"></i></span>
                    <span>Lihat Laporan Lengkap</span>
                </a>
                <a href="/NexusFigure/pages/marketplace.php" class="action-btn">
                    <span><i class="fas fa-store-alt"></i></span>
                    <span>Kunjungi Marketplace</span>
                </a>
            </div>
        </div>

        <!-- Recent Orders - DIPERBAIKI -->
        <div class="recent-section">
            <h2><i class="fas fa-history"></i> Pesanan Terbaru</h2>
            <?php
            $conn = get_db_connection();
            // **PERBAIKAN: Ambil 5 pesanan terbaru yang tidak dibatalkan**
            $query = "SELECT o.*, p.nama_produk as product_name, a.username as customer_name
                     FROM orders o
                     LEFT JOIN produk p ON o.id_produk = p.id_produk
                     LEFT JOIN account a ON o.id_account = a.id_account
                     WHERE o.order_status NOT IN ('cancelled', 'dibatalkan')
                     ORDER BY o.created_at DESC 
                     LIMIT 5";
            
            $result = $conn->query($query);

            if ($result && $result->num_rows > 0):
            ?>
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>ID Pesanan</th>
                            <th>Tanggal</th>
                            <th>Pelanggan</th>
                            <th>Produk</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result->fetch_assoc()): 
                            // Format data sesuai dengan detail-pelanggan.php
                            $row['created_at_formatted'] = date('d F Y H:i', strtotime($row['created_at'] ?? ''));
                            $row['total_harga_formatted'] = 'Rp ' . number_format($row['total_price'] ?? 0, 0, ',', '.');
                            
                            // Status formatting
                            switch(strtolower($row['order_status'] ?? '')) {
                                case 'pending':
                                    $status_color = 'warning';
                                    $status_text = 'Menunggu';
                                    break;
                                case 'processing':
                                    $status_color = 'info';
                                    $status_text = 'Diproses';
                                    break;
                                case 'shipped':
                                    $status_color = 'primary';
                                    $status_text = 'Dikirim';
                                    break;
                                case 'delivered':
                                    $status_color = 'success';
                                    $status_text = 'Selesai';
                                    break;
                                default:
                                    $status_color = 'secondary';
                                    $status_text = $row['order_status'] ?? 'Unknown';
                            }
                            
                            $display_id = '#' . str_pad($row['id_order'], 4, '0', STR_PAD_LEFT);
                        ?>
                        <tr>
                            <td class="order-id"><?php echo $display_id; ?></td>
                            <td><?php echo $row['created_at_formatted']; ?></td>
                            <td><?php echo htmlspecialchars($row['customer_name'] ?? 'Guest'); ?></td>
                            <td><?php echo htmlspecialchars($row['product_name'] ?? 'Produk tidak diketahui'); ?></td>
                            <td><?php echo $row['total_harga_formatted']; ?></td>
                            <td>
                                <span class="badge badge-<?php echo $status_color; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="no-data">
                    <p><i class="fas fa-box-open"></i> Belum ada pesanan terbaru</p>
                    <p style="font-size: 13px;">Belum ada pesanan yang masuk.</p>
                </div>
            <?php endif; 
            $conn->close();
            ?>
        </div>
    </div>

    <script>
        // Mobile menu toggle
        function toggleSidebar() {
            document.querySelector('.sidebar').classList.toggle('active');
        }

        // Auto-refresh dashboard every 30 seconds
        setInterval(() => {
            if (!document.hidden) {
                location.reload();
            }
        }, 30000);

        // Add animation to stat cards on load
        document.addEventListener('DOMContentLoaded', function() {
            const statCards = document.querySelectorAll('.stat-card');
            statCards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
                card.classList.add('animate__animated', 'animate__fadeInUp');
            });
        });
    </script>
</body>
</html>