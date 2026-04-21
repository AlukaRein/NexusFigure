<?php
session_start();

// Proteksi: Hanya pembeli yang bisa akses
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

// Redirect admin/penjual ke dashboard
if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'penjual') {
    header("Location: /NexusFigure/admin/dashboard.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'];

// Handle wishlist actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = get_db_connection();
    
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'remove') {
            $wishlistId = $_POST['wishlist_id'];
            $stmt = $conn->prepare("DELETE FROM wishlist WHERE id_wishlist = ? AND id_account = ?");
            $stmt->bind_param("ii", $wishlistId, $userId);
            $stmt->execute();
            $stmt->close();
        } elseif ($_POST['action'] === 'add_to_cart') {
            $wishlistId = $_POST['wishlist_id'];
            // Get product from wishlist
            $stmt = $conn->prepare("SELECT id_produk FROM wishlist WHERE id_wishlist = ? AND id_account = ?");
            $stmt->bind_param("ii", $wishlistId, $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $prodId = $row['id_produk'];
                // Check if already in cart
                $stmt2 = $conn->prepare("SELECT id_cart, quantity FROM cart WHERE id_account = ? AND id_produk = ?");
                $stmt2->bind_param("ii", $userId, $prodId);
                $stmt2->execute();
                $cartResult = $stmt2->get_result();
                
                if ($cartResult->num_rows > 0) {
                    // Update quantity
                    $cartRow = $cartResult->fetch_assoc();
                    $newQty = $cartRow['quantity'] + 1;
                    $stmt3 = $conn->prepare("UPDATE cart SET quantity = ? WHERE id_cart = ?");
                    $stmt3->bind_param("ii", $newQty, $cartRow['id_cart']);
                    $stmt3->execute();
                    $stmt3->close();
                } else {
                    // Add to cart
                    $stmt3 = $conn->prepare("INSERT INTO cart (id_account, id_produk, quantity) VALUES (?, ?, 1)");
                    $stmt3->bind_param("ii", $userId, $prodId);
                    $stmt3->execute();
                    $stmt3->close();
                }
                $stmt2->close();
            }
            $stmt->close();
        }
    }
    $conn->close();
    header("Location: wishlist.php");
    exit;
}

// Get wishlist items
$conn = get_db_connection();
$wishlistItems = [];

$query = "SELECT w.id_wishlist, p.id_produk, p.nama_produk, p.harga, p.stok, p.gambar, p.kategori 
          FROM wishlist w 
          JOIN produk p ON w.id_produk = p.id_produk 
          WHERE w.id_account = ?
          ORDER BY w.id_wishlist DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $wishlistItems[] = $row;
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wishlist - Nexus Figura Shop</title>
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
            background: linear-gradient(135deg, #ffeaa7 0%, #fdcb6e 100%);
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

        .header h1 {
            color: #3e220f;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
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

        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
        }

        .empty-wishlist {
            background: white;
            border-radius: 15px;
            padding: 50px 40px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .empty-icon {
            font-size: 80px;
            margin-bottom: 20px;
            color: #ff6b9d;
        }

        .wishlist-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            position: relative;
        }

        .wishlist-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        .card-image {
            width: 100%;
            height: 250px;
            object-fit: cover;
            border-bottom: 3px solid #ffeaa7;
        }

        .card-content {
            padding: 20px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 10px;
            min-height: 50px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .card-category {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #fff3e0;
            color: #f57c00;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .card-price {
            font-size: 24px;
            font-weight: 700;
            color: #bb773cff;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .card-stock {
            font-size: 14px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .card-stock.in-stock {
            color: #27ae60;
            font-weight: 600;
        }

        .card-stock.low-stock {
            color: #e67e22;
            font-weight: 600;
        }

        .card-stock.out-stock {
            color: #e74c3c;
            font-weight: 600;
        }

        .card-actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-cart {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
        }

        .btn-cart:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.4);
        }

        .btn-cart:disabled {
            background: #ccc;
            cursor: not-allowed;
        }

        .btn-remove {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #c62828;
        }

        .btn-remove:hover {
            background: #c62828;
            color: white;
        }

        .wishlist-stats {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 25px;
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 20px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 36px;
            font-weight: 700;
            color: #bb773cff;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .stat-label {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }

        @media (max-width: 768px) {
            .wishlist-grid {
                grid-template-columns: 1fr;
            }

            .card-actions {
                flex-direction: column;
            }
            
            .wishlist-stats {
                flex-direction: column;
                gap: 15px;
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
            <h1><i class="fas fa-heart"></i> Wishlist Saya</h1>
            <p>Halo, <?php echo htmlspecialchars($full_name); ?>! Ini adalah daftar produk favorit Anda.</p>
        </div>

        <?php if (!empty($wishlistItems)): ?>
            <div class="wishlist-stats">
                <div class="stat-item">
                    <div class="stat-number">
                        <i class="fas fa-box"></i> <?php echo count($wishlistItems); ?>
                    </div>
                    <div class="stat-label">Total Item</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">
                        <i class="fas fa-check-circle"></i> <?php echo count(array_filter($wishlistItems, function($item) { return $item['stok'] > 0; })); ?>
                    </div>
                    <div class="stat-label">Tersedia</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">
                        <i class="fas fa-money-bill-wave"></i> Rp <?php echo number_format(array_sum(array_column($wishlistItems, 'harga')), 0, ',', '.'); ?>
                    </div>
                    <div class="stat-label">Total Nilai</div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($wishlistItems)): ?>
            <div class="empty-wishlist">
                <div class="empty-icon"><i class="fas fa-heart"></i></div>
                <h2>Wishlist Masih Kosong</h2>
                <p>Tambahkan produk favorit Anda ke wishlist untuk dibeli nanti!</p>
                <a href="/NexusFigure/pages/marketplace.php" class="btn btn-cart" style="max-width: 300px; margin: 20px auto; padding: 15px 30px; display: inline-flex; gap: 10px;">
                    <i class="fas fa-shopping-bag"></i> Mulai Belanja
                </a>
            </div>
        <?php else: ?>
            <div class="wishlist-grid">
                <?php foreach ($wishlistItems as $item): ?>
                    <div class="wishlist-card">
                        <img src="<?php echo htmlspecialchars($item['gambar']); ?>" alt="<?php echo htmlspecialchars($item['nama_produk']); ?>" class="card-image">
                        
                        <div class="card-content">
                            <div class="card-category">
                                <i class="fas fa-tag"></i> <?php echo htmlspecialchars($item['kategori']); ?>
                            </div>
                            <div class="card-title"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                            <div class="card-price">
                                <i class="fas fa-tag"></i> Rp <?php echo number_format($item['harga'], 0, ',', '.'); ?>
                            </div>
                            
                            <?php 
                            $stockClass = 'out-stock';
                            $stockIcon = 'fas fa-times-circle';
                            $stockText = 'Stok Habis';
                            if ($item['stok'] > 10) {
                                $stockClass = 'in-stock';
                                $stockIcon = 'fas fa-check-circle';
                                $stockText = 'Stok: ' . $item['stok'];
                            } elseif ($item['stok'] > 0) {
                                $stockClass = 'low-stock';
                                $stockIcon = 'fas fa-exclamation-triangle';
                                $stockText = 'Stok Terbatas: ' . $item['stok'];
                            }
                            ?>
                            <div class="card-stock <?php echo $stockClass; ?>">
                                <i class="<?php echo $stockIcon; ?>"></i> <?php echo $stockText; ?>
                            </div>
                            
                            <div class="card-actions">
                                <form method="POST" style="flex: 1; margin: 0;">
                                    <input type="hidden" name="action" value="add_to_cart">
                                    <input type="hidden" name="wishlist_id" value="<?php echo $item['id_wishlist']; ?>">
                                    <button type="submit" class="btn btn-cart" <?php echo $item['stok'] <= 0 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-cart-plus"></i> Tambah ke Cart
                                    </button>
                                </form>
                                
                                <form method="POST" style="flex: 0.4; margin: 0;" onsubmit="return confirm('Hapus dari wishlist?')">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="wishlist_id" value="<?php echo $item['id_wishlist']; ?>">
                                    <button type="submit" class="btn btn-remove">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Notification system
        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? '#4CAF50' : '#f44336'};
                color: white;
                padding: 15px 25px;
                border-radius: 10px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.2);
                z-index: 9999;
                font-weight: 600;
                display: flex;
                align-items: center;
                gap: 10px;
            `;
            
            const icon = type === 'success' ? '✅' : '❌';
            notification.innerHTML = `
                <span>${icon}</span>
                <span>${message}</span>
            `;
            
            document.body.appendChild(notification);
            
            // Auto remove setelah 3 detik
            setTimeout(() => {
                notification.style.transition = 'all 0.3s ease';
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        // Handle form submissions dengan feedback
        document.querySelectorAll('form[method="POST"]').forEach(form => {
            form.addEventListener('submit', function(e) {
                const submitBtn = this.querySelector('button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                
                if (submitBtn.textContent.includes('Tambah ke Cart')) {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
                    submitBtn.disabled = true;
                    
                    // Simulate processing
                    setTimeout(() => {
                        showNotification('✅ Produk berhasil ditambahkan ke keranjang!', 'success');
                        submitBtn.innerHTML = originalText;
                        submitBtn.disabled = false;
                    }, 1000);
                }
            });
        });
    </script>
</body>
</html>