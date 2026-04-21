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

// Include database connection
include '../db.php';
$conn = get_db_connection();

// Get user info
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? 'Admin';
$userRole = $_SESSION['role'] ?? '';

// ==================== HANDLE ACTIONS ====================
if (isset($_GET['action']) && isset($_GET['id']) && $userRole === 'admin') {
    $action = $_GET['action'];
    $id = intval($_GET['id']);
    
    if ($action === 'block') {
        $conn->query("UPDATE account SET is_blocked = 1 WHERE id_account = $id");
        $_SESSION['message'] = 'Pelanggan berhasil diblokir';
    } elseif ($action === 'unblock') {
        $conn->query("UPDATE account SET is_blocked = 0 WHERE id_account = $id");
        $_SESSION['message'] = 'Pelanggan berhasil dibuka blokir';
    }
    
    // Redirect to clear GET parameters
    header("Location: data-pelanggan.php");
    exit;
}

// ==================== GET STATISTICS ====================
$stats = [
    'total_customers' => 0,
    'active_customers' => 0,
    'blocked_customers' => 0,
    'total_transactions' => 0
];

// 1. Total customers
$result = $conn->query("SELECT COUNT(*) as count FROM account WHERE role = 'buyer'");
$stats['total_customers'] = $result->fetch_assoc()['count'] ?? 0;

// 2. Blocked customers
$result = $conn->query("SELECT COUNT(*) as count FROM account WHERE role = 'buyer' AND is_blocked = 1");
$stats['blocked_customers'] = $result->fetch_assoc()['count'] ?? 0;

// 3. Active customers (yang pernah order dengan status COMPLETED)
$result = $conn->query("
    SELECT COUNT(DISTINCT a.id_account) AS count 
    FROM account a
    INNER JOIN orders o ON a.id_account = o.id_account
    WHERE a.role = 'buyer' 
    AND a.is_blocked = 0
    AND o.order_status IN ('completed', 'selesai', 'delivered')
");
$stats['active_customers'] = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;

// 4. Total transactions (order completed)
$result = $conn->query("
    SELECT COUNT(*) as count 
    FROM orders 
    WHERE order_status IN ('completed', 'selesai', 'delivered')
");
$stats['total_transactions'] = $result ? ($result->fetch_assoc()['count'] ?? 0) : 0;

// ==================== SEARCH & FILTER ====================
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Build WHERE conditions
$whereConditions = ["a.role = 'buyer'"];

if ($search) {
    $search_escaped = $conn->real_escape_string($search);
    $whereConditions[] = "(a.username LIKE '%$search_escaped%' 
                          OR a.full_name LIKE '%$search_escaped%' 
                          OR a.email LIKE '%$search_escaped%' 
                          OR a.phone LIKE '%$search_escaped%')";
}

if ($status_filter === 'blocked') {
    $whereConditions[] = "a.is_blocked = 1";
} elseif ($status_filter === 'active') {
    $whereConditions[] = "a.is_blocked = 0";
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

// ==================== MAIN QUERY - HANYA HITUNG ORDER COMPLETED ====================
$query = "SELECT 
            a.*,
            COUNT(CASE WHEN o.order_status IN ('completed', 'selesai', 'delivered') THEN o.id_order END) as total_orders_completed
          FROM account a
          LEFT JOIN orders o ON a.id_account = o.id_account
          $whereClause
          GROUP BY a.id_account
          ORDER BY total_orders_completed DESC, a.created_at DESC";

$customers = $conn->query($query);
$total_customers_displayed = $customers ? $customers->num_rows : 0;

// ==================== HELPER FUNCTIONS ====================
function get_customer_name($customer) {
    if (!empty($customer['full_name'])) return $customer['full_name'];
    if (!empty($customer['nama'])) return $customer['nama'];
    if (!empty($customer['username'])) return $customer['username'];
    return 'Pelanggan';
}

function get_customer_contact($customer) {
    $email = !empty($customer['email']) ? $customer['email'] : '-';
    $phone = !empty($customer['phone']) ? $customer['phone'] : 
             (!empty($customer['no_hp']) ? $customer['no_hp'] : '-');
    return ['email' => $email, 'phone' => $phone];
}

function format_date_simple($date) {
    if (empty($date) || $date == '0000-00-00 00:00:00') return '-';
    return date('d M Y', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pelanggan - Nexus Figura Shop</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* RESET & BASE */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            min-height: 100vh;
        }

        /* SIDEBAR (SAMA DENGAN DASHBOARD) */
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

        /* MAIN CONTENT */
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

        .header p {
            color: #6c757d;
            font-size: 16px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* STATS CARDS (SAMA DENGAN DASHBOARD) */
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

        /* FILTER SECTION */
        .filter-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .filter-row {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .search-input {
            flex: 1;
            min-width: 300px;
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .search-input:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 4px rgba(139, 111, 71, 0.1);
            background: white;
        }

        .status-filter {
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            font-size: 16px;
            background: #f8f9fa;
            cursor: pointer;
            transition: all 0.3s ease;
            min-width: 200px;
        }

        .status-filter:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 4px rgba(139, 111, 71, 0.1);
            background: white;
        }

        .filter-btn {
            padding: 15px 30px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            border: none;
            border-radius: 15px;
            color: white;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .filter-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(139, 111, 71, 0.3);
        }

        .reset-btn {
            padding: 15px 30px;
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            color: #2c3e50;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .reset-btn:hover {
            background: #e9ecef;
            transform: translateY(-3px);
        }

        /* TABLE SECTION */
        .table-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            overflow-x: auto;
            position: relative;
        }

        .table-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1000px;
            background: white;
        }

        thead {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        th {
            padding: 18px 15px;
            text-align: left;
            font-weight: 700;
            color: white;
            border-bottom: 2px solid rgba(255,255,255,0.2);
            white-space: nowrap;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
        }

        td {
            padding: 18px 15px;
            border-bottom: 1px solid #f0f0f0;
            color: #2c3e50;
            vertical-align: middle;
            background: white;
            transition: all 0.2s ease;
            position: relative;
        }

        tbody tr:hover {
            background: #f9f6f2 !important;
            transform: none;
            box-shadow: 0 4px 12px rgba(139, 111, 71, 0.1);
            z-index: 1;
        }

        tbody tr:hover td {
            background: #f9f6f2 !important;
            color: #2c3e50;
        }

        tbody tr:nth-child(even) {
            background: #f8f9fa;
        }

        tbody tr:nth-child(even):hover {
            background: #f9f6f2 !important;
        }

        .customer-name {
            font-weight: 700;
            color: #2c3e50;
            display: block;
            overflow: visible;
            white-space: normal;
            font-size: 16px;
        }

        .customer-email {
            font-size: 14px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 5px;
        }

        .badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 2px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 2px solid transparent;
        }

        .badge-vip {
            background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
            color: #8b6f47;
            border-color: #ffd700;
        }

        .badge-regular {
            background: linear-gradient(135deg, #e0e0e0 0%, #f0f0f0 100%);
            color: #6c757d;
            border-color: #e0e0e0;
        }

        .badge-new {
            background: linear-gradient(135deg, #a8edea 0%, #bfe9e7 100%);
            color: #2c3e50;
            border-color: #a8edea;
        }

        .badge-blocked {
            background: linear-gradient(135deg, #ffcccc 0%, #ffebee 100%);
            color: #c62828;
            border-color: #ffcccc;
        }

        .badge-active {
            background: linear-gradient(135deg, #ccffcc 0%, #e8f5e9 100%);
            color: #2e7d32;
            border-color: #ccffcc;
        }

        .order-count {
            font-weight: 600;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .action-btns {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-view {
            padding: 8px 15px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            border: none;
            border-radius: 8px;
            color: white;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .btn-view:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.3);
        }

        .btn-block {
            padding: 8px 15px;
            background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%);
            border: none;
            border-radius: 8px;
            color: #c62828;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-block:hover {
            background: linear-gradient(135deg, #ffcdd2 0%, #ef9a9a 100%);
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(244, 67, 54, 0.2);
        }

        .btn-unblock {
            padding: 8px 15px;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            border: none;
            border-radius: 8px;
            color: #2e7d32;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-unblock:hover {
            background: linear-gradient(135deg, #c8e6c9 0%, #a5d6a7 100%);
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(76, 175, 80, 0.2);
        }

        /* MESSAGE ALERT */
        .message-alert {
            padding: 15px;
            background: #d4edda;
            color: #155724;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        /* EMPTY STATE */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
            background: #f9f9f9;
            border-radius: 15px;
            border: 2px dashed #e0e0e0;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: #ddd;
        }

        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #6c757d;
        }

        /* RESPONSIVE */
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

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filter-row {
                flex-direction: column;
            }

            .search-input {
                min-width: 100%;
            }

            .table-section {
                overflow-x: scroll;
            }

            table {
                font-size: 14px;
            }

            th, td {
                padding: 12px 10px;
            }
            
            .action-btns {
                flex-direction: column;
                gap: 5px;
            }
        }
    </style>
</head>
<body>
    <!-- SIDEBAR (SAMA DENGAN DASHBOARD) -->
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
            <a href="/NexusFigure/admin/data-pelanggan.php" class="menu-item active">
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

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <!-- HEADER -->
        <div class="header">
            <div>
                <h1><i class="fas fa-users"></i> Data Pelanggan</h1>
                <p><i class="fas fa-info-circle"></i> Kelola dan pantau data pelanggan Anda</p>
            </div>
            <div style="font-size: 14px; color: #666;">
                Menampilkan <?php echo $total_customers_displayed; ?> pelanggan
            </div>
        </div>

        <!-- MESSAGE ALERT -->
        <?php if (isset($_SESSION['message'])): ?>
        <div class="message-alert">
            <span><i class="fas fa-check-circle"></i> <?php echo $_SESSION['message']; ?></span>
            <button onclick="this.parentElement.remove()">&times;</button>
        </div>
        <?php unset($_SESSION['message']); endif; ?>

        <!-- STATISTICS -->
        <div class="stats-grid">
            <div class="stat-card" onclick="window.location.href='?'">
                <div class="stat-icon"><i class="fas fa-user-friends"></i></div>
                <div class="stat-value"><?php echo $stats['total_customers']; ?></div>
                <div class="stat-label">Total Pelanggan</div>
            </div>
            
            <div class="stat-card" onclick="window.location.href='?status=active'">
                <div class="stat-icon"><i class="fas fa-star"></i></div>
                <div class="stat-value"><?php echo $stats['active_customers']; ?></div>
                <div class="stat-label">Pelanggan Aktif</div>
            </div>
            
            <div class="stat-card" onclick="window.location.href='?status=blocked'">
                <div class="stat-icon"><i class="fas fa-ban"></i></div>
                <div class="stat-value"><?php echo $stats['blocked_customers']; ?></div>
                <div class="stat-label">Pelanggan Diblokir</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-shopping-cart"></i></div>
                <div class="stat-value"><?php echo $stats['total_transactions']; ?></div>
                <div class="stat-label">Order Selesai</div>
            </div>
        </div>

        <!-- FILTER SECTION -->
        <div class="filter-section">
            <form method="GET" class="filter-row">
                <input type="text" name="search" class="search-input" 
                       placeholder="🔍 Cari nama, email, atau telepon..." 
                       value="<?php echo htmlspecialchars($search); ?>">
                
                <select name="status" class="status-filter">
                    <option value="">📋 Semua Status</option>
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>✅ Aktif</option>
                    <option value="blocked" <?php echo $status_filter === 'blocked' ? 'selected' : ''; ?>>🚫 Diblokir</option>
                </select>
                
                <button type="submit" class="filter-btn">
                    <i class="fas fa-filter"></i> Filter
                </button>
                
                <?php if ($search || $status_filter): ?>
                    <a href="data-pelanggan.php" class="reset-btn">
                        <i class="fas fa-redo"></i> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- CUSTOMER TABLE -->
        <div class="table-section">
            <h2><i class="fas fa-list"></i> Daftar Pelanggan</h2>
            <?php if ($customers && $customers->num_rows > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Pelanggan</th>
                        <th>Kontak</th>
                        <th>Bergabung</th>
                        <th>Total Pesanan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $no = 1;
                    while ($customer = $customers->fetch_assoc()): 
                        $customer_id = $customer['id_account'];
                        $customer_name = get_customer_name($customer);
                        $contact = get_customer_contact($customer);
                        
                        // HANYA ORDER COMPLETED YANG DIHITUNG
                        $total_orders = $customer['total_orders_completed'] ?? 0;
                        $is_blocked = $customer['is_blocked'] == 1;
                        
                        // Determine customer type berdasarkan total orders COMPLETED
                        if ($total_orders == 0) {
                            $customer_type = 'new';
                            $customer_type_label = 'Baru';
                        } elseif ($total_orders > 10) {
                            $customer_type = 'vip';
                            $customer_type_label = 'VIP';
                        } else {
                            $customer_type = 'regular';
                            $customer_type_label = 'Regular';
                        }
                    ?>
                    <tr>
                        <td><?php echo $no++; ?></td>
                        
                        <td>
                            <div class="customer-name">
                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($customer_name); ?>
                            </div>
                            <small style="color:#999; font-size:11px;">ID: <?php echo $customer_id; ?></small>
                        </td>
                        
                        <td>
                            <div class="customer-email">
                                <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($contact['email']); ?>
                            </div>
                            <div style="font-size: 12px; color: #6c757d; margin-top: 5px;">
                                <i class="fas fa-phone"></i> <?php echo htmlspecialchars($contact['phone']); ?>
                            </div>
                        </td>
                        
                        <td>
                            <div style="font-size: 13px; color: #666;">
                                <i class="far fa-calendar"></i> <?php echo format_date_simple($customer['created_at']); ?>
                            </div>
                        </td>
                        
                        <td>
                            <div class="order-count">
                                <i class="fas fa-check-circle" style="color:#4CAF50;"></i> 
                                <?php echo $total_orders; ?> pesanan selesai
                            </div>
                        </td>
                        
                        <td>
                            <div style="display: flex; flex-direction: column; gap: 5px; align-items: flex-start;">
                                <span class="badge badge-<?php echo $customer_type; ?>">
                                    <i class="fas fa-<?php echo $customer_type === 'vip' ? 'crown' : ($customer_type === 'regular' ? 'star' : 'user-plus'); ?>"></i>
                                    <?php echo $customer_type_label; ?>
                                </span>
                                
                                <?php if ($is_blocked): ?>
                                <span class="badge badge-blocked">
                                    <i class="fas fa-ban"></i> Diblokir
                                </span>
                                <?php else: ?>
                                <span class="badge badge-active">
                                    <i class="fas fa-check"></i> Aktif
                                </span>
                                <?php endif; ?>
                            </div>
                        </td>
                        
                        <td>
                            <div class="action-btns">
                                <a href="detail-pelanggan.php?id=<?php echo $customer_id; ?>" class="btn-view">
                                    <i class="fas fa-eye"></i> Detail
                                </a>
                                
                                <?php if ($userRole === 'admin'): ?>
                                    <?php if ($is_blocked): ?>
                                        <a href="?action=unblock&id=<?php echo $customer_id; ?>" 
                                           class="btn-unblock"
                                           onclick="return confirm('Buka blokir pelanggan ini?')">
                                            <i class="fas fa-unlock"></i> Buka
                                        </a>
                                    <?php else: ?>
                                        <a href="?action=block&id=<?php echo $customer_id; ?>" 
                                           class="btn-block"
                                           onclick="return confirm('Blokir pelanggan ini?')">
                                            <i class="fas fa-ban"></i> Blokir
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <h3>Tidak ada data pelanggan</h3>
                <p><?php echo $search ? 'Tidak ditemukan pelanggan dengan kata kunci "' . htmlspecialchars($search) . '"' : 'Belum ada pelanggan terdaftar'; ?></p>
                <?php if ($search || $status_filter): ?>
                <a href="data-pelanggan.php" class="reset-btn" style="margin-top: 15px;">
                    <i class="fas fa-redo"></i> Tampilkan Semua Pelanggan
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Simple JavaScript for better UX
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide message after 5 seconds
            setTimeout(() => {
                const message = document.querySelector('.message-alert');
                if (message) message.remove();
            }, 5000);
            
            // Confirm before blocking/unblocking
            const blockLinks = document.querySelectorAll('a[href*="action=block"], a[href*="action=unblock"]');
            blockLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    if (!confirm('Apakah Anda yakin?')) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>

<?php 
// Close database connection
if (isset($conn)) {
    $conn->close();
}
?>