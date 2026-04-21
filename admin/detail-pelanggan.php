<?php
session_start();
include '../db.php';

// Cek apakah user adalah admin/penjual
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

// Cek parameter id pelanggan
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: data-pelanggan.php");
    exit;
}

$customer_id = intval($_GET['id']);

// Handle block/unblock action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'toggle_block') {
        $conn = get_db_connection();
        if ($conn) {
            // Get current block status
            $stmt = $conn->prepare("SELECT is_blocked FROM account WHERE id_account = ?");
            $stmt->bind_param("i", $customer_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $customer_data = $result->fetch_assoc();
                $new_status = $customer_data['is_blocked'] ? 0 : 1;
                
                // Update block status
                $update_stmt = $conn->prepare("UPDATE account SET is_blocked = ?, updated_at = NOW() WHERE id_account = ?");
                $update_stmt->bind_param("ii", $new_status, $customer_id);
                if ($update_stmt->execute()) {
                    $_SESSION['flash_message'] = [
                        'type' => 'success',
                        'message' => $new_status ? 'Pelanggan berhasil diblokir!' : 'Pelanggan berhasil dibuka blokir!'
                    ];
                } else {
                    $_SESSION['flash_message'] = [
                        'type' => 'error',
                        'message' => 'Gagal mengubah status blokir!'
                    ];
                }
                $update_stmt->close();
            }
            $stmt->close();
            $conn->close();
            
            // Redirect kembali ke halaman detail
            header("Location: detail-pelanggan.php?id=" . $customer_id);
            exit;
        }
    }
}

// Ambil data pelanggan
$customer = null;
$orders_popup = [];
$orders_table = [];
$total_spent = 0;
$total_orders = 0;
$last_order_date = '-';

$conn = get_db_connection();
if ($conn) {
    // Ambil data pelanggan
    $stmt = $conn->prepare("SELECT * FROM account WHERE id_account = ? AND role = 'buyer'");
    if ($stmt) {
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $customer = $result->fetch_assoc();
            
            // Format tanggal
            $customer['created_at_formatted'] = date('d F Y H:i', strtotime($customer['created_at'] ?? ''));
            $customer['updated_at_formatted'] = date('d F Y H:i', strtotime($customer['updated_at'] ?? ''));
            
            // **PERBAIKAN 1: Hitung total pesanan yang TIDAK DIBATALKAN**
            $order_stmt = $conn->prepare("SELECT 
                COUNT(*) as total_orders, 
                SUM(total_price) as total_spent,
                MAX(created_at) as last_order_date
                FROM orders 
                WHERE id_account = ? 
                AND order_status NOT IN ('cancelled', 'dibatalkan')");
            if ($order_stmt) {
                $order_stmt->bind_param("i", $customer_id);
                $order_stmt->execute();
                $order_result = $order_stmt->get_result();
                if ($row = $order_result->fetch_assoc()) {
                    $total_orders = $row['total_orders'] ?: 0;
                    $total_spent = $row['total_spent'] ?: 0;
                    $last_order_date = $row['last_order_date'] ? date('d F Y H:i', strtotime($row['last_order_date'])) : '-';
                }
                $order_stmt->close();
            }
            
            // **PERBAIKAN 2: Ambil riwayat pesanan (hanya yang tidak dibatalkan)**
            $popup_stmt = $conn->prepare("SELECT o.*, p.nama_produk as product_name
                                         FROM orders o
                                         LEFT JOIN produk p ON o.id_produk = p.id_produk
                                         WHERE o.id_account = ?
                                         AND o.order_status NOT IN ('cancelled', 'dibatalkan')
                                         ORDER BY o.created_at DESC 
                                         LIMIT 5");
            if ($popup_stmt) {
                $popup_stmt->bind_param("i", $customer_id);
                $popup_stmt->execute();
                $popup_result = $popup_stmt->get_result();
                $orders_popup = $popup_result->fetch_all(MYSQLI_ASSOC);
                
                // Format data untuk popup
                foreach ($orders_popup as &$order) {
                    $order['created_at_formatted'] = date('d F Y H:i', strtotime($order['created_at'] ?? ''));
                    $order['total_harga_formatted'] = 'Rp ' . number_format($order['total_price'] ?? 0, 0, ',', '.');
                    
                    // Status formatting
                    switch(strtolower($order['order_status'] ?? '')) {
                        case 'pending':
                            $order['status_color'] = 'warning';
                            $order['status_text'] = 'Menunggu';
                            break;
                        case 'processing':
                            $order['status_color'] = 'info';
                            $order['status_text'] = 'Diproses';
                            break;
                        case 'shipped':
                            $order['status_color'] = 'primary';
                            $order['status_text'] = 'Dikirim';
                            break;
                        case 'delivered':
                            $order['status_color'] = 'success';
                            $order['status_text'] = 'Selesai';
                            break;
                        default:
                            $order['status_color'] = 'secondary';
                            $order['status_text'] = $order['order_status'] ?? 'Unknown';
                    }
                    
                    $order['display_id'] = '#' . str_pad($order['id_order'], 4, '0', STR_PAD_LEFT);
                    $order['product_name'] = $order['product_name'] ?? 'Produk tidak diketahui';
                }
                $popup_stmt->close();
            }
            
            // **PERBAIKAN 3: Ambil 10 pesanan terbaru (hanya yang tidak dibatalkan)**
            $table_stmt = $conn->prepare("SELECT o.*, p.nama_produk as product_name
                                         FROM orders o
                                         LEFT JOIN produk p ON o.id_produk = p.id_produk
                                         WHERE o.id_account = ?
                                         AND o.order_status NOT IN ('cancelled', 'dibatalkan')
                                         ORDER BY o.created_at DESC 
                                         LIMIT 10");
            if ($table_stmt) {
                $table_stmt->bind_param("i", $customer_id);
                $table_stmt->execute();
                $table_result = $table_stmt->get_result();
                $orders_table = $table_result->fetch_all(MYSQLI_ASSOC);
                
                // Format data untuk tabel
                foreach ($orders_table as &$order) {
                    $order['created_at_formatted'] = date('d F Y H:i', strtotime($order['created_at'] ?? ''));
                    $order['total_harga_formatted'] = 'Rp ' . number_format($order['total_price'] ?? 0, 0, ',', '.');
                    
                    // Status formatting
                    switch(strtolower($order['order_status'] ?? '')) {
                        case 'pending':
                            $order['status_color'] = 'warning';
                            $order['status_text'] = 'Menunggu';
                            break;
                        case 'processing':
                            $order['status_color'] = 'info';
                            $order['status_text'] = 'Diproses';
                            break;
                        case 'shipped':
                            $order['status_color'] = 'primary';
                            $order['status_text'] = 'Dikirim';
                            break;
                        case 'delivered':
                            $order['status_color'] = 'success';
                            $order['status_text'] = 'Selesai';
                            break;
                        default:
                            $order['status_color'] = 'secondary';
                            $order['status_text'] = $order['order_status'] ?? 'Unknown';
                    }
                    
                    $order['display_id'] = '#' . str_pad($order['id_order'], 4, '0', STR_PAD_LEFT);
                    $order['product_name'] = $order['product_name'] ?? 'Produk tidak diketahui';
                }
                $table_stmt->close();
            }
            
        } else {
            header("Location: data-pelanggan.php");
            exit;
        }
        $stmt->close();
    }
    $conn->close();
} else {
    die("Koneksi database gagal.");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pelanggan - Nexus Figura Shop</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e0e0e0;
        }

        .header-left h1 {
            font-size: 28px;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .header-left p {
            color: #666;
            font-size: 14px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            padding: 10px 20px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.3);
        }

        /* Flash Message */
        .flash-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .flash-message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Main Content */
        .content {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
        }

        /* Sidebar */
        .sidebar {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            height: fit-content;
        }

        .customer-avatar {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 48px;
            color: white;
            font-weight: bold;
        }

        .customer-name {
            text-align: center;
            margin-bottom: 10px;
        }

        .customer-name h2 {
            font-size: 22px;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .customer-status {
            display: inline-block;
            padding: 5px 12px;
            background: #e8f5e9;
            color: #2e7d32;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin: 0 5px;
        }

        .customer-status.blocked {
            background: #ffebee;
            color: #c62828;
        }

        .customer-info {
            margin-top: 25px;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-icon {
            width: 36px;
            height: 36px;
            background: #f5f5f5;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            color: #bb773cff;
            font-size: 18px;
        }

        .info-content h4 {
            font-size: 12px;
            color: #888;
            margin-bottom: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-content p {
            font-size: 14px;
            color: #333;
            font-weight: 500;
        }

        /* Main Content */
        .main-content {
            display: flex;
            flex-direction: column;
            gap: 30px;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 24px;
        }

        .stat-icon.orders {
            background: rgba(33, 150, 243, 0.1);
            color: #2196f3;
        }

        .stat-icon.spent {
            background: rgba(76, 175, 80, 0.1);
            color: #4caf50;
        }

        .stat-icon.date {
            background: rgba(255, 152, 0, 0.1);
            color: #ff9800;
        }

        .stat-content h3 {
            font-size: 12px;
            color: #888;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-content .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .stat-content .stat-desc {
            font-size: 13px;
            color: #666;
        }

        /* Recent Orders */
        .orders-section {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .section-header h2 {
            font-size: 20px;
            color: #3e220f;
        }

        .view-all {
            color: #bb773cff;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: color 0.3s ease;
            cursor: pointer;
        }

        .view-all:hover {
            color: #8d6749ff;
            text-decoration: underline;
        }

        .orders-table {
            width: 100%;
            border-collapse: collapse;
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

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
        }

        .btn-danger {
            background: #ffebee;
            color: #c62828;
        }

        .btn-danger:hover {
            background: #ffcdd2;
        }

        .btn-success {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .btn-success:hover {
            background: #c8e6c9;
        }

        /* Modal/Popup Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            opacity: 0;
            transition: opacity 0.3s ease;
            backdrop-filter: blur(3px);
        }

        .modal-overlay.active {
            opacity: 1;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .modal {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 900px;
            max-height: 90vh;
            overflow: hidden;
            transform: translateY(20px);
            opacity: 0;
            transition: all 0.4s ease;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }

        .modal.active {
            transform: translateY(0);
            opacity: 1;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 25px 30px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            color: white;
        }

        .modal-header h2 {
            font-size: 22px;
            font-weight: 600;
        }

        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.3s ease;
        }

        .modal-close:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .modal-body {
            padding: 30px;
            overflow-y: auto;
            max-height: calc(90vh - 120px);
        }

        /* Responsive */
        @media (max-width: 992px) {
            .content {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .modal {
                width: 95%;
                max-height: 95vh;
            }
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .orders-table {
                display: block;
                overflow-x: auto;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 15px;
            }
            
            .sidebar, .stat-card, .orders-section {
                padding: 20px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <h1>Detail Pelanggan</h1>
                <p>Kelola informasi dan riwayat pelanggan</p>
            </div>
            <a href="data-pelanggan.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali ke Daftar Pelanggan
            </a>
        </div>

        <!-- Flash Message -->
        <?php if (isset($_SESSION['flash_message'])): ?>
        <div class="flash-message <?php echo $_SESSION['flash_message']['type'] === 'error' ? 'error' : ''; ?>">
            <?php echo $_SESSION['flash_message']['message']; ?>
        </div>
        <?php 
        unset($_SESSION['flash_message']); 
        endif; 
        ?>

        <!-- Main Content -->
        <div class="content">
            <!-- Sidebar - Customer Profile -->
            <div class="sidebar">
                <div class="customer-avatar">
                    <?php 
                    $name = $customer['username'] ?? $customer['nama'] ?? $customer['full_name'] ?? 'CU';
                    echo strtoupper(substr($name, 0, 2)); 
                    ?>
                </div>
                
                <div class="customer-name">
                    <h2><?php echo htmlspecialchars($name); ?></h2>
                    <span class="customer-status">
                        <?php 
                        if ($total_spent > 5000000) {
                            echo '<i class="fas fa-crown"></i> VIP';
                        } elseif ($total_orders > 0) {
                            echo '<i class="fas fa-check-circle"></i> Aktif';
                        } else {
                            echo '<i class="fas fa-user-plus"></i> Baru';
                        }
                        ?>
                    </span>
                    <?php if (isset($customer['is_blocked']) && $customer['is_blocked'] == 1): ?>
                    <span class="customer-status blocked">
                        <i class="fas fa-ban"></i> DIBLOKIR
                    </span>
                    <?php endif; ?>
                </div>

                <div class="customer-info">
                    <div class="info-item">
                        <div class="info-icon"><i class="fas fa-envelope"></i></div>
                        <div class="info-content">
                            <h4>Email</h4>
                            <p><?php echo htmlspecialchars($customer['email'] ?? '-'); ?></p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon"><i class="fas fa-phone"></i></div>
                        <div class="info-content">
                            <h4>Telepon</h4>
                            <p><?php echo htmlspecialchars($customer['phone'] ?? $customer['telepon'] ?? '-'); ?></p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon"><i class="fas fa-map-marker-alt"></i></div>
                        <div class="info-content">
                            <h4>Alamat</h4>
                            <p><?php echo htmlspecialchars($customer['address'] ?? $customer['alamat'] ?? '-'); ?></p>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-icon"><i class="fas fa-calendar-alt"></i></div>
                        <div class="info-content">
                            <h4>Bergabung</h4>
                            <p><?php echo $customer['created_at_formatted'] ?? '-'; ?></p>
                        </div>
                    </div>
                    
                    <!-- **PERBAIKAN 4: Tampilkan terakhir transaksi** -->
                    <div class="info-item">
                        <div class="info-icon"><i class="fas fa-shopping-cart"></i></div>
                        <div class="info-content">
                            <h4>Terakhir Transaksi</h4>
                            <p><?php echo $last_order_date; ?></p>
                        </div>
                    </div>
                </div>

                <div class="action-buttons">
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                    <form method="POST" action="" style="display: inline;">
                        <input type="hidden" name="action" value="toggle_block">
                        <button type="submit" class="btn <?php echo (isset($customer['is_blocked']) && $customer['is_blocked'] == 1) ? 'btn-success' : 'btn-danger'; ?>" 
                                onclick="return confirm('<?php echo (isset($customer['is_blocked']) && $customer['is_blocked'] == 1) ? 'Apakah Anda yakin ingin membuka blokir pelanggan ini?' : 'Apakah Anda yakin ingin memblokir pelanggan ini?'; ?>')">
                            <i class="fas <?php echo (isset($customer['is_blocked']) && $customer['is_blocked'] == 1) ? 'fa-unlock' : 'fa-ban'; ?>"></i> 
                            <?php echo (isset($customer['is_blocked']) && $customer['is_blocked'] == 1) ? 'Buka Blokir' : 'Blokir'; ?>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="main-content">
                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card" onclick="showOrderHistory()">
                        <div class="stat-icon orders"><i class="fas fa-box"></i></div>
                        <div class="stat-content">
                            <h3>Total Pesanan</h3>
                            <div class="stat-value"><?php echo $total_orders; ?></div>
                            <p class="stat-desc">Pesanan yang berhasil</p>
                        </div>
                    </div>

                    <div class="stat-card" onclick="showOrderHistory()">
                        <div class="stat-icon spent"><i class="fas fa-money-bill-wave"></i></div>
                        <div class="stat-content">
                            <h3>Total Pengeluaran</h3>
                            <div class="stat-value">Rp <?php echo number_format($total_spent, 0, ',', '.'); ?></div>
                            <p class="stat-desc">Tidak termasuk pesanan dibatalkan</p>
                        </div>
                    </div>

                    <!-- **PERBAIKAN 5: Card terakhir diupdate lebih informatif -->
                    <div class="stat-card">
                        <div class="stat-icon date"><i class="fas fa-history"></i></div>
                        <div class="stat-content">
                            <h3>Terakhir Berbelanja</h3>
                            <div class="stat-value"><?php echo $total_orders > 0 ? date('d M Y', strtotime($last_order_date)) : '-'; ?></div>
                            <p class="stat-desc"><?php echo $last_order_date; ?></p>
                        </div>
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="orders-section">
                    <div class="section-header">
                        <h2><i class="fas fa-history"></i> Riwayat Pesanan Terbaru</h2>
                        <?php if ($total_orders > 0): ?>
                        <a href="#" class="view-all" onclick="showOrderHistory()">
                            Lihat Semua <i class="fas fa-arrow-right"></i>
                        </a>
                        <?php endif; ?>
                    </div>

                    <?php if (count($orders_table) > 0): ?>
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>ID Pesanan</th>
                                    <th>Tanggal</th>
                                    <th>Produk</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders_table as $order): ?>
                                <tr>
                                    <td class="order-id"><?php echo $order['display_id']; ?></td>
                                    <td><?php echo $order['created_at_formatted']; ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($order['product_name']); ?>
                                    </td>
                                    <td><?php echo $order['total_harga_formatted']; ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $order['status_color']; ?>">
                                            <?php echo $order['status_text']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/NexusFigure/admin/detail-pesanan.php?id=<?php echo $order['id_order']; ?>" 
                                           style="color: #bb773cff; text-decoration: none; font-weight: 600;">
                                            <i class="fas fa-eye"></i> Detail
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="no-data">
                            <p><i class="fas fa-box-open"></i> Belum ada riwayat pesanan</p>
                            <p style="font-size: 13px;">Pelanggan ini belum pernah melakukan pembelian yang berhasil.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Popup untuk Riwayat Pembelian -->
    <div class="modal-overlay" id="orderHistoryModal">
        <div class="modal">
            <div class="modal-header">
                <h2><i class="fas fa-history"></i> Riwayat Pembelian</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body" id="orderHistoryContent">
                <!-- Konten akan diisi via JavaScript -->
                <div class="empty-state">
                    <i class="fas fa-spinner fa-spin"></i>
                    <h3>Memuat data...</h3>
                    <p>Sedang mengambil riwayat pembelian pelanggan</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showOrderHistory() {
            const modal = document.getElementById('orderHistoryModal');
            const content = document.getElementById('orderHistoryContent');
            
            // Tampilkan modal
            modal.classList.add('active');
            setTimeout(() => {
                modal.querySelector('.modal').classList.add('active');
            }, 10);
            
            // Cegah scroll body
            document.body.style.overflow = 'hidden';
            
            // Isi konten modal dengan data dari PHP
            const ordersData = <?php echo json_encode($orders_popup); ?>;
            const customerData = <?php echo json_encode($customer); ?>;
            const totalSpent = <?php echo $total_spent; ?>;
            const totalOrders = <?php echo $total_orders; ?>;
            
            if (ordersData.length > 0) {
                let html = `
                    <div style="margin-bottom: 25px; padding: 20px; background: #f8f9fa; border-radius: 12px;">
                        <h3 style="margin-bottom: 15px; color: #3e220f;">${customerData.username || customerData.nama || 'Pelanggan'}</h3>
                        <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                            <div>
                                <span style="font-size: 12px; color: #666;">Total Pesanan</span>
                                <div style="font-size: 24px; font-weight: 700; color: #3e220f;">${totalOrders}</div>
                            </div>
                            <div>
                                <span style="font-size: 12px; color: #666;">Total Belanja</span>
                                <div style="font-size: 24px; font-weight: 700; color: #4caf50;">Rp ${formatNumber(totalSpent)}</div>
                            </div>
                            <div>
                                <span style="font-size: 12px; color: #666;">Terakhir Transaksi</span>
                                <div style="font-size: 16px; font-weight: 600; color: #333;">${ordersData[0]?.created_at_formatted || '-'}</div>
                            </div>
                        </div>
                        <div style="margin-top: 10px; font-size: 12px; color: #666;">
                            <i class="fas fa-info-circle"></i> Hanya menampilkan pesanan yang tidak dibatalkan
                        </div>
                    </div>
                `;
                
                // Loop melalui semua pesanan
                ordersData.forEach((order, index) => {
                    html += `
                        <div style="margin-bottom: 20px; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden;">
                            <div style="background: #f8f9fa; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <strong style="color: #3e220f;">${order.display_id}</strong>
                                    <div style="font-size: 14px; color: #666; margin-top: 5px;">${order.created_at_formatted}</div>
                                </div>
                                <div>
                                    <span class="badge badge-${order.status_color}" style="margin-right: 10px;">${order.status_text}</span>
                                    <strong style="color: #3e220f;">${order.total_harga_formatted}</strong>
                                </div>
                            </div>
                            <div style="padding: 20px;">
                                <h4 style="margin-bottom: 10px; color: #666; font-size: 16px;">Produk:</h4>
                                <div style="color: #333;">${order.product_name || 'Informasi produk tidak tersedia'}</div>
                                <div style="margin-top: 15px; text-align: right;">
                                    <a href="/NexusFigure/admin/detail-pesanan.php?id=${order.id_order}" 
                                       style="background: #bb773cff; color: white; padding: 8px 16px; border-radius: 6px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fas fa-external-link-alt"></i> Lihat Detail
                                    </a>
                                </div>
                            </div>
                        </div>
                    `;
                });
                
                content.innerHTML = html;
            } else {
                content.innerHTML = `
                    <div style="text-align: center; padding: 40px 20px;">
                        <i class="fas fa-shopping-cart" style="font-size: 48px; color: #ddd; margin-bottom: 20px;"></i>
                        <h3 style="color: #666; margin-bottom: 10px;">Belum Ada Riwayat Pembelian</h3>
                        <p style="color: #888;">Pelanggan ini belum pernah melakukan pembelian yang berhasil di toko Anda.</p>
                        <p style="color: #999; font-size: 14px; margin-top: 10px;">
                            <i class="fas fa-info-circle"></i> Pesanan yang dibatalkan tidak ditampilkan
                        </p>
                    </div>
                `;
            }
        }
        
        function closeModal() {
            const modal = document.getElementById('orderHistoryModal');
            modal.classList.remove('active');
            document.body.style.overflow = 'auto';
            
            // Reset scroll modal
            document.getElementById('orderHistoryContent').scrollTop = 0;
        }
        
        // Format angka dengan pemisah ribuan
        function formatNumber(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
        
        // Tutup modal saat klik di luar
        document.getElementById('orderHistoryModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Tutup modal dengan tombol ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
        
        // Auto hide flash message setelah 5 detik
        document.addEventListener('DOMContentLoaded', function() {
            const flashMessage = document.querySelector('.flash-message');
            if (flashMessage) {
                setTimeout(() => {
                    flashMessage.style.transition = 'opacity 0.5s ease';
                    flashMessage.style.opacity = '0';
                    setTimeout(() => {
                        flashMessage.remove();
                    }, 500);
                }, 5000);
            }
        });
    </script>
</body>
</html>