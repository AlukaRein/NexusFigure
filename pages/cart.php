<?php
session_start();

// Proteksi: Hanya pembeli yang bisa akses
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

// Redirect admin/seller ke dashboard
if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'seller') {
    header("Location: /NexusFigure/admin/dashboard.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'User';


$userId = $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'User';

// ✅ FUNGSI HELPER UNTUK FIX IMAGE PATH
function get_fixed_image_path($imagePath) {
    // Jika kosong, return placeholder
    if (empty($imagePath)) {
        return '/NexusFigure/assets/no-image.jpg';
    }
    
    // Jika sudah absolute URL (http/https), return as is
    if (strpos($imagePath, 'http://') === 0 || strpos($imagePath, 'https://') === 0) {
        return $imagePath;
    }
    
    // Jika sudah data URI, return as is
    if (strpos($imagePath, 'data:image') === 0) {
        return $imagePath;
    }
    
    // Bersihkan path dari slash di awal
    $imagePath = ltrim($imagePath, '/');
    
    // Jika path sudah mengandung NexusFigure, return dengan slash di awal
    if (strpos($imagePath, 'NexusFigure') === 0) {
        return '/' . $imagePath;
    }
    
    // Jika path dimulai dengan 'images/' atau 'uploads/', tambahkan NexusFigure
    if (strpos($imagePath, 'images/') === 0 || strpos($imagePath, 'uploads/') === 0) {
        return '/NexusFigure/' . $imagePath;
    }
    
    // Default: coba semua kemungkinan path dan return yang pertama exist
    $possiblePaths = [
        '/NexusFigure/' . $imagePath,
        '/NexusFigure/images/' . $imagePath,
        '/NexusFigure/uploads/' . $imagePath,
        '/NexusFigure/assets/' . $imagePath,
    ];
    
    foreach ($possiblePaths as $path) {
        $fullPath = $_SERVER['DOCUMENT_ROOT'] . $path;
        if (file_exists($fullPath)) {
            return $path;
        }
    }
    
    // Jika tidak ada yang exist, return path default dengan NexusFigure
    return '/NexusFigure/' . $imagePath;
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = get_db_connection();
    
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'update_quantity') {
            $cartId = $_POST['cart_id'];
            $quantity = max(1, intval($_POST['quantity']));
            $stmt = $conn->prepare("UPDATE cart SET quantity = ? WHERE id_cart = ? AND id_account = ?");
            $stmt->bind_param("iii", $quantity, $cartId, $userId);
            $stmt->execute();
            $stmt->close();
        } elseif ($_POST['action'] === 'remove') {
            $cartId = $_POST['cart_id'];
            $stmt = $conn->prepare("DELETE FROM cart WHERE id_cart = ? AND id_account = ?");
            $stmt->bind_param("ii", $cartId, $userId);
            $stmt->execute();
            $stmt->close();
        } elseif ($_POST['action'] === 'move_to_wishlist') {
            $cartId = $_POST['cart_id'];
            // Get product from cart
            $stmt = $conn->prepare("SELECT id_produk FROM cart WHERE id_cart = ? AND id_account = ?");
            $stmt->bind_param("ii", $cartId, $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                // Add to wishlist
                $prodId = $row['id_produk'];
                $stmt2 = $conn->prepare("INSERT IGNORE INTO wishlist (id_account, id_produk) VALUES (?, ?)");
                $stmt2->bind_param("ii", $userId, $prodId);
                $stmt2->execute();
                $stmt2->close();
                // Remove from cart
                $stmt3 = $conn->prepare("DELETE FROM cart WHERE id_cart = ?");
                $stmt3->bind_param("i", $cartId);
                $stmt3->execute();
                $stmt3->close();
            }
            $stmt->close();
        }
    }
    $conn->close();
    header("Location: cart.php");
    exit;
}

// Get cart items
$conn = get_db_connection();
$cartItems = [];
$total = 0;
$totalItems = 0;
$totalQuantity = 0;

$query = "SELECT c.id_cart, c.quantity, p.id_produk, p.nama_produk, p.harga, p.stok, p.gambar 
          FROM cart c 
          JOIN produk p ON c.id_produk = p.id_produk 
          WHERE c.id_account = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $subtotal = $row['harga'] * $row['quantity'];
    $total += $subtotal;
    $totalItems++;
    $totalQuantity += $row['quantity'];
    $row['subtotal'] = $subtotal;
    
    // ✅ GUNAKAN FUNGSI HELPER UNTUK FIX IMAGE PATH
    $row['gambar'] = get_fixed_image_path($row['gambar'] ?? '');
    
    $cartItems[] = $row;
}

$stmt->close();
$conn->close();

// Store cart data in session for checkout
$_SESSION['cart_checkout_data'] = [
    'items' => $cartItems,
    'total' => $total,
    'total_items' => $totalItems,
    'total_quantity' => $totalQuantity
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - Nexus Figura Shop</title>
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
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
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
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .cart-content {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 20px;
        }

        .cart-items {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1); 
        }

        .cart-items.empty {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 400px;
            padding: 60px 20px;
            grid-column: 1 / -1;
        }

        .empty-cart {
            text-align: center;
            padding: 0;
            color: #666;
            max-width: 520px;
            width: 100%;
        }

        .empty-cart-icon {
            font-size: 80px;
            margin-bottom: 20px;
            color: #bb773cff;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 120px 1fr auto;
            gap: 20px;
            padding: 20px;
            border-bottom: 2px solid #f0f0f0;
            transition: all 0.3s ease;
        }

        .cart-item:hover {
            background: #f9f9f9;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #f0f0f0;
        }

        .item-details {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .item-name {
            font-size: 18px;
            font-weight: 600;
            color: #3e220f;
            margin-bottom: 10px;
        }

        .item-price {
            color: #bb773cff;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .item-stock {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .item-stock.low {
            color: #e67e22;
            font-weight: 600;
        }

        .item-stock.out {
            color: #e74c3c;
            font-weight: 600;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .quantity-btn {
            width: 30px;
            height: 30px;
            border: 2px solid #bb773cff;
            background: white;
            color: #bb773cff;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .quantity-btn:hover {
            background: #bb773cff;
            color: white;
        }

        .quantity-input {
            width: 50px;
            text-align: center;
            border: 2px solid #ddd;
            border-radius: 5px;
            padding: 5px;
            font-weight: 600;
        }

        .item-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            justify-content: center;
        }

        .action-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-wishlist {
            background: #fff3e0;
            color: #f57c00;
            border: 2px solid #f57c00;
        }

        .btn-wishlist:hover {
            background: #f57c00;
            color: white;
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

        .cart-summary {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }

        .summary-title {
            font-size: 22px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            font-size: 16px;
            align-items: center;
        }

        .summary-row i {
            color: #666;
        }

        .summary-row.total {
            font-size: 24px;
            font-weight: 700;
            color: #bb773cff;
            padding-top: 15px;
            border-top: 2px solid #f0f0f0;
            margin-top: 15px;
        }

        .checkout-btn {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .checkout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(187, 119, 60, 0.4);
        }

        .btn-cart {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 12px 24px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-cart:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(187, 119, 60, 0.4);
        }

        .continue-shopping {
            width: 100%;
            padding: 15px;
            background: white;
            color: #bb773cff;
            border: 2px solid #bb773cff;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            text-decoration: none;
            display: block;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .empty-cta {
            max-width: 300px;
            margin: 20px auto;
            padding: 15px 30px;
            display: inline-block;
        }

        .continue-shopping:hover {
            background: #bb773cff;
            color: white;
        }

        @media (max-width: 992px) {
            .cart-content {
                grid-template-columns: 1fr;
            }

            .cart-summary {
                position: static;
            }
        }

        @media (max-width: 768px) {
            .cart-item {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .item-actions {
                flex-direction: row;
            }
            
            .item-image {
                width: 100%;
                height: 200px;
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
            <h1><i class="fas fa-shopping-cart"></i> Keranjang Belanja</h1>
            <p>Halo, <?php echo htmlspecialchars($full_name); ?>! Kelola keranjang belanja Anda.</p>
        </div>

        <div class="cart-content">
            <div class="<?php echo empty($cartItems) ? 'cart-items empty' : 'cart-items'; ?>">
                <?php if (empty($cartItems)): ?>
                    <div class="empty-cart">
                        <div class="empty-cart-icon"><i class="fas fa-shopping-cart"></i></div>
                        <h2>Keranjang Belanja Kosong</h2>
                        <p>Keranjang Anda kosong. Tambahkan produk untuk memulai pembelian!</p>
                        <a href="/NexusFigure/pages/marketplace.php" class="btn btn-cart empty-cta">
                            <i class="fas fa-shopping-bag"></i> Mulai Belanja
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($cartItems as $item): ?>
                        <div class="cart-item">
                           <img src="<?php echo htmlspecialchars($item['gambar']); ?>" 
     alt="<?php echo htmlspecialchars($item['nama_produk']); ?>" 
     class="item-image"
     loading="lazy"
     onerror="handleImageError(this)"
     data-fallback="/NexusFigure/assets/no-image.jpg">
                            
                            <div class="item-details">
                                <div class="item-name"><?php echo htmlspecialchars($item['nama_produk']); ?></div>
                                <div class="item-price">
                                    <i class="fas fa-tag"></i> Rp <?php echo number_format($item['harga'], 0, ',', '.'); ?>
                                </div>
                                <div class="item-stock <?php echo $item['stok'] < 5 ? 'low' : ($item['stok'] == 0 ? 'out' : ''); ?>">
                                    <i class="fas fa-<?php echo $item['stok'] < 5 ? 'exclamation-triangle' : ($item['stok'] == 0 ? 'times-circle' : 'check-circle'); ?>"></i>
                                    Stok tersedia: <?php echo $item['stok']; ?>
                                </div>
                                
                                <div class="quantity-control">
                                    <button type="button" class="quantity-btn" onclick="decreaseQuantity(this)">
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="number" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo $item['stok']; ?>" class="quantity-input" data-cart-id="<?php echo $item['id_cart']; ?>" data-max="<?php echo $item['stok']; ?>" readonly>
                                    <button type="button" class="quantity-btn" onclick="increaseQuantity(this)">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                                
                                <div style="margin-top: 10px;">
                                    <strong>
                                        <i class="fas fa-calculator"></i> Subtotal: Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?>
                                    </strong>
                                </div>
                            </div>
                            
                            <div class="item-actions">
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="action" value="move_to_wishlist">
                                    <input type="hidden" name="cart_id" value="<?php echo $item['id_cart']; ?>">
                                    <button type="submit" class="action-btn btn-wishlist">
                                        <i class="fas fa-heart"></i> Wishlist
                                    </button>
                                </form>
                                
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('Hapus item ini dari keranjang?')">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="cart_id" value="<?php echo $item['id_cart']; ?>">
                                    <button type="submit" class="action-btn btn-remove">
                                        <i class="fas fa-trash"></i> Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (!empty($cartItems)): ?>
                <div class="cart-summary">
                    <div class="summary-title">
                        <i class="fas fa-receipt"></i> Ringkasan Belanja
                    </div>
                    
                    <div class="summary-row">
                        <span>
                            <i class="fas fa-box"></i> Total Item:
                        </span>
                        <span><?php echo $totalItems; ?> produk</span>
                    </div>
                    
                    <div class="summary-row">
                        <span>
                            <i class="fas fa-layer-group"></i> Total Quantity:
                        </span>
                        <span><?php echo $totalQuantity; ?> pcs</span>
                    </div>
                    
                    <div class="summary-row total">
                        <span>
                            <i class="fas fa-money-bill-wave"></i> Total:
                        </span>
                        <span>Rp <?php echo number_format($total, 0, ',', '.'); ?></span>
                    </div>
                    
                    <form action="checkout.php" method="POST" style="margin: 0;">
                        <input type="hidden" name="from_cart" value="true">
                        <button type="submit" class="checkout-btn">
                            <i class="fas fa-credit-card"></i> Checkout Sekarang
                        </button>
                    </form>
                    
                    <a href="/NexusFigure/pages/marketplace.php" class="continue-shopping">
                        <i class="fas fa-shopping-bag"></i> Lanjut Belanja
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function increaseQuantity(btn) {
            const input = btn.parentElement.querySelector('.quantity-input');
            const max = parseInt(input.dataset.max);
            let currentValue = parseInt(input.value);
            
            if (currentValue < max) {
                input.value = currentValue + 1;
                submitQuantityUpdate(input);
            } else {
                showNotification('⚠️ Stok tidak mencukupi! Maksimal: ' + max, 'warning');
            }
        }

        function decreaseQuantity(btn) {
            const input = btn.parentElement.querySelector('.quantity-input');
            let currentValue = parseInt(input.value);
            
            if (currentValue > 1) {
                input.value = currentValue - 1;
                submitQuantityUpdate(input);
            } else {
                showNotification('⚠️ Minimal quantity adalah 1', 'warning');
            }
        }

        function submitQuantityUpdate(input) {
            const cartId = input.dataset.cartId;
            const quantity = input.value;
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="update_quantity">
                <input type="hidden" name="cart_id" value="${cartId}">
                <input type="hidden" name="quantity" value="${quantity}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        function showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'warning' ? '#ff9800' : '#4CAF50'};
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
            
            const icon = type === 'warning' ? '⚠️' : '✅';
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

// ✅ HANDLE IMAGE ERROR DENGAN MULTIPLE FALLBACK
        function handleImageError(img) {
            // Cegah infinite loop
            if (img.dataset.errorHandled === 'true') {
                return;
            }
            
            const currentSrc = img.src;
            const fallbackSrc = img.dataset.fallback || '/NexusFigure/assets/no-image.jpg';
            
            console.warn('Image failed to load:', currentSrc);
            
            // Coba fallback path alternatif
            const alternatePaths = [
                fallbackSrc,
                '/NexusFigure/images/no-image.jpg',
                'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22120%22 height=%22120%22%3E%3Crect fill=%22%23f0f0f0%22 width=%22120%22 height=%22120%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 text-anchor=%22middle%22 dy=%22.3em%22 fill=%22%23999%22 font-size=%2214%22%3ENo Image%3C/text%3E%3C/svg%3E'
            ];
            
            // Tandai sudah di-handle
            img.dataset.errorHandled = 'true';
            
            // Set ke fallback pertama yang berbeda dari currentSrc
            for (let path of alternatePaths) {
                if (path !== currentSrc) {
                    img.src = path;
                    break;
                }
            }
        }
        
        // Preload check untuk semua gambar saat halaman load
        document.addEventListener('DOMContentLoaded', function() {
            const images = document.querySelectorAll('.item-image');
            images.forEach(img => {
                // Set timeout untuk detect slow loading images
                const timeoutId = setTimeout(() => {
                    if (!img.complete || img.naturalHeight === 0) {
                        console.warn('Image loading timeout:', img.src);
                        handleImageError(img);
                    }
                }, 5000); // 5 detik timeout
                
                // Clear timeout jika gambar berhasil load
                img.addEventListener('load', () => {
                    clearTimeout(timeoutId);
                });
                
                // Handle error
                img.addEventListener('error', () => {
                    clearTimeout(timeoutId);
                    handleImageError(img);
                });
            });
        });

    </script>
</body>
</html>