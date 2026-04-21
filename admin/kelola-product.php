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
$inc_helpers = __DIR__ . '/../inc/db_helpers.php';
$helpers_loaded = false;
if (file_exists($inc_helpers)) { 
    include $inc_helpers; 
    $helpers_loaded = true; 
}
$conn = get_db_connection();

// Handle form submissions
$message = '';
$messageType = '';

// Helper: save data:image/*;base64,... to images/uploads and return web path
function save_base64_image_if_needed($dataUrl) {
    if (!is_string($dataUrl)) return $dataUrl;
    if (strpos($dataUrl, 'data:') !== 0) return $dataUrl; // not a data URL

    if (!preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,/', $dataUrl, $m)) {
        return $dataUrl; // unknown format, leave as-is
    }

    $mime = $m[1];
    $data = substr($dataUrl, strpos($dataUrl, ',') + 1);
    $decoded = base64_decode($data);
    if ($decoded === false) return $dataUrl;

    $ext = explode('/', $mime)[1];
    if ($ext === 'jpeg') $ext = 'jpg';

    $uploadsDir = __DIR__ . '/../images/uploads/';
    if (!is_dir($uploadsDir)) {
        @mkdir($uploadsDir, 0755, true);
    }

    $filename = uniqid('img_') . '.' . $ext;
    $filePath = $uploadsDir . $filename;

    if (@file_put_contents($filePath, $decoded) === false) {
        return $dataUrl; // failed to write, keep original
    }

    // return web-accessible path
    return '/NexusFigure/images/uploads/' . $filename;
}

// GET ACTIVE CATEGORIES FROM DATABASE (only show active categories)
// Sort: Others/Lainnya always at the bottom, rest alphabetically
$categories = [];
$categories_result = $conn->query("
    SELECT * FROM kategori 
    WHERE status_kategori = 'aktif' 
    ORDER BY 
        CASE 
            WHEN LOWER(nama_kategori) IN ('others', 'lainnya', 'other', 'lain-lain') THEN 1 
            ELSE 0 
        END,
        nama_kategori ASC
");
if ($categories_result && $categories_result->num_rows > 0) {
    while ($row = $categories_result->fetch_assoc()) {
        $categories[] = $row;
    }
}

// ADD PRODUCT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $nama_produk = $_POST['name'] ?? '';
    $deskripsi = $_POST['description'] ?? '';
    $harga = $_POST['price'] ?? 0;
    $stok = intval($_POST['stock'] ?? 0);
    $stokOriginal = $stok; // Simpan nilai original untuk notifikasi
    
    // VALIDASI STOK: Auto convert negatif ke 0
    if ($stok < 0) {
        $stok = 0;
    }
    $id_kategori = $_POST['category'] ?? '';
    $gambar = $_POST['image_url'] ?? '';
    
    // Validasi input
    if (empty($nama_produk) || empty($deskripsi) || empty($harga) || empty($gambar)) {
        $message = "❌ Error: Nama produk, deskripsi, harga, dan gambar harus diisi!";
        $messageType = "error";
    } elseif (empty($id_kategori) || !is_numeric($id_kategori)) {
        $message = "❌ Error: Kategori harus dipilih!";
        $messageType = "error";
    } else {
        // If user pasted a data:image base64 URL, save it to server and use saved path
        $gambar = save_base64_image_if_needed($gambar);
        
        // Cek apakah user_id ada di tabel account
        $check_sql = "SELECT id_account FROM account WHERE id_account = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $userId);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            $message = "❌ Error: Seller ID tidak valid! Silakan login ulang.";
            $messageType = "error";
        } else {
            // Sesuaikan dengan struktur database yang benar
            $stmt = $conn->prepare("INSERT INTO produk (nama_produk, deskripsi, harga, stok, id_kategori, gambar, id_seller, berat, kondisi, status, views, sold_count, rating) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 'baru', 'available', 0, 0, 0.00)");
            $stmt->bind_param("ssdiisi", $nama_produk, $deskripsi, $harga, $stok, $id_kategori, $gambar, $userId);

            if ($stmt->execute()) {
                // Cek apakah stok diubah dari negatif ke 0
                if ($stokOriginal < 0) {
                    $message = "✅ Produk berhasil ditambahkan! ⚠️ Stok negatif ($stokOriginal) telah diubah menjadi 0.";
                } else {
                    $message = "✅ Produk berhasil ditambahkan!";
                }
                $messageType = "success";
            } else {
                $message = "❌ Gagal menambahkan produk: " . $stmt->error;
                $messageType = "error";
            }
            $stmt->close();
        }
        $check_stmt->close();
    }
}

// UPDATE PRODUCT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    $id_produk = $_POST['id_produk'] ?? 0;
    $nama_produk = $_POST['name'] ?? '';
    $deskripsi = $_POST['description'] ?? '';
    $harga = $_POST['price'] ?? 0;
    $stok = intval($_POST['stock'] ?? 0);
    $stokOriginal = $stok; // Simpan nilai original untuk notifikasi
    
    // VALIDASI STOK: Auto convert negatif ke 0
    if ($stok < 0) {
        $stok = 0;
    }
    $id_kategori = $_POST['category'] ?? '';
    $gambar = $_POST['image_url'] ?? '';

    // Validasi input
    if (empty($nama_produk) || empty($deskripsi) || empty($harga) || empty($gambar)) {
        $message = "❌ Error: Nama produk, deskripsi, harga, dan gambar harus diisi!";
        $messageType = "error";
    } elseif (empty($id_kategori) || !is_numeric($id_kategori)) {
        $message = "❌ Error: Kategori harus dipilih!";
        $messageType = "error";
    } else {
        // If user pasted a data:image base64 URL, save it to server and use saved path
        $gambar = save_base64_image_if_needed($gambar);
        
        // Admin bisa update semua produk, penjual hanya produknya sendiri
        if ($_SESSION['role'] === 'admin') {
            // Admin: tidak perlu filter id_seller
            $stmt = $conn->prepare("UPDATE produk SET nama_produk=?, deskripsi=?, harga=?, stok=?, id_kategori=?, gambar=? WHERE id_produk=?");
            $stmt->bind_param("ssdiisi", $nama_produk, $deskripsi, $harga, $stok, $id_kategori, $gambar, $id_produk);
        } else {
            // Penjual: hanya bisa update produknya sendiri
            $stmt = $conn->prepare("UPDATE produk SET nama_produk=?, deskripsi=?, harga=?, stok=?, id_kategori=?, gambar=? WHERE id_produk=? AND id_seller=?");
            $stmt->bind_param("ssdiisii", $nama_produk, $deskripsi, $harga, $stok, $id_kategori, $gambar, $id_produk, $userId);
        }
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                // Cek apakah stok diubah dari negatif ke 0
                if ($stokOriginal < 0) {
                    $message = "✅ Produk berhasil diupdate! ⚠️ Stok negatif ($stokOriginal) telah diubah menjadi 0.";
                } else {
                    $message = "✅ Produk berhasil diupdate!";
                }
                $messageType = "success";
            } else {
                $message = "⚠️ Tidak ada perubahan atau produk tidak ditemukan!";
                $messageType = "error";
            }
        } else {
            $message = "❌ Gagal mengupdate produk: " . $stmt->error;
            $messageType = "error";
        }
        $stmt->close();
    }
}

// DELETE PRODUCT
if (isset($_GET['delete'])) {
    $id_produk = intval($_GET['delete']);
    
    // Hapus hanya produk milik user yang login (untuk penjual) atau semua (untuk admin)
    if ($_SESSION['role'] === 'penjual') {
        $stmt = $conn->prepare("DELETE FROM produk WHERE id_produk=? AND id_seller=?");
        $stmt->bind_param("ii", $id_produk, $userId);
    } else {
        $stmt = $conn->prepare("DELETE FROM produk WHERE id_produk=?");
        $stmt->bind_param("i", $id_produk);
    }
    
    if ($stmt->execute()) {
        $message = "✅ Produk berhasil dihapus!";
        $messageType = "success";
    } else {
        $message = "❌ Gagal menghapus produk: " . $stmt->error;
        $messageType = "error";
    }
    $stmt->close();
    header("Location: /NexusFigure/admin/kelola-product.php");
    exit;
}

// Get products based on user role with JOIN to kategori table
$products = [];
if ($_SESSION['role'] === 'admin') {
    // Admin bisa melihat semua produk dengan join kategori
    $result = $conn->query("
        SELECT p.*, k.nama_kategori, k.deskripsi as deskripsi_kategori 
        FROM produk p 
        LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
        ORDER BY p.id_produk DESC
    ");
} else {
    // Penjual hanya bisa melihat produknya sendiri dengan join kategori
    $stmt = $conn->prepare("
        SELECT p.*, k.nama_kategori, k.deskripsi as deskripsi_kategori 
        FROM produk p 
        LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
        WHERE p.id_seller = ? 
        ORDER BY p.id_produk DESC
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
}

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Pastikan nama_kategori ada, jika tidak set default
        if (!isset($row['nama_kategori'])) {
            $row['nama_kategori'] = 'Tidak ada kategori';
        }
        $products[] = $row;
    }
}

// Get product for edit (hanya jika produk milik user)
$editProduct = null;
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    
    if ($_SESSION['role'] === 'admin') {
        $stmt = $conn->prepare("
            SELECT p.*, k.nama_kategori 
            FROM produk p 
            LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
            WHERE p.id_produk=?
        ");
        $stmt->bind_param("i", $editId);
    } else {
        $stmt = $conn->prepare("
            SELECT p.*, k.nama_kategori 
            FROM produk p 
            LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
            WHERE p.id_produk=? AND p.id_seller=?
        ");
        $stmt->bind_param("ii", $editId, $userId);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $editProduct = $result->fetch_assoc();
    $stmt->close();
}

// COUNT UNIQUE CATEGORIES
$uniqueCategories = [];
foreach ($products as $product) {
    $cat = isset($product['nama_kategori']) ? $product['nama_kategori'] : 'Tidak ada kategori';
    if (!in_array($cat, $uniqueCategories)) {
        $uniqueCategories[] = $cat;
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
    <title>Kelola Produk - Nexus Figura Shop</title>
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

        /* Alert Message */
        .alert {
            padding: 15px 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            font-weight: 600;
            animation: slideIn 0.3s ease;
            position: relative;
        }

        .alert.success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #4caf50;
        }

        .alert.error {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #f44336;
        }

        .alert-close {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: inherit;
            opacity: 0.7;
        }

        .alert-close:hover {
            opacity: 1;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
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

        /* Form Section */
        .form-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .form-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            font-weight: 600;
            color: #2c3e50;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            padding: 15px 20px;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            font-family: inherit;
            background: #f8f9fa;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1);
            background: white;
        }

        .form-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-width: 180px;
            justify-content: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(139, 111, 71, 0.3);
        }

        .btn-secondary {
            background: #f8f9fa;
            color: #6c757d;
            border: 2px solid #e0e0e0;
        }

        .btn-secondary:hover {
            background: #e9ecef;
            border-color: #8b6f47;
            color: #8b6f47;
        }

        /* Products Section */
        .products-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }

        .products-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .table-wrapper {
            overflow-x: auto;
            border-radius: 12px;
            border: 2px solid #f0f0f0;
        }

        .products-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        .products-table thead {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
        }

        .products-table th {
            padding: 18px 20px;
            text-align: left;
            color: white;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .products-table td {
            padding: 20px;
            border-bottom: 2px solid #f8f9fa;
            vertical-align: middle;
        }

        .products-table tbody tr {
            transition: all 0.3s ease;
            background: white;
        }

        .products-table tbody tr:hover {
            background: #f9f6f2;
            transform: translateX(5px);
        }

        .products-table tbody tr:nth-child(even) {
            background: #f8f9fa;
        }

        .products-table tbody tr:nth-child(even):hover {
            background: #f9f6f2;
        }

        .product-image {
            width: 70px;
            height: 70px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s ease;
        }

        .product-image:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .stock-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-width: 90px;
            justify-content: center;
        }

        .stock-badge.high {
            background: #e8f5e9;
            color: #2e7d32;
            border: 2px solid #c8e6c9;
        }

        .stock-badge.medium {
            background: #fff3e0;
            color: #f57c00;
            border: 2px solid #ffe0b2;
        }

        .stock-badge.low {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #ffcdd2;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-action {
            padding: 10px 18px;
            font-size: 14px;
            border-radius: 8px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-edit {
            background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
            color: white;
        }

        .btn-edit:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(33, 150, 243, 0.3);
            background: linear-gradient(135deg, #1e88e5 0%, #1565c0 100%);
        }

        .btn-delete {
            background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
            color: white;
        }

        .btn-delete:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(244, 67, 54, 0.3);
            background: linear-gradient(135deg, #e53935 0%, #c62828 100%);
        }

        .empty-state {
            text-align: center;
            padding: 80px 20px;
            color: #6c757d;
            background: #f8f9fa;
            border-radius: 15px;
            border: 2px dashed #e0e0e0;
        }

        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 20px;
            color: #dee2e6;
        }

        .empty-state h3 {
            margin-bottom: 10px;
            color: #495057;
            font-size: 24px;
        }

        .empty-state p {
            color: #6c757d;
            font-size: 16px;
        }

        /* Product Status */
        .product-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .status-available {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .status-soldout {
            background: #ffebee;
            color: #c62828;
        }

        .status-draft {
            background: #e3f2fd;
            color: #1976d2;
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

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-buttons {
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-action {
                width: 100%;
                justify-content: center;
            }

            .products-table td, 
            .products-table th {
                padding: 12px;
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
                <i class="fas fa-shield-alt"></i> <?php echo $_SESSION['role'] === 'admin' ? 'Administrator' : 'Penjual'; ?>
            </div>
        </div>
        <div class="sidebar-menu">
            <a href="/NexusFigure/admin/dashboard.php" class="menu-item">
                <span><i class="fa-solid fa-chart-column"></i></span>
                <span>Dashboard</span>
            </a>
            <a href="/NexusFigure/admin/kelola-product.php" class="menu-item active">
                <span><i class="fa-solid fa-list-check"></i></span>
                <span>Kelola Produk</span>
            </a>
            <a href="/NexusFigure/admin/kelola-kategori.php" class="menu-item">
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
                <h1><i class="fa-solid fa-box-open"></i> Kelola Produk</h1>
                <p class="welcome-text">
                    <i class="fas fa-hand-wave"></i> Tambah, edit, dan kelola produk di marketplace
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
            <div class="stat-card" onclick="document.querySelector('.form-section').scrollIntoView({behavior: 'smooth'})">
                <div class="stat-icon"><i class="fa-solid fa-boxes-stacked"></i></div>
                <div class="stat-value"><?php echo count($products); ?></div>
                <div class="stat-label">Total Produk</div>
            </div>
            <div class="stat-card" onclick="document.querySelector('.form-section').scrollIntoView({behavior: 'smooth'})">
                <div class="stat-icon"><i class="fa-solid fa-layer-group"></i></div>
                <div class="stat-value"><?php echo count($uniqueCategories); ?></div>
                <div class="stat-label">Kategori Aktif</div>
            </div>
            <div class="stat-card" onclick="window.location.href='?status=lowstock'">
                <div class="stat-icon"><i class="fa-solid fa-exclamation-triangle"></i></div>
                <div class="stat-value">
                    <?php 
                    $lowStockCount = 0;
                    foreach ($products as $product) {
                        if ($product['stok'] <= 5) $lowStockCount++;
                    }
                    echo $lowStockCount;
                    ?>
                </div>
                <div class="stat-label">Stok Rendah</div>
            </div>
            <div class="stat-card" onclick="window.location.href='?status=outofstock'">
                <div class="stat-icon"><i class="fa-solid fa-ban"></i></div>
                <div class="stat-value">
                    <?php 
                    $outOfStockCount = 0;
                    foreach ($products as $product) {
                        if ($product['stok'] <= 0) $outOfStockCount++;
                    }
                    echo $outOfStockCount;
                    ?>
                </div>
                <div class="stat-label">Habis</div>
            </div>
        </div>

        <!-- Form Add/Edit Product -->
        <div class="form-section">
            <h2>
                <i class="fa-solid <?php echo $editProduct ? 'fa-pen-to-square' : 'fa-plus-circle'; ?>"></i>
                <?php echo $editProduct ? 'Edit Produk' : 'Tambah Produk Baru'; ?>
            </h2>
            <form method="POST" action="/NexusFigure/admin/kelola-product.php" id="productForm">
                <input type="hidden" name="action" value="<?php echo $editProduct ? 'update' : 'add'; ?>">
                <?php if ($editProduct): ?>
                    <input type="hidden" name="id_produk" value="<?php echo $editProduct['id_produk']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label><i class="fa-solid fa-tag"></i> Nama Produk *</label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($editProduct['nama_produk'] ?? ''); ?>" required 
                               placeholder="Contoh: Iron Man Mark 50" autofocus>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-folder"></i> Kategori *</label>
                        <select name="category" required>
                            <option value="">Pilih Kategori</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo $category['id_kategori']; ?>" 
                                    <?php echo (isset($editProduct['id_kategori']) && $editProduct['id_kategori'] == $category['id_kategori']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['nama_kategori']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-money-bill-wave"></i> Harga (Rp) *</label>
                        <input type="number" name="price" value="<?php echo htmlspecialchars($editProduct['harga'] ?? ''); ?>" 
                               min="0" step="1000" required placeholder="500000">
                    </div>

                    <div class="form-group">
                        <label><i class="fa-solid fa-boxes"></i> Stok *</label>
                        <input type="number" name="stock" value="<?php echo htmlspecialchars($editProduct['stok'] ?? ''); ?>" 
                               required placeholder="10" oninput="validateStock(this)" id="stockInput">
                    </div>

                    <div class="form-group full-width">
                        <label><i class="fa-solid fa-image"></i> URL Gambar *</label>
                        <textarea name="image_url" 
                                  placeholder="https://i.pinimg.com/736x/d0/fd/49/d0fd493c99bd07219fbc13cbfd65a87c.jpg" 
                                  required><?php echo htmlspecialchars($editProduct['gambar'] ?? ''); ?></textarea>
                        <small style="color: #666; font-size: 12px; display: flex; align-items: center; gap: 5px;">
                            <i class="fa-solid fa-circle-info"></i>
                            Masukkan URL gambar lengkap atau paste base64 image data (data:image/...)
                        </small>
                    </div>

                    <div class="form-group full-width">
                        <label><i class="fa-solid fa-file-lines"></i> Deskripsi *</label>
                        <textarea name="description" required 
                                  placeholder="Deskripsi lengkap produk..."><?php echo htmlspecialchars($editProduct['deskripsi'] ?? ''); ?></textarea>
                    </div>
                </div>

                <div class="form-buttons">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid <?php echo $editProduct ? 'fa-floppy-disk' : 'fa-plus'; ?>"></i>
                        <?php echo $editProduct ? 'Update Produk' : 'Tambah Produk'; ?>
                    </button>
                    <?php if ($editProduct): ?>
                        <a href="/NexusFigure/admin/kelola-product.php" class="btn btn-secondary">
                            <i class="fa-solid fa-xmark"></i> Batal
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Products List -->
        <div class="products-section">
            <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
                <h2><i class="fa-solid fa-list"></i> Daftar Produk (<?php echo count($products); ?>)</h2>
                <div style="display: flex; gap: 10px;">
                    <button onclick="printTable()" class="btn btn-secondary" style="padding: 10px 20px;">
                        <i class="fa-solid fa-print"></i> Cetak
                    </button>
                    <button onclick="exportToCSV()" class="btn btn-secondary" style="padding: 10px 20px;">
                        <i class="fa-solid fa-file-export"></i> Export
                    </button>
                </div>
            </div>
            
            <?php if (count($products) > 0): ?>
                <div class="table-wrapper">
                    <table class="products-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-hashtag"></i> ID</th>
                                <th><i class="fa-solid fa-image"></i> Gambar</th>
                                <th><i class="fa-solid fa-tag"></i> Nama Produk</th>
                                <th><i class="fa-solid fa-folder"></i> Kategori</th>
                                <th><i class="fa-solid fa-money-bill-wave"></i> Harga</th>
                                <th><i class="fa-solid fa-boxes"></i> Stok</th>
                                <th><i class="fa-solid fa-circle-info"></i> Status</th>
                                <th><i class="fa-solid fa-gear"></i> Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): 
                                $stockClass = $product['stok'] > 10 ? 'high' : ($product['stok'] > 5 ? 'medium' : 'low');
                                $statusClass = $product['stok'] > 0 ? 'available' : 'soldout';
                                $statusText = $product['stok'] > 0 ? 'Tersedia' : 'Habis';
                                $productKategori = isset($product['nama_kategori']) ? $product['nama_kategori'] : 'Tidak ada kategori';
                                
                                // Handle image URL - FIXED
                                $imageUrl = $product['gambar'];
                                if (strpos($imageUrl, 'data:image') === 0) {
                                    // If it's a base64 data URL, use it directly
                                    // Data URLs can be used as src directly
                                } elseif (!empty($imageUrl)) {
                                    // If it's a relative URL, make it absolute
                                    if (strpos($imageUrl, 'http') !== 0 && strpos($imageUrl, '/') !== 0) {
                                        $imageUrl = '/' . $imageUrl;
                                    }
                                } else {
                                    // Default placeholder image
                                    $imageUrl = 'https://i.pinimg.com/736x/d0/fd/49/d0fd493c99bd07219fbc13cbfd65a87c.jpg';
                                }
                            ?>
                                <tr>
                                    <td><strong>#<?php echo $product['id_produk']; ?></strong></td>
                                    <td>
                                        <img src="<?php echo htmlspecialchars($imageUrl); ?>" 
                                             alt="<?php echo htmlspecialchars($product['nama_produk']); ?>" 
                                             class="product-image"
                                             onerror="this.src='https://i.pinimg.com/736x/d0/fd/49/d0fd493c99bd07219fbc13cbfd65a87c.jpg'">
                                    </td>
                                    <td>
                                        <strong style="color: #2c3e50;"><?php echo htmlspecialchars($product['nama_produk']); ?></strong>
                                        <?php if (isset($product['sold_count']) && $product['sold_count'] > 0): ?>
                                            <div style="font-size: 12px; color: #4caf50; margin-top: 5px;">
                                                <i class="fa-solid fa-fire"></i> Terjual: <?php echo $product['sold_count']; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="background: #e3f2fd; color: #1976d2; padding: 5px 12px; border-radius: 15px; font-size: 12px; font-weight: 600;">
                                            <i class="fa-solid fa-tag"></i> <?php echo htmlspecialchars($productKategori); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong style="color: #2c3e50; font-size: 16px;">
                                            Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?>
                                        </strong>
                                    </td>
                                    <td>
                                        <span class="stock-badge <?php echo $stockClass; ?>">
                                            <i class="fa-solid fa-box"></i>
                                            <?php echo $product['stok']; ?> unit
                                        </span>
                                    </td>
                                    <td>
                                        <span class="product-status status-<?php echo $statusClass; ?>">
                                            <i class="fa-solid <?php echo $statusClass === 'available' ? 'fa-check-circle' : 'fa-ban'; ?>"></i>
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="/NexusFigure/admin/kelola-product.php?edit=<?php echo $product['id_produk']; ?>" 
                                               class="btn-action btn-edit">
                                                <i class="fa-solid fa-pen"></i> Edit
                                            </a>
                                            <a href="/NexusFigure/admin/kelola-product.php?delete=<?php echo $product['id_produk']; ?>" 
                                               class="btn-action btn-delete" 
                                               onclick="return confirm('⚠️ Yakin ingin menghapus produk ini?\n\nProduk: <?php echo htmlspecialchars(addslashes($product['nama_produk'])); ?>')">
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
                <div class="empty-state">
                    <div class="empty-state-icon"><i class="fa-solid fa-box-open"></i></div>
                    <h3>Belum Ada Produk</h3>
                    <p>Tambahkan produk pertama Anda menggunakan form di atas!</p>
                    <button onclick="document.querySelector('.form-section').scrollIntoView({behavior: 'smooth'})" 
                            class="btn btn-primary" style="margin-top: 20px;">
                        <i class="fa-solid fa-plus"></i> Tambah Produk Pertama
                    </button>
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
<?php if ($editProduct): ?>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelector('.form-section').scrollIntoView({ 
            behavior: 'smooth', 
            block: 'start' 
        });
    });
<?php endif; ?>

// Validasi stok secara real-time - hanya warning, tidak auto ubah
function validateStock(input) {
    var value = parseInt(input.value);
    if (!isNaN(value) && value < 0) {
        // Tampilkan warning tapi biarkan user input
        showNotification('⚠️ Stok negatif akan diubah menjadi 0 saat disimpan.', 'warning');
    }
}

// Validasi sebelum submit form - auto convert negatif ke 0
document.addEventListener('DOMContentLoaded', function() {
    console.log('Stock validation script loaded');
    var form = document.getElementById('productForm');
    console.log('Form found:', form);
    
    if (form) {
        form.addEventListener('submit', function(e) {
            console.log('Form submit triggered');
            var stockInput = this.querySelector('input[name="stock"]');
            console.log('Stock input:', stockInput);
            
            if (stockInput) {
                var stockValue = parseInt(stockInput.value);
                console.log('Stock value:', stockValue);
                
                // Jika stok negatif, ubah ke 0 dan tampilkan notifikasi
                if (!isNaN(stockValue) && stockValue < 0) {
                    e.preventDefault(); // Stop submit sementara
                    
                    var originalValue = stockValue;
                    stockInput.value = 0;
                    console.log('Stock changed from', originalValue, 'to 0');
                    
                    // Tampilkan notifikasi bahwa stok diubah
                    showNotification('⚠️ Stok negatif (' + originalValue + ') akan diubah menjadi 0.', 'warning');
                    
                    // Submit form setelah nilai diubah (delay 100ms untuk memastikan)
                    setTimeout(function() {
                        console.log('Submitting form with stock value:', stockInput.value);
                        form.submit();
                    }, 100);
                }
            }
        });
    } else {
        console.error('Form with ID productForm not found!');
    }
});

// Print table function
function printTable() {
    var printWindow = window.open('', '_blank');
    var today = new Date().toLocaleDateString('id-ID');
    
    var htmlContent = '<html>' +
        '<head>' +
        '<title>Daftar Produk - <?php echo htmlspecialchars($username); ?></title>' +
        '<style>' +
        'body { font-family: Arial, sans-serif; margin: 20px; }' +
        'h1 { color: #333; text-align: center; }' +
        '.date { text-align: center; color: #666; margin-bottom: 10px; }' +
        'table { width: 100%; border-collapse: collapse; margin-top: 20px; }' +
        'th { background: #f5f5f5; padding: 10px; border: 1px solid #ddd; text-align: left; }' +
        'td { padding: 10px; border: 1px solid #ddd; text-align: left; }' +
        '.stock-high { color: #4caf50; }' +
        '.stock-medium { color: #ff9800; }' +
        '.stock-low { color: #f44336; }' +
        '</style>' +
        '</head>' +
        '<body>' +
        '<h1>Daftar Produk</h1>' +
        '<div class="date">Tanggal: ' + today + '</div>' +
        '<table>' +
        '<thead>' +
        '<tr>' +
        '<th>ID</th>' +
        '<th>Nama Produk</th>' +
        '<th>Kategori</th>' +
        '<th>Harga</th>' +
        '<th>Stok</th>' +
        '<th>Status</th>' +
        '</tr>' +
        '</thead>' +
        '<tbody>';
    
    <?php foreach ($products as $product): 
        $stockClass = $product['stok'] > 10 ? 'high' : ($product['stok'] > 5 ? 'medium' : 'low');
        $productKategori = isset($product['nama_kategori']) ? $product['nama_kategori'] : 'Tidak ada kategori';
    ?>
        htmlContent += '<tr>' +
            '<td>#<?php echo $product['id_produk']; ?></td>' +
            '<td><?php echo htmlspecialchars($product['nama_produk']); ?></td>' +
            '<td><?php echo htmlspecialchars($productKategori); ?></td>' +
            '<td>Rp <?php echo number_format($product['harga'], 0, ",", "."); ?></td>' +
            '<td class="stock-<?php echo $stockClass; ?>"><?php echo $product['stok']; ?> unit</td>' +
            '<td><?php echo $product['stok'] > 0 ? 'Tersedia' : 'Habis'; ?></td>' +
            '</tr>';
    <?php endforeach; ?>
    
    htmlContent += '</tbody>' +
        '</table>' +
        '<script>window.print();<\/script>' +
        '</body>' +
        '</html>';
    
    printWindow.document.write(htmlContent);
    printWindow.document.close();
}

// Export to CSV function - FIXED (menggunakan data dari DOM)
function exportToCSV() {
    var csv = 'ID,Nama Produk,Kategori,Harga,Stok,Status\n';
    
    var rows = document.querySelectorAll('.products-table tbody tr');
    
    rows.forEach(function(row) {
        var cells = row.querySelectorAll('td');
        var id = cells[0].textContent.trim().replace('#', '');
        var name = cells[2].querySelector('strong').textContent.trim();
        
        // FIX: Ambil kategori dari elemen span
        var categoryElement = cells[3].querySelector('span');
        var category = categoryElement ? 
            categoryElement.textContent.trim().replace(//gi, '').trim() : // Hapus karakter icon
            'Tidak ada kategori';
        
        var price = cells[4].textContent.trim().replace('Rp ', '').replace(/\./g, '');
        var stock = cells[5].textContent.trim().replace(/[^\d]/g, '');
        var status = parseInt(stock) > 0 ? 'Tersedia' : 'Habis';
        
        // Escape double quotes
        var safeName = name.replace(/"/g, '""');
        var safeCategory = category.replace(/"/g, '""');
        
        csv += id + ',"' + safeName + '","' + safeCategory + '",' + price + ',' + stock + ',"' + status + '"\n';
    });
    
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    var url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', 'produk_<?php echo date("Y-m-d"); ?>.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    showNotification('Data berhasil diexport ke CSV!', 'success');
}

// Add animation to stat cards on load
document.addEventListener('DOMContentLoaded', function() {
    var statCards = document.querySelectorAll('.stat-card');
    statCards.forEach(function(card, index) {
        card.style.animationDelay = (index * 0.1) + 's';
    });
});

// Notification function dengan support untuk warning
function showNotification(message, type) {
    type = type || 'success';
    var notification = document.createElement('div');
    notification.className = 'notification';
    
    // Tentukan warna dan icon berdasarkan type
    var bgColor, icon;
    if (type === 'success') {
        bgColor = '#4caf50';
        icon = 'check-circle';
    } else if (type === 'warning') {
        bgColor = '#ff9800';
        icon = 'exclamation-triangle';
    } else {
        bgColor = '#f44336';
        icon = 'exclamation-circle';
    }
    
    notification.style.cssText = 
        'position: fixed;' +
        'top: 20px;' +
        'right: 20px;' +
        'background: ' + bgColor + ';' +
        'color: white;' +
        'padding: 15px 25px;' +
        'border-radius: 10px;' +
        'box-shadow: 0 5px 15px rgba(0,0,0,0.2);' +
        'z-index: 1000;' +
        'animation: slideIn 0.3s ease;' +
        'display: flex;' +
        'align-items: center;' +
        'gap: 10px;' +
        'font-weight: 600;';
    
    notification.innerHTML = '<i class="fas fa-' + icon + '"></i>' + message;
    
    document.body.appendChild(notification);
    
    setTimeout(function() {
        notification.style.animation = 'slideOut 0.3s ease';
        setTimeout(function() {
            if (notification.parentNode) {
                document.body.removeChild(notification);
            }
        }, 300);
    }, 3000);
}

// Add CSS animations for notifications
var style = document.createElement('style');
style.textContent = 
    '@keyframes slideIn {' +
    'from { transform: translateX(100%); opacity: 0; }' +
    'to { transform: translateX(0); opacity: 1; }' +
    '}' +
    '@keyframes slideOut {' +
    'from { transform: translateX(0); opacity: 1; }' +
    'to { transform: translateX(100%); opacity: 0; }' +
    '}';
document.head.appendChild(style);

// Mobile menu toggle
function toggleSidebar() {
    document.querySelector('.sidebar').classList.toggle('active');
}
</script>
</body>
</html>