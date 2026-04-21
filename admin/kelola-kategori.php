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
$conn = get_db_connection();

// Handle form submissions
$message = '';
$messageType = '';

// ADD CATEGORY
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $nama_kategori = trim($_POST['nama_kategori'] ?? '');
    $deskripsi_kategori = trim($_POST['deskripsi_kategori'] ?? '');
    $icon_kategori = trim($_POST['icon_kategori'] ?? 'fa-tag');
    $warna_kategori = trim($_POST['warna_kategori'] ?? '#8b6f47');
    
    if (empty($nama_kategori)) {
        $message = "❌ Error: Nama kategori harus diisi!";
        $messageType = "error";
    } else {
        $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, deskripsi_kategori, icon_kategori, warna_kategori, status_kategori) VALUES (?, ?, ?, ?, 'aktif')");
        $stmt->bind_param("ssss", $nama_kategori, $deskripsi_kategori, $icon_kategori, $warna_kategori);
        
        if ($stmt->execute()) {
            $message = "✅ Kategori '$nama_kategori' berhasil ditambahkan!";
            $messageType = "success";
        } else {
            $message = "❌ Gagal menambahkan kategori: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// UPDATE CATEGORY
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    $id_kategori = $_POST['id_kategori'] ?? 0;
    $nama_kategori = trim($_POST['nama_kategori'] ?? '');
    $deskripsi_kategori = trim($_POST['deskripsi_kategori'] ?? '');
    $icon_kategori = trim($_POST['icon_kategori'] ?? 'fa-tag');
    $warna_kategori = trim($_POST['warna_kategori'] ?? '#8b6f47');
    $status_kategori = $_POST['status_kategori'] ?? 'aktif';
    
    if (empty($nama_kategori)) {
        $message = "❌ Error: Nama kategori harus diisi!";
        $messageType = "error";
    } else {
        $stmt = $conn->prepare("UPDATE kategori SET nama_kategori=?, deskripsi_kategori=?, icon_kategori=?, warna_kategori=?, status_kategori=? WHERE id_kategori=?");
        $stmt->bind_param("sssssi", $nama_kategori, $deskripsi_kategori, $icon_kategori, $warna_kategori, $status_kategori, $id_kategori);
        
        if ($stmt->execute()) {
            $message = "✅ Kategori '$nama_kategori' berhasil diupdate!";
            $messageType = "success";
        } else {
            $message = "❌ Gagal mengupdate kategori: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// DELETE CATEGORY
if (isset($_GET['delete'])) {
    $id_kategori = intval($_GET['delete']);
    
    // Cek apakah kategori digunakan oleh produk
    $checkStmt = $conn->prepare("SELECT COUNT(*) as count FROM produk WHERE id_kategori = ?");
    $checkStmt->bind_param("i", $id_kategori);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $checkRow = $checkResult->fetch_assoc();
    
    if ($checkRow['count'] > 0) {
        $message = "❌ Kategori tidak dapat dihapus karena masih digunakan oleh {$checkRow['count']} produk!";
        $messageType = "error";
    } else {
        $stmt = $conn->prepare("DELETE FROM kategori WHERE id_kategori=?");
        $stmt->bind_param("i", $id_kategori);
        
        if ($stmt->execute()) {
            $message = "✅ Kategori berhasil dihapus!";
            $messageType = "success";
        } else {
            $message = "❌ Gagal menghapus kategori: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
    $checkStmt->close();
    
    header("Location: /NexusFigure/admin/kelola-kategori.php");
    exit;
}

// Get all categories with product count
$categories = [];
$result = $conn->query("
    SELECT k.*, COUNT(p.id_produk) as jumlah_produk 
    FROM kategori k 
    LEFT JOIN produk p ON k.id_kategori = p.id_kategori 
    GROUP BY k.id_kategori 
    ORDER BY k.nama_kategori ASC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }
}

// Get category for edit
$editCategory = null;
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $stmt = $conn->prepare("SELECT * FROM kategori WHERE id_kategori=?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $result = $stmt->get_result();
    $editCategory = $result->fetch_assoc();
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Kelola Kategori - Nexus Figura Shop</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%); min-height: 100vh; }
        
        /* Sidebar - sama seperti kelola-product.php */
        .sidebar { position: fixed; left: 0; top: 0; width: 280px; height: 100vh; background: #ffffff; box-shadow: 2px 0 15px rgba(0,0,0,0.1); z-index: 100; overflow-y: auto; }
        .sidebar-header { padding: 30px 20px; background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%); text-align: center; color: white; }
        .sidebar-header h2 { font-size: 24px; margin-bottom: 5px; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .sidebar-header p { font-size: 14px; opacity: 0.9; }
        .sidebar-menu { padding: 20px 0; }
        .menu-item { padding: 15px 25px; display: flex; align-items: center; gap: 15px; text-decoration: none; color: #2c3e50; transition: all 0.3s ease; border-left: 4px solid transparent; background: #ffffff; }
        .menu-item:hover, .menu-item.active { background: #f9f6f2; border-left-color: #8b6f47; padding-left: 30px; color: #8b6f47; }
        .menu-item span:first-child { font-size: 20px; width: 24px; text-align: center; }
        .menu-item span:last-child { font-weight: 600; font-size: 15px; }
        
        /* Main Content */
        .main-content { margin-left: 280px; padding: 30px; min-height: 100vh; }
        .header { background: white; padding: 25px 30px; border-radius: 20px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); margin-bottom: 30px; }
        .header h1 { color: #2c3e50; font-size: 32px; display: flex; align-items: center; gap: 15px; }
        
        /* Alert */
        .alert { padding: 15px 20px; border-radius: 15px; margin-bottom: 20px; font-weight: 600; animation: slideIn 0.3s ease; position: relative; }
        .alert.success { background: #e8f5e9; color: #2e7d32; border: 2px solid #4caf50; }
        .alert.error { background: #ffebee; color: #c62828; border: 2px solid #f44336; }
        .alert-close { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; font-size: 20px; cursor: pointer; color: inherit; opacity: 0.7; }
        @keyframes slideIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        
        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 25px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 30px; border-radius: 20px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); transition: all 0.3s ease; cursor: pointer; border: 2px solid transparent; }
        .stat-card:hover { transform: translateY(-10px); box-shadow: 0 15px 35px rgba(0,0,0,0.15); border-color: #8b6f47; }
        .stat-icon { font-size: 48px; margin-bottom: 20px; display: flex; align-items: center; justify-content: center; width: 70px; height: 70px; border-radius: 15px; background: linear-gradient(135deg, #f9f6f2 0%, #fff5e6 100%); color: #8b6f47; }
        .stat-value { font-size: 36px; font-weight: 800; color: #2c3e50; margin-bottom: 5px; }
        .stat-label { color: #6c757d; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; font-weight: 600; }
        
        /* Form Section */
        .form-section { background: white; padding: 30px; border-radius: 20px; box-shadow: 0 5px 20px rgba(0,0,0,0.1); margin-bottom: 30px; }
        .form-section h2 { color: #2c3e50; margin-bottom: 25px; font-size: 24px; display: flex; align-items: center; gap: 12px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { font-weight: 600; color: #2c3e50; font-size: 14px; display: flex; align-items: center; gap: 8px; }
        .form-group input, .form-group textarea, .form-group select { padding: 15px 20px; border: 2px solid #e0e0e0; border-radius: 12px; font-size: 16px; transition: all 0.3s ease; font-family: inherit; background: #f8f9fa; }
        .form-group input:focus, .form-group textarea:focus, .form-group select:focus { outline: none; border-color: #8b6f47; box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1); background: white; }
        .form-buttons { display: flex; gap: 15px; margin-top: 30px; flex-wrap: wrap; }
        .btn { padding: 15px 30px; border: none; border-radius: 12px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; text-decoration: none; display: inline-flex; align-items: center; gap: 10px; min-width: 180px; justify-content: center; }
        .btn-primary { background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%); color: white; }
        .btn-primary:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(139, 111, 71, 0.3); }
        .btn-secondary { background: #f8f9fa; color: #6c757d; border: 2px solid #e0e0e0; }
        .btn-secondary:hover { background: #e9ecef; border-color: #8b6f47; color: #8b6f47; }
        
        /* Table */
        .table-wrapper { overflow-x: auto; border-radius: 12px; border: 2px solid #f0f0f0; }
        .categories-table { width: 100%; border-collapse: collapse; min-width: 800px; }
        .categories-table thead { background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%); }
        .categories-table th { padding: 18px 20px; text-align: left; color: white; font-weight: 600; font-size: 14px; text-transform: uppercase; }
        .categories-table td { padding: 20px; border-bottom: 2px solid #f8f9fa; vertical-align: middle; }
        .categories-table tbody tr { transition: all 0.3s ease; background: white; }
        .categories-table tbody tr:hover { background: #f9f6f2; transform: translateX(5px); }
        .categories-table tbody tr:nth-child(even) { background: #f8f9fa; }
        .categories-table tbody tr:nth-child(even):hover { background: #f9f6f2; }
        
        /* Category Badge */
        .category-badge { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 20px; font-size: 14px; font-weight: 600; }
        .status-badge { padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .status-aktif { background: #e8f5e9; color: #2e7d32; }
        .status-nonaktif { background: #ffebee; color: #c62828; }
        
        /* Action Buttons */
        .action-buttons { display: flex; gap: 10px; }
        .btn-action { padding: 10px 18px; font-size: 14px; border-radius: 8px; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; border: none; cursor: pointer; font-weight: 600; }
        .btn-edit { background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%); color: white; }
        .btn-edit:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(33, 150, 243, 0.3); }
        .btn-delete { background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%); color: white; }
        .btn-delete:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(244, 67, 54, 0.3); }
        
        /* Color Picker */
        input[type="color"] { width: 60px; height: 40px; border: 2px solid #e0e0e0; border-radius: 8px; cursor: pointer; }
        
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-280px); }
            .main-content { margin-left: 0; padding: 15px; }
            .stats-grid { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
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
                <i class="fas fa-shield-alt"></i> <?php echo $_SESSION['role'] === 'admin' ? 'Administrator' : 'Penjual'; ?>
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
            <a href="/NexusFigure/admin/kelola-kategori.php" class="menu-item active">
                <span><i class="fa-solid fa-tags"></i></span>
                <span>Kelola Kategori</span>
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
                <h1><i class="fa-solid fa-tags"></i> Kelola Kategori</h1>
                <p style="color: #6c757d; font-size: 16px; margin-top: 5px;">
                    <i class="fas fa-info-circle"></i> Tambah, edit, dan kelola kategori produk
                </p>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert <?php echo $messageType; ?>">
                <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i> 
                <?php echo $message; ?>
                <button class="alert-close" onclick="this.parentElement.style.display='none'">&times;</button>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-tags"></i></div>
                <div class="stat-value"><?php echo count($categories); ?></div>
                <div class="stat-label">Total Kategori</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-check-circle"></i></div>
                <div class="stat-value">
                    <?php 
                    $aktif = 0;
                    foreach ($categories as $cat) {
                        if ($cat['status_kategori'] == 'aktif') $aktif++;
                    }
                    echo $aktif;
                    ?>
                </div>
                <div class="stat-label">Kategori Aktif</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-box"></i></div>
                <div class="stat-value">
                    <?php 
                    $totalProduk = 0;
                    foreach ($categories as $cat) {
                        $totalProduk += $cat['jumlah_produk'];
                    }
                    echo $totalProduk;
                    ?>
                </div>
                <div class="stat-label">Total Produk</div>
            </div>
        </div>

        <!-- Form Add/Edit Category -->
        <div class="form-section">
            <h2>
                <i class="fa-solid <?php echo $editCategory ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>"></i>
                <?php echo $editCategory ? 'Edit Kategori' : 'Tambah Kategori Baru'; ?>
            </h2>
            <form method="POST" action="/NexusFigure/admin/kelola-kategori.php">
                <input type="hidden" name="action" value="<?php echo $editCategory ? 'update' : 'add'; ?>">
                <?php if ($editCategory): ?>
                    <input type="hidden" name="id_kategori" value="<?php echo $editCategory['id_kategori']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label><i class="fa-solid fa-tag"></i> Nama Kategori *</label>
                        <input type="text" name="nama_kategori" value="<?php echo htmlspecialchars($editCategory['nama_kategori'] ?? ''); ?>" required 
                               placeholder="Contoh: Marvel, DC, Anime">
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-icons"></i> Icon (Font Awesome)</label>
                        <input type="text" name="icon_kategori" value="<?php echo htmlspecialchars($editCategory['icon_kategori'] ?? 'fa-tag'); ?>" 
                               placeholder="Contoh: fa-tag, fa-star, fa-heart">
                        <small style="color: #666; font-size: 12px;">
                            <i class="fas fa-info-circle"></i> Lihat icon di <a href="https://fontawesome.com/icons" target="_blank">fontawesome.com</a>
                        </small>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-palette"></i> Warna Kategori</label>
                        <input type="color" name="warna_kategori" value="<?php echo htmlspecialchars($editCategory['warna_kategori'] ?? '#8b6f47'); ?>">
                    </div>

                    <?php if ($editCategory): ?>
                    <div class="form-group">
                        <label><i class="fa-solid fa-toggle-on"></i> Status</label>
                        <select name="status_kategori">
                            <option value="aktif" <?php echo ($editCategory['status_kategori'] ?? 'aktif') == 'aktif' ? 'selected' : ''; ?>>Aktif</option>
                            <option value="nonaktif" <?php echo ($editCategory['status_kategori'] ?? 'aktif') == 'nonaktif' ? 'selected' : ''; ?>>Nonaktif</option>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="form-group full-width">
                        <label><i class="fa-solid fa-file-lines"></i> Deskripsi (Opsional)</label>
                        <textarea name="deskripsi_kategori" rows="3" 
                                  placeholder="Deskripsi singkat tentang kategori ini..."><?php echo htmlspecialchars($editCategory['deskripsi_kategori'] ?? ''); ?></textarea>
                    </div>
                </div>

                <div class="form-buttons">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid <?php echo $editCategory ? 'fa-floppy-disk' : 'fa-plus'; ?>"></i>
                        <?php echo $editCategory ? 'Update Kategori' : 'Tambah Kategori'; ?>
                    </button>
                    <?php if ($editCategory): ?>
                        <a href="/NexusFigure/admin/kelola-kategori.php" class="btn btn-secondary">
                            <i class="fa-solid fa-xmark"></i> Batal
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Categories List -->
        <div class="form-section">
            <h2><i class="fa-solid fa-list"></i> Daftar Kategori (<?php echo count($categories); ?>)</h2>
            
            <?php if (count($categories) > 0): ?>
                <div class="table-wrapper">
                    <table class="categories-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-hashtag"></i> ID</th>
                                <th><i class="fa-solid fa-tag"></i> Nama Kategori</th>
                                <th><i class="fa-solid fa-icons"></i> Icon</th>
                                <th><i class="fa-solid fa-palette"></i> Warna</th>
                                <th><i class="fa-solid fa-box"></i> Jumlah Produk</th>
                                <th><i class="fa-solid fa-toggle-on"></i> Status</th>
                                <th><i class="fa-solid fa-gear"></i> Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $category): ?>
                                <tr>
                                    <td><strong>#<?php echo $category['id_kategori']; ?></strong></td>
                                    <td>
                                        <div class="category-badge" style="background: <?php echo $category['warna_kategori']; ?>20; color: <?php echo $category['warna_kategori']; ?>;">
                                            <i class="fas <?php echo $category['icon_kategori']; ?>"></i>
                                            <strong><?php echo htmlspecialchars($category['nama_kategori']); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <i class="fas <?php echo $category['icon_kategori']; ?>" style="font-size: 24px; color: <?php echo $category['warna_kategori']; ?>;"></i>
                                        <code style="font-size: 11px; color: #666;"><?php echo $category['icon_kategori']; ?></code>
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <div style="width: 30px; height: 30px; background: <?php echo $category['warna_kategori']; ?>; border-radius: 5px; border: 2px solid #e0e0e0;"></div>
                                            <code style="font-size: 12px;"><?php echo $category['warna_kategori']; ?></code>
                                        </div>
                                    </td>
                                    <td>
                                        <strong style="color: #2c3e50; font-size: 16px;">
                                            <i class="fas fa-box"></i> <?php echo $category['jumlah_produk']; ?> produk
                                        </strong>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $category['status_kategori']; ?>">
                                            <i class="fas fa-<?php echo $category['status_kategori'] == 'aktif' ? 'check-circle' : 'times-circle'; ?>"></i>
                                            <?php echo ucfirst($category['status_kategori']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="/NexusFigure/admin/kelola-kategori.php?edit=<?php echo $category['id_kategori']; ?>" 
                                               class="btn-action btn-edit">
                                                <i class="fa-solid fa-pen"></i> Edit
                                            </a>
                                            <a href="/NexusFigure/admin/kelola-kategori.php?delete=<?php echo $category['id_kategori']; ?>" 
                                               class="btn-action btn-delete" 
                                               onclick="return confirm('⚠️ Yakin ingin menghapus kategori ini?\n\nKategori: <?php echo htmlspecialchars(addslashes($category['nama_kategori'])); ?>\nJumlah Produk: <?php echo $category['jumlah_produk']; ?>')">
                                                <i class="fa-solid fa-trash"></i> Hapus
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 60px 20px; background: #f8f9fa; border-radius: 15px; border: 2px dashed #e0e0e0;">
                    <div style="font-size: 64px; color: #dee2e6; margin-bottom: 20px;">
                        <i class="fa-solid fa-tags"></i>
                    </div>
                    <h3 style="margin-bottom: 10px; color: #495057; font-size: 24px;">Belum Ada Kategori</h3>
                    <p style="color: #6c757d; font-size: 16px;">Tambahkan kategori pertama Anda menggunakan form di atas!</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Auto hide alert after 5 seconds
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    if (alert.parentNode) {
                        alert.parentNode.removeChild(alert);
                    }
                }, 500);
            });
        }, 5000);

        // Smooth scroll to form when edit
        <?php if ($editCategory): ?>
            document.addEventListener('DOMContentLoaded', function() {
                document.querySelector('.form-section').scrollIntoView({ 
                    behavior: 'smooth', 
                    block: 'start' 
                });
            });
        <?php endif; ?>
    </script>
</body>
</html>
