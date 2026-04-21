<?php
session_start();
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];

$conn = get_db_connection();

// Get user data
$stmt = $conn->prepare("SELECT * FROM account WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// Get statistics
$stats = ['total_purchases' => 0, 'total_spent' => 0, 'cart_items' => 0, 'wishlist_items' => 0];

function table_has_column($conn, $table, $column) {
    $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
    if (!$res) return false;
    while ($c = $res->fetch_assoc()) {
        if ($c['Field'] === $column) return true;
    }
    return false;
}

// Total purchases count
if ($conn->query("SHOW TABLES LIKE 'orders'")->num_rows > 0) {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM orders WHERE id_account = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stats['total_purchases'] = $row['count'] ?? 0;
    $stmt->close();

    $status_filter_parts = [];
    if (table_has_column($conn, 'orders', 'payment_status')) {
        $status_filter_parts[] = "payment_status = 'paid'";
    }
    if (table_has_column($conn, 'orders', 'order_status')) {
        $status_filter_parts[] = "order_status = 'delivered'";
    }
    $status_where = !empty($status_filter_parts) ? " AND (" . implode(" OR ", $status_filter_parts) . ")" : "";
    
    if (table_has_column($conn, 'orders', 'total_price') || table_has_column($conn, 'orders', 'total')) {
        $col = table_has_column($conn, 'orders', 'total_price') ? 'total_price' : 'total';
        $query = "SELECT SUM(".$col.") as total FROM orders WHERE id_account = ?" . $status_where;
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stats['total_spent'] = $row['total'] ?? 0;
        $stmt->close();
    } else {
        if ($conn->query("SHOW TABLES LIKE 'order_items'")->num_rows > 0) {
            if (table_has_column($conn, 'order_items', 'subtotal')) {
                $oi_status_parts = [];
                if (table_has_column($conn, 'orders', 'payment_status')) {
                    $oi_status_parts[] = "o.payment_status = 'paid'";
                }
                if (table_has_column($conn, 'orders', 'order_status')) {
                    $oi_status_parts[] = "o.order_status = 'delivered'";
                }
                $oi_status_where = !empty($oi_status_parts) ? " AND (" . implode(" OR ", $oi_status_parts) . ")" : "";
                
                $query = "SELECT SUM(oi.subtotal) as total FROM order_items oi JOIN orders o ON oi.id_order = o.id_orders WHERE o.id_account = ?" . $oi_status_where;
                $stmt = $conn->prepare($query);
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stats['total_spent'] = $row['total'] ?? 0;
                $stmt->close();
            } else {
                $stmt = $conn->prepare("SELECT SUM(COALESCE(oi.unit_price, oi.harga_satuan) * COALESCE(oi.quantity, oi.jumlah, oi.qty)) as total FROM order_items oi JOIN orders o ON oi.id_order = o.id_orders WHERE o.id_account = ?");
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $stats['total_spent'] = $row['total'] ?? 0;
                $stmt->close();
            }
        }
    }
}

// Cart items
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM cart WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$cartData = $result->fetch_assoc();
$stats['cart_items'] = $cartData['count'] ?? 0;
$stmt->close();

// Wishlist items
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM wishlist WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$wishData = $result->fetch_assoc();
$stats['wishlist_items'] = $wishData['count'] ?? 0;
$stmt->close();

$conn->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $conn = get_db_connection();
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    
    $stmt = $conn->prepare("UPDATE account SET full_name = ?, email = ?, phone = ?, address = ? WHERE id_account = ?");
    $stmt->bind_param("ssssi", $full_name, $email, $phone, $address, $userId);
    
    if ($stmt->execute()) {
        $_SESSION['full_name'] = $full_name;
        $_SESSION['user_email'] = $email;
        $success = "Profile berhasil diperbarui!";
        header("Location: profile.php?success=1");
        exit;
    } else {
        $error = "Gagal memperbarui profile.";
    }
    
    $stmt->close();
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Nexus Figura Shop</title>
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .back-link {
            color: #bb773cff;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 15px;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .profile-grid {
            display: grid;
            grid-template-columns: 350px 1fr;
            gap: 25px;
        }

        .profile-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
            height: fit-content;
        }

        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 60px;
            font-weight: bold;
            margin: 0 auto 20px;
            border: 5px solid #f0f0f0;
        }

        .profile-name {
            font-size: 24px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 5px;
        }

        .profile-email {
            color: #666;
            margin-bottom: 10px;
        }

        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 20px;
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
            border-radius: 20px;
            font-weight: 600;
            margin-bottom: 20px;
        }

        .member-since {
            color: #888;
            font-size: 14px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 2px solid #f0f0f0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 25px;
        }

        .stat-item {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
        }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #bb773cff;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .stat-label {
            color: #666;
            font-size: 13px;
        }

        .profile-content {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid #f0f0f0;
        }

        .tab {
            padding: 12px 24px;
            border: none;
            background: none;
            color: #666;
            font-weight: 600;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab.active {
            color: #bb773cff;
            border-bottom-color: #bb773cff;
        }

        .tab:hover {
            color: #bb773cff;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #3e220f;
            font-weight: 600;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-input {
            width: 100%;
            padding: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s ease;
        }

        .form-input:focus {
            outline: none;
            border-color: #bb773cff;
            box-shadow: 0 0 0 3px rgba(187, 119, 60, 0.1);
        }

        .form-input:disabled {
            background: #f5f5f5;
            cursor: not-allowed;
        }

        textarea.form-input {
            min-height: 100px;
            resize: vertical;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #bb773cff;
            border: 2px solid #bb773cff;
        }

        .btn-secondary:hover {
            background: #bb773cff;
            color: white;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #4caf50;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #f44336;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
            align-items: center;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #666;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-value {
            color: #3e220f;
            font-weight: 600;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 20px;
        }

        .quick-action-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 15px;
            background: #f9f9f9;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            text-decoration: none;
            color: #3e220f;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .quick-action-btn:hover {
            background: #bb773cff;
            color: white;
            border-color: #bb773cff;
            transform: translateY(-2px);
        }

        @media (max-width: 992px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }

        @media (max-width: 768px) {
            .tabs {
                overflow-x: auto;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .quick-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="/NexusFigure/index.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Kembali ke Home
            </a>
            <h1><i class="fas fa-user"></i> Profil Saya</h1>
            <p>Kelola informasi akun dan preferensi Anda</p>
        </div>

        <div class="profile-grid">
            <!-- Sidebar Profile Card -->
            <div class="profile-card">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
                <div class="profile-name"><?php echo htmlspecialchars($user['username']); ?></div>
                <div class="profile-email"><?php echo htmlspecialchars($user['email']); ?></div>
                <div class="role-badge">
                    <?php echo ($user['role'] === 'admin' || $user['role'] === 'seller') ? '<i class="fas fa-crown"></i> Penjual' : '<i class="fas fa-shopping-bag"></i> Pembeli'; ?>
                </div>

                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-value">
                            <i class="fas fa-shopping-bag"></i> <?php echo $stats['total_purchases']; ?>
                        </div>
                        <div class="stat-label">Pesanan</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">
                            <i class="fas fa-shopping-cart"></i> <?php echo $stats['cart_items']; ?>
                        </div>
                        <div class="stat-label">Cart</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">
                            <i class="fas fa-heart"></i> <?php echo $stats['wishlist_items']; ?>
                        </div>
                        <div class="stat-label">Wishlist</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value">
                            <i class="fas fa-money-bill-wave"></i> Rp <?php echo number_format($stats['total_spent'] / 1000, 0); ?>K
                        </div>
                        <div class="stat-label">Total</div>
                    </div>
                </div>

                <div class="member-since">
                    <i class="far fa-calendar"></i> Bergabung sejak<br>
                    <strong><?php echo date('F Y', strtotime($user['created_at'] ?? 'now')); ?></strong>
                </div>
            </div>

            <!-- Main Content -->
            <div class="profile-content">
                <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> ✅ Profile berhasil diperbarui!
                    </div>
                <?php endif; ?>

                <?php if (isset($error)): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> ❌ <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <div class="tabs">
                    <button class="tab active" onclick="switchTab(event, 'info')">
                        <i class="fas fa-info-circle"></i> Informasi
                    </button>
                    <button class="tab" onclick="switchTab(event, 'edit')">
                        <i class="fas fa-edit"></i> Edit Profile
                    </button>
                    <button class="tab" onclick="switchTab(event, 'security')">
                        <i class="fas fa-lock"></i> Keamanan
                    </button>
                </div>

                <!-- Info Tab -->
                <div class="tab-content active" id="info">
                    <h2 style="margin-bottom: 20px; color: #3e220f; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-info-circle"></i> Informasi Akun
                    </h2>
                    
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-user"></i> Username:
                        </span>
                        <span class="info-value"><?php echo htmlspecialchars($user['username']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-user-tag"></i> Nama Lengkap:
                        </span>
                        <span class="info-value"><?php echo htmlspecialchars($user['full_name'] ?? '-'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-envelope"></i> Email:
                        </span>
                        <span class="info-value"><?php echo htmlspecialchars($user['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-phone"></i> Telepon:
                        </span>
                        <span class="info-value"><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-map-marker-alt"></i> Alamat:
                        </span>
                        <span class="info-value"><?php echo htmlspecialchars($user['address'] ?? '-'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">
                            <i class="fas fa-user-tag"></i> Role:
                        </span>
                        <span class="info-value"><?php echo ucfirst($user['role']); ?></span>
                    </div>

                    <div class="quick-actions">
                        <a href="/NexusFigure/pages/cart.php" class="quick-action-btn">
                            <i class="fas fa-shopping-cart"></i>
                            <span>Keranjang</span>
                        </a>
                        <a href="/NexusFigure/pages/wishlist.php" class="quick-action-btn">
                            <i class="fas fa-heart"></i>
                            <span>Wishlist</span>
                        </a>
                        <a href="/NexusFigure/pages/purchase-history.php" class="quick-action-btn">
                            <i class="fas fa-history"></i>
                            <span>Riwayat</span>
                        </a>
                        <a href="/NexusFigure/pages/marketplace.php" class="quick-action-btn">
                            <i class="fas fa-store"></i>
                            <span>Marketplace</span>
                        </a>
                    </div>
                </div>

                <!-- Edit Tab -->
                <div class="tab-content" id="edit">
                    <h2 style="margin-bottom: 20px; color: #3e220f; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-edit"></i> Edit Profile
                    </h2>
                    
                    <form method="POST" action="">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-user"></i> Username
                            </label>
                            <input type="text" class="form-input" value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                            <small style="color: #888; display: flex; align-items: center; gap: 5px; margin-top: 5px;">
                                <i class="fas fa-info-circle"></i> Username tidak dapat diubah
                            </small>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-user-tag"></i> Nama Lengkap
                            </label>
                            <input type="text" name="full_name" class="form-input" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" placeholder="Masukkan nama lengkap">
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-envelope"></i> Email
                            </label>
                            <input type="email" name="email" class="form-input" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-phone"></i> Telepon
                            </label>
                            <input type="tel" name="phone" class="form-input" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="08123456789">
                        </div>

                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-map-marker-alt"></i> Alamat Lengkap
                            </label>
                            <textarea name="address" class="form-input" placeholder="Masukkan alamat lengkap Anda"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>

                        <div style="display: flex; gap: 15px;">
                            <button type="submit" name="update_profile" class="btn btn-primary">
                                <i class="fas fa-save"></i> Simpan Perubahan
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="switchTab(event, 'info')">
                                <i class="fas fa-times"></i> Batal
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Security Tab -->
                <div class="tab-content" id="security">
                    <h2 style="margin-bottom: 20px; color: #3e220f; display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-lock"></i> Keamanan Akun
                    </h2>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i> Password Saat Ini
                        </label>
                        <input type="password" class="form-input" disabled>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i> Password Baru
                        </label>
                        <input type="password" class="form-input" disabled>
                    </div>

                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i> Konfirmasi Password Baru
                        </label>
                        <input type="password" class="form-input" disabled>
                    </div>

                    <button class="btn btn-primary" onclick="alert('Fitur ubah password akan segera tersedia!')">
                        <i class="fas fa-lock"></i> Ubah Password
                    </button>

                    <div style="margin-top: 30px; padding-top: 30px; border-top: 2px solid #f0f0f0;">
                        <h3 style="color: #3e220f; margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-history"></i> Aktivitas Login Terakhir
                        </h3>
                        <div class="info-item">
                            <span class="info-label">
                                <i class="fas fa-clock"></i> Terakhir Login:
                            </span>
                            <span class="info-value"><?php echo date('d F Y, H:i'); ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">
                                <i class="fas fa-globe"></i> IP Address:
                            </span>
                            <span class="info-value"><?php echo $_SERVER['REMOTE_ADDR']; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function switchTab(event, tabName) {
            const contents = document.querySelectorAll('.tab-content');
            contents.forEach(content => content.classList.remove('active'));

            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));

            document.getElementById(tabName).classList.add('active');
            event.target.classList.add('active');
        }
    </script>
</body>
</html>