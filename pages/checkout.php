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
$full_name = $_SESSION['full_name'] ?? 'User';
$userEmail = $_SESSION['user_email'];

// Cek apakah ini beli langsung atau checkout dari cart
$isDirectBuy = isset($_GET['id']);
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$quantity = isset($_GET['qty']) ? max(1, (int)$_GET['qty']) : 1;

$conn = get_db_connection();
$cartItems = [];
$subtotalProducts = 0;
$pageTitle = "Checkout";
$backUrl = "/NexusFigure/pages/cart.php";

if ($isDirectBuy && $productId > 0) {
    
    $backUrl = "/NexusFigure/pages/product.php?id=" . $productId;
    
    // JOIN dengan tabel kategori untuk mendapatkan nama kategori
    $query = "SELECT p.id_produk, p.nama_produk, p.harga, p.stok, p.gambar, p.id_kategori, COALESCE(k.nama_kategori, 'Tidak ada kategori') as kategori 
              FROM produk p 
              LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
              WHERE p.id_produk = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $product = $result->fetch_assoc();
        $itemSubtotal = $product['harga'] * $quantity;
        $subtotalProducts = $itemSubtotal;
        
        $cartItems[] = [
            'id_cart' => 0,
            'id_produk' => $product['id_produk'],
            'nama_produk' => $product['nama_produk'],
            'harga' => $product['harga'],
            'quantity' => $quantity,
            'stok' => $product['stok'],
            'gambar' => $product['gambar'],
            'kategori' => $product['kategori'],
            'id_kategori' => $product['id_kategori'],
            'subtotal' => $itemSubtotal
        ];
    }
    $stmt->close();
    
} else {
    // JOIN dengan tabel kategori untuk mendapatkan nama kategori
    $query = "SELECT c.id_cart, c.quantity, p.id_produk, p.nama_produk, p.harga, p.stok, p.gambar, p.id_kategori, COALESCE(k.nama_kategori, 'Tidak ada kategori') as kategori 
              FROM cart c 
              JOIN produk p ON c.id_produk = p.id_produk 
              LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
              WHERE c.id_account = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $itemSubtotal = $row['harga'] * $row['quantity'];
        $subtotalProducts += $itemSubtotal;
        $row['subtotal'] = $itemSubtotal;
        $cartItems[] = $row;
    }
    $stmt->close();
}

$conn->close();

if (empty($cartItems)) {
    header("Location: " . ($isDirectBuy ? "/NexusFigure/pages/marketplace.php" : "/NexusFigure/pages/cart.php"));
    exit;
}

$shippingCost = 8000;
$totalPrice = $subtotalProducts + $shippingCost;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> - Nexus Figura Shop</title>
    <link rel="stylesheet" href="/NexusFigure/css/Nexus.css">
    <link rel="stylesheet" href="/NexusFigure/css/nexus-pro.css">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="/NexusFigure/Theme/theme.js"></script>
    <style>
        /* CSS styles yang sama seperti sebelumnya */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            min-height: 100vh;
            padding-bottom: 40px;
        }

        .navbar {
            background: #ffffff;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .back-btn {
            padding: 10px 20px;
            background: #a8edea;
            color: #2c3e50;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            background: #fed6e3;
            transform: translateX(-5px);
        }

        .checkout-badge {
            background: linear-gradient(135deg, #fed6e3, #ff9a9e);
            color: #2c3e50;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .page-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .page-header h1 {
            font-size: 36px;
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .page-header h1 i {
            font-size: 32px;
        }

        .checkout-wrapper {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 30px;
        }

        .checkout-form {
            background: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .form-section {
            margin-bottom: 30px;
        }

        .form-section h3 {
            font-size: 18px;
            color: #2c3e50;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #a8edea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-group label i {
            width: 16px;
            text-align: center;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #a8edea;
            background: #ffffff;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .payment-methods {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .payment-option {
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 15px;
            background: #ffffff;
        }

        .payment-option:hover {
            border-color: #a8edea;
            background: #f0fdff;
        }

        .payment-option.selected {
            border-color: #00aa5b;
            background: linear-gradient(135deg, #f0fff4, #f0fdff);
            box-shadow: 0 4px 15px rgba(0, 170, 91, 0.2);
        }

        .payment-option input[type="radio"] {
            width: 20px;
            height: 20px;
            accent-color: #00aa5b;
        }

        .payment-icon {
            font-size: 32px;
            width: 40px;
            text-align: center;
        }

        .payment-info {
            flex: 1;
        }

        .payment-info h4 {
            font-size: 15px;
            color: #2c3e50;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .payment-info p {
            font-size: 12px;
            color: #6c757d;
        }

        .payment-badge {
            background: linear-gradient(135deg, #ff9a9e, #fecfef);
            color: #2c3e50;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            margin-top: 5px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .order-summary {
            background: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            height: fit-content;
            position: sticky;
            top: 100px;
        }

        .summary-badge {
            background: linear-gradient(135deg, #a8edea, #fed6e3);
            color: #2c3e50;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 15px;
            text-transform: uppercase;
        }

        .cart-item-summary {
            padding: 12px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-bottom: 10px;
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .cart-item-summary img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 6px;
        }

        .cart-item-info {
            flex: 1;
        }

        .cart-item-info h4 {
            font-size: 14px;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .cart-item-info p {
            font-size: 12px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #f8f9fa;
        }

        .price-row span:first-child {
            font-size: 14px;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .price-row span:last-child {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
        }

        .total-row {
            padding: 15px 0;
            margin-top: 10px;
            background: linear-gradient(135deg, #f0fdff, #fff5f8);
            padding: 15px;
            border-radius: 10px;
        }

        .total-row span:first-child {
            font-size: 16px;
            font-weight: 700;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .total-row span:last-child {
            font-size: 24px;
            font-weight: 700;
            background: linear-gradient(135deg, #e79b6cff, #c2551bff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .submit-btn {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #e79b6cff, #fed6e3);
            color: #2c3e50;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(168, 237, 234, 0.4);
        }

        .submit-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        @media (max-width: 968px) {
            .checkout-wrapper {
                grid-template-columns: 1fr;
            }

            .order-summary {
                position: static;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="<?php echo $backUrl; ?>" class="back-btn">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
        <?php if ($isDirectBuy): ?>
            <div class="checkout-badge">
                <i class="fas fa-bolt"></i> Beli Langsung
            </div>
        <?php else: ?>
            <div class="checkout-badge">
                <i class="fas fa-cart-plus"></i> Checkout Keranjang
            </div>
        <?php endif; ?>
    </nav>

    <div class="container">
        <div class="page-header">
            <h1><i class="fas fa-shopping-cart"></i> Checkout</h1>
            <p>Lengkapi data Anda untuk menyelesaikan pembelian</p>
        </div>

        <div class="checkout-wrapper">
            <!-- Left: Form -->
            <div class="checkout-form">
                <form id="checkoutForm">
                    <!-- Data Pribadi -->
                    <div class="form-section">
                        <h3><i class="fas fa-user-circle"></i> Informasi Pembeli</h3>
                        
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Nama Lengkap *</label>
                            <input type="text" id="fullName" value="<?php echo htmlspecialchars($full_name); ?>" required>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-envelope"></i> Email *</label>
                                <input type="email" id="email" value="<?php echo htmlspecialchars($userEmail); ?>" required>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-phone"></i> No. Telepon / WhatsApp *</label>
                                <input type="tel" id="phone" placeholder="08xx-xxxx-xxxx" required>
                            </div>
                        </div>
                    </div>

                    <!-- Alamat Pengiriman -->
                    <div class="form-section">
                        <h3><i class="fas fa-map-marker-alt"></i> Alamat Pengiriman</h3>
                        
                        <div class="form-group">
                            <label><i class="fas fa-home"></i> Alamat Lengkap *</label>
                            <textarea id="address" placeholder="Jalan, No. Rumah, RT/RW" required></textarea>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label><i class="fas fa-city"></i> Kota/Kabupaten *</label>
                                <input type="text" id="city" placeholder="Nama kota/kabupaten" required>
                            </div>
                            <div class="form-group">
                                <label><i class="fas fa-landmark"></i> Provinsi *</label>
                                <input type="text" id="province" placeholder="Nama provinsi" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-mail-bulk"></i> Kode Pos *</label>
                            <input type="text" id="postalCode" placeholder="xxxxx" maxlength="5" required>
                        </div>
                    </div>

                    <!-- Metode Pembayaran -->
                    <div class="form-section">
                        <h3><i class="fas fa-credit-card"></i> Metode Pembayaran</h3>
                        
                        <div class="payment-methods">
                            <!-- QRIS Option -->
                            <label class="payment-option selected">
                                <input type="radio" name="payment" value="QRIS" checked>
                                <div class="payment-icon"><i class="fas fa-qrcode"></i></div>
                                <div class="payment-info">
                                    <h4><i class="fas fa-mobile-alt"></i> QRIS</h4>
                                    <p>Scan kode QR untuk pembayaran</p>
                                    <span class="payment-badge"><i class="fas fa-bolt"></i> Instant</span>
                                </div>
                            </label>

                            <!-- Bank Transfer Option -->
                            <label class="payment-option">
                                <input type="radio" name="payment" value="Bank Transfer">
                                <div class="payment-icon"><i class="fas fa-university"></i></div>
                                <div class="payment-info">
                                    <h4><i class="fas fa-exchange-alt"></i> Bank Transfer</h4>
                                    <p>Transfer ke rekening bank</p>
                                    <span class="payment-badge"><i class="fas fa-shield-alt"></i> Secure</span>
                                </div>
                            </label>

                            <!-- E-Wallet Option -->
                            <label class="payment-option">
                                <input type="radio" name="payment" value="E-Wallet">
                                <div class="payment-icon"><i class="fas fa-wallet"></i></div>
                                <div class="payment-info">
                                    <h4><i class="fas fa-mobile"></i> E-Wallet</h4>
                                    <p>OVO, Gopay, Dana, LinkAja</p>
                                    <span class="payment-badge"><i class="fas fa-clock"></i> Fast</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Catatan -->
                    <div class="form-section">
                        <h3><i class="fas fa-sticky-note"></i> Catatan Tambahan</h3>
                        <div class="form-group">
                            <label><i class="fas fa-edit"></i> Catatan (Opsional)</label>
                            <textarea id="notes" placeholder="Informasi tambahan untuk pengiriman..."></textarea>
                        </div>
                    </div>

                    <button type="submit" class="submit-btn">
                        <i class="fas fa-credit-card"></i> PROSES PEMBAYARAN
                    </button>
                </form>
            </div>

            <!-- Right: Summary -->
            <div class="order-summary">
                <span class="summary-badge">
                    <i class="fas fa-receipt"></i> <?php echo $isDirectBuy ? "Bayar Langsung" : "RINGKASAN BELANJA"; ?>
                </span>
                
                <div style="margin-bottom: 20px;">
                    <?php foreach ($cartItems as $item): ?>
                        <div class="cart-item-summary">
                            <img src="<?php echo htmlspecialchars($item['gambar']); ?>" alt="<?php echo htmlspecialchars($item['nama_produk']); ?>">
                            <div class="cart-item-info">
                                <h4><?php echo htmlspecialchars($item['nama_produk']); ?></h4>
                                <p>
                                    <i class="fas fa-hashtag"></i> <?php echo $item['quantity']; ?>x 
                                    <i class="fas fa-tag"></i> Rp <?php echo number_format($item['harga'], 0, ',', '.'); ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="price-row">
                    <span><i class="fas fa-box"></i> Total Item(s)</span>
                    <span><?php echo count($cartItems); ?> produk</span>
                </div>

                <div class="price-row">
                    <span><i class="fas fa-shopping-bag"></i> Subtotal Produk</span>
                    <span>Rp <?php echo number_format($subtotalProducts, 0, ',', '.'); ?></span>
                </div>

                <div class="price-row">
                    <span><i class="fas fa-shipping-fast"></i> Ongkos Kirim</span>
                    <span>Rp <?php echo number_format($shippingCost, 0, ',', '.'); ?></span>
                </div>

                <div class="price-row total-row">
                    <span><i class="fas fa-calculator"></i> Total Pembayaran</span>
                    <span>Rp <?php echo number_format($totalPrice, 0, ',', '.'); ?></span>
                </div>
            </div>
        </div>
    </div>

<!-- Load Midtrans Snap.js -->
<script type="text/javascript" 
        src="https://app.sandbox.midtrans.com/snap/snap.js" 
        data-client-key="Mid-client-Oyy53xIgtCh0_vUi"></script>

<script>
    // Payment option selection
    document.querySelectorAll('.payment-option').forEach(function(option) {
        option.addEventListener('click', function() {
            document.querySelectorAll('.payment-option').forEach(function(opt) {
                opt.classList.remove('selected');
            });
            this.classList.add('selected');
            this.querySelector('input[type="radio"]').checked = true;
        });
    });

    // Function untuk menampilkan notifikasi
    function showNotification(message, type) {
        type = type || 'info';
        
        // Remove existing notifications
        var existingNotifications = document.querySelectorAll('.notification');
        existingNotifications.forEach(function(el) {
            el.remove();
        });
        
        var notification = document.createElement('div');
        notification.className = 'notification';
        
        // Set warna berdasarkan type
        var bgColor, textColor, icon;
        switch(type) {
            case 'success':
                bgColor = 'linear-gradient(135deg, #4CAF50, #8BC34A)';
                textColor = '#ffffff';
                icon = '<i class="fas fa-check-circle"></i>';
                break;
            case 'error':
                bgColor = 'linear-gradient(135deg, #f44336, #FF5252)';
                textColor = '#ffffff';
                icon = '<i class="fas fa-times-circle"></i>';
                break;
            case 'warning':
                bgColor = 'linear-gradient(135deg, #FF9800, #FFC107)';
                textColor = '#ffffff';
                icon = '<i class="fas fa-exclamation-triangle"></i>';
                break;
            default:
                bgColor = 'linear-gradient(135deg, #2196F3, #03A9F4)';
                textColor = '#ffffff';
                icon = '<i class="fas fa-info-circle"></i>';
        }
        
        notification.style.cssText = 
            'position: fixed;' +
            'top: 20px;' +
            'right: 20px;' +
            'background: ' + bgColor + ';' +
            'color: ' + textColor + ';' +
            'padding: 15px 25px;' +
            'border-radius: 10px;' +
            'box-shadow: 0 5px 20px rgba(0,0,0,0.2);' +
            'z-index: 9999;' +
            'font-weight: 600;' +
            'animation: slideIn 0.3s ease;' +
            'display: flex;' +
            'align-items: center;' +
            'gap: 10px;';
        
        notification.innerHTML = icon + ' ' + message;
        document.body.appendChild(notification);
        
        // Add animation style jika belum ada
        if (!document.querySelector('#notification-style')) {
            var style = document.createElement('style');
            style.id = 'notification-style';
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
        }
        
        // Auto remove setelah 3 detik
        var removeNotification = function() {
            if (notification.parentNode) {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(function() {
                    notification.remove();
                }, 300);
            }
        };
        
        setTimeout(removeNotification, 3000);
        
        return removeNotification; // Return function untuk manual removal
    }

    // Function untuk check Snap.js
    function isSnapLoaded() {
        return typeof snap !== 'undefined' && typeof snap.pay === 'function';
    }

    // Function untuk wait Snap.js
    function waitForSnap(callback) {
        var attempts = 0;
        var maxAttempts = 20;
        
        function check() {
            attempts++;
            
            if (isSnapLoaded()) {
                console.log('✅ Snap.js loaded after ' + attempts + ' attempts');
                callback(true);
            } else if (attempts >= maxAttempts) {
                console.warn('⚠️ Snap.js not loaded after ' + maxAttempts + ' attempts');
                callback(false);
            } else {
                setTimeout(check, 250);
            }
        }
        
        check();
    }

    // Global variable untuk track notification
    var currentNotification = null;

    // Global variable untuk track apakah user sudah membayar
    var paymentStartTime = null;
    var minimumPaymentTime = 5000; // 5 detik - waktu minimum untuk dianggap sudah mencoba bayar
    var currentOrderId = null; // Track order ID yang sedang diproses
    var paymentInProgress = false; // Flag untuk track apakah sedang ada pembayaran
    
   // Function untuk handle cancelled payment dengan notifikasi yang lebih baik - FIXED
function handlePaymentCancelled(orderId, forceCancel) {
    console.log('🔄 Handling cancelled payment for order:', orderId);
    
    // Reset flags terlebih dahulu
    paymentInProgress = false;
    currentOrderId = null;
    paymentStartTime = null;
    
    // Show initial notification
    const cancelNotification = showNotification('🔄 Membatalkan pesanan dan mengembalikan stok...', 'info');
    
    // Kirim request ke server
    fetch('/NexusFigure/api/handle_cancelled_payment.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            order_id: orderId,
            action: 'cancel',
            timestamp: new Date().toISOString()
        })
    })
    .then(function(response) {
        console.log('🔧 Response status:', response.status);
        
        if (!response.ok) {
            throw new Error('HTTP error! Status: ' + response.status);
        }
        return response.json();
    })
    .then(function(data) {
        console.log('🔧 Server response:', data);
        
        // Close initial notification
        if (cancelNotification) {
            cancelNotification();
        }
        
        if (data.success) {
           
           
            
            
            
        } else {
            // Show error notification
            let errorMessage = data.message || 'Gagal membatalkan pesanan';
            
            // Special handling for different error types
            if (errorMessage.includes('sudah dibatalkan')) {
                showNotification('ℹ️ ' + errorMessage, 'info');
            } else if (errorMessage.includes('tidak dapat dibatalkan')) {
                showNotification('⚠️ ' + errorMessage, 'warning');
            } else {
                showNotification('❌ ' + errorMessage, 'error');
            }
        }
    })
    .catch(function(error) {
        console.error('❌ Network/API error:', error);
        
        // Close initial notification
        if (cancelNotification) {
            cancelNotification();
        }
        
        // Show user-friendly error
        showNotification(
            '⚠️ Terjadi masalah jaringan. Silakan cek status pesanan di Riwayat Pembelian.', 
            'warning'
        );
        
        // Try alternative API endpoint setelah 1 detik
        setTimeout(() => {
            retryCancelledPayment(orderId);
        }, 1000);
    });
}
    
    // Function untuk retry cancelled payment - FIXED
function retryCancelledPayment(orderId) {
    console.log('🔄 Retrying cancelled payment for order:', orderId);
    
    // Gunakan pendekatan yang lebih sederhana - langsung cancel via form
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    form.action = '/NexusFigure/pages/purchase-history.php';
    
    const input1 = document.createElement('input');
    input1.type = 'hidden';
    input1.name = 'cancel_order';
    input1.value = '1';
    
    const input2 = document.createElement('input');
    input2.type = 'hidden';
    input2.name = 'order_id';
    input2.value = orderId;
    
    form.appendChild(input1);
    form.appendChild(input2);
    document.body.appendChild(form);
    form.submit();
}

    // Form submission handler
    document.getElementById('checkoutForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        console.log('=== CHECKOUT PROCESS STARTED ===');
        
        var submitBtn = document.querySelector('.submit-btn');
        var originalText = submitBtn.innerHTML;
        
        // Hapus notifikasi yang sedang aktif
        if (currentNotification) {
            currentNotification();
            currentNotification = null;
        }
        
        // Validasi form
        var fullName = document.getElementById('fullName').value.trim();
        var email = document.getElementById('email').value.trim();
        var phone = document.getElementById('phone').value.trim();
        var address = document.getElementById('address').value.trim();
        var city = document.getElementById('city').value.trim();
        var province = document.getElementById('province').value.trim();
        var postalCode = document.getElementById('postalCode').value.trim();
        var paymentMethod = document.querySelector('input[name="payment"]:checked');
        
        if (!fullName || !email || !phone || !address || !city || !province || !postalCode) {
            currentNotification = showNotification('Harap lengkapi semua data yang diperlukan', 'error');
            return;
        }
        
        if (!paymentMethod) {
            currentNotification = showNotification('Silakan pilih metode pembayaran', 'error');
            return;
        }
        
        // Tampilkan loading
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
        submitBtn.disabled = true;
        
        // Cek apakah Snap.js sudah dimuat
        if (!isSnapLoaded()) {
            console.log('Snap.js not loaded yet, waiting...');
            currentNotification = showNotification('Loading payment system...', 'info');
            
            waitForSnap(function(snapLoaded) {
                if (snapLoaded) {
                    processOrder();
                } else {
                    processOrderWithFallback();
                }
            });
        } else {
            processOrder();
        }
        
        function processOrder() {
            // Prepare data - DENGAN data lengkap produk
            var orderData = {
                full_name: fullName,
                email: email,
                phone: phone,
                address: address,
                city: city,
                province: province,
                postal_code: postalCode,
                payment_method: paymentMethod.value,
                notes: document.getElementById('notes').value.trim(),
                shipping_cost: <?php echo $shippingCost; ?>,
                cart_items: <?php echo json_encode($cartItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                is_direct_buy: <?php echo $isDirectBuy ? 'true' : 'false'; ?>,
                user_id: <?php echo $userId; ?>,
                product_details: [] // Tambahkan array untuk detail produk
            };
            
            // Tambahkan detail produk ke array
            <?php foreach ($cartItems as $item): ?>
            orderData.product_details.push({
                id_produk: <?php echo $item['id_produk']; ?>,
                nama_produk: "<?php echo addslashes($item['nama_produk']); ?>",
                quantity: <?php echo $item['quantity']; ?>,
                harga: <?php echo $item['harga']; ?>,
                stok: <?php echo $item['stok']; ?>
            });
            <?php endforeach; ?>
            
            <?php if ($isDirectBuy): ?>
            orderData.product_id = <?php echo $productId; ?>;
            orderData.quantity = <?php echo $quantity; ?>;
            <?php endif; ?>
            
            console.log('📦 Sending order data:', orderData);
            
            if (currentNotification) {
                currentNotification();
            }
            
            currentNotification = showNotification('Mengirim data order...', 'info');
            
            // Kirim data ke API create_order.php
            fetch('/NexusFigure/api/create_order.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(orderData)
            })
            .then(function(response) {
                console.log('📨 Create order response status:', response.status);
                return response.text();
            })
            .then(function(responseText) {
                console.log('📨 Server raw response:', responseText);
                
                var result;
                try {
                    result = JSON.parse(responseText);
                    console.log('📨 Parsed result:', result);
                } catch (e) {
                    console.error('❌ JSON parse error:', e);
                    throw new Error('Invalid response from server');
                }
                
                if (!result.success) {
                    throw new Error(result.message || 'Failed to create order');
                }
                
                if (!result.snap_token) {
                    throw new Error('No payment token received');
                }
                
                console.log('✅ Order created:', result);
                
                if (currentNotification) {
                    currentNotification();
                }
                
                currentNotification = showNotification('Order created! Opening payment...', 'success');
                
                // Set waktu mulai pembayaran dan track order
                paymentStartTime = Date.now();
                currentOrderId = result.order_id;
                paymentInProgress = true;
                
                console.log('=== PAYMENT TRACKING STARTED ===');
                console.log('Order ID:', currentOrderId);
                console.log('Start time:', paymentStartTime);
                
                // Gunakan Snap.js untuk pembayaran
                if (isSnapLoaded() && !result.use_test_mode) {
                    console.log('💰 Using Snap.js for payment');
                    
                    snap.pay(result.snap_token, {
                        onSuccess: function(snapResult) {
                            console.log('✅ Payment success:', snapResult);
                            paymentStartTime = null;
                            currentOrderId = null;
                            paymentInProgress = false;
                            
                            if (currentNotification) {
                                currentNotification();
                                currentNotification = null;
                            }
                            setTimeout(function() {
                                window.location.href = '/NexusFigure/pages/order_success.php?order_id=' + result.order_id;
                            }, 1500);
                        },
                        onPending: function(snapResult) {
                            console.log('⏳ ============ ONPENDING TRIGGERED ============');
                            console.log('Pending result:', snapResult);
                            console.log('Payment start time:', paymentStartTime);
                            
                            if (!paymentStartTime) {
                                console.log('⚠️ No payment start time - redirecting');
                                paymentInProgress = false;
                                window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                                return;
                            }
                            
                            var elapsedTime = Date.now() - paymentStartTime;
                            console.log('⏱️ Time elapsed:', elapsedTime, 'ms');
                            
                            // CRITICAL: Jika terlalu cepat (< 5 detik), JANGAN redirect dulu, CEK STATUS DULU
                            if (elapsedTime < minimumPaymentTime) {
                                console.log('🚫 TOO FAST! (' + elapsedTime + 'ms < ' + minimumPaymentTime + 'ms)');
                                console.log('🔍 Blocking redirect and checking payment status...');
                                
                                // JANGAN set flag apapun dulu, biarkan pending
                                // CEK STATUS DULU secara SYNCHRONOUS-like dengan flag
                                fetch('/NexusFigure/api/check_payment.php?order_id=' + result.order_id)
                                .then(function(response) {
                                    return response.json();
                                })
                                .then(function(data) {
                                    console.log('📊 Payment status check result:', data);
                                    
                                    paymentStartTime = null;
                                    currentOrderId = null;
                                    paymentInProgress = false;
                                    
                                    // Jika masih waiting_payment, user PASTI cancel
                                    if (data.payment_status === 'waiting_payment') {
                                        console.log('❌ CONFIRMED CANCELLATION - status is still waiting_payment');
                                        handlePaymentCancelled(result.order_id, true);
                                        
                                        if (currentNotification) {
                                            currentNotification();
                                        }
                                        currentNotification = showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                                        submitBtn.innerHTML = originalText;
                                        submitBtn.disabled = false;
                                        
                                        // JANGAN redirect!
                                        return;
                                    } 
                                    
                                    // Jika pending atau paid, baru redirect
                                    if (data.payment_status === 'pending' || data.payment_status === 'paid' || data.payment_status === 'settlement') {
                                        console.log('✅ Real payment detected (status: ' + data.payment_status + ') - NOW redirecting');
                                        if (currentNotification) {
                                            currentNotification();
                                            currentNotification = null;
                                        }
                                        
                                        if (data.payment_status === 'paid' || data.payment_status === 'settlement') {
                                            window.location.href = '/NexusFigure/pages/order_success.php?order_id=' + result.order_id;
                                        } else {
                                            window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                                        }
                                    } else {
                                        console.log('⚠️ Unknown status: ' + data.payment_status + ' - cancelling');
                                        handlePaymentCancelled(result.order_id, true);
                                        if (currentNotification) {
                                            currentNotification();
                                        }
                                        currentNotification = showNotification('Pembayaran dibatalkan', 'warning');
                                        submitBtn.innerHTML = originalText;
                                        submitBtn.disabled = false;
                                    }
                                })
                                .catch(function(error) {
                                    console.error('❌ Error checking payment status:', error);
                                    paymentStartTime = null;
                                    currentOrderId = null;
                                    paymentInProgress = false;
                                    
                                    // Jika error API, anggap cancel karena terlalu cepat
                                    console.log('❌ API error + too fast = CANCEL');
                                    handlePaymentCancelled(result.order_id, true);
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    currentNotification = showNotification('Pembayaran dibatalkan', 'warning');
                                    submitBtn.innerHTML = originalText;
                                    submitBtn.disabled = false;
                                });
                                
                                // IMPORTANT: JANGAN REDIRECT DI SINI! Biarkan promise di atas yang handle
                                return;
                            }
                            
                            // Jika lebih dari 5 detik, anggap legitimate payment
                            console.log('✅ Sufficient time elapsed (' + elapsedTime + 'ms) - legitimate payment');
                            paymentStartTime = null;
                            currentOrderId = null;
                            paymentInProgress = false;
                            
                            if (currentNotification) {
                                currentNotification();
                                currentNotification = null;
                            }
                            
                            window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                        },
                        onError: function(snapResult) {
                            console.log('❌ Payment error:', snapResult);
                            paymentStartTime = null;
                            paymentInProgress = false;
                            
                            // Handle payment error - force cancel
                            handlePaymentCancelled(result.order_id, true);
                            if (currentNotification) {
                                currentNotification();
                            }
                            currentNotification = showNotification('Payment failed: ' + (snapResult.message || 'Unknown error'), 'error');
                            submitBtn.innerHTML = originalText;
                            submitBtn.disabled = false;
                        },
                        onClose: function() {
                            console.log('=== ONCLOSE CALLBACK TRIGGERED ===');
                            console.log('Payment popup closed by user');
                            console.log('Payment start time:', paymentStartTime);
                            
                            if (!paymentStartTime) {
                                console.log('⚠️ No payment start time - already processed');
                                return;
                            }
                            
                            var elapsedTime = Date.now() - paymentStartTime;
                            console.log('⏱️ Time spent on payment page:', elapsedTime, 'ms');
                            console.log('📏 Minimum required time:', minimumPaymentTime, 'ms');
                            
                            // Simpan orderId untuk referensi
                            var orderId = result.order_id;
                            
                            // Reset flags setelah timeout
                            setTimeout(function() {
                                paymentInProgress = false;
                                currentOrderId = null;
                                paymentStartTime = null;
                            }, 10000);
                            
                            // LANGSUNG CANCEL jika user tutup terlalu cepat
                            if (elapsedTime < minimumPaymentTime) {
                                console.log('❌ User closed too quickly (' + elapsedTime + 'ms < ' + minimumPaymentTime + 'ms) - CANCELLING');
                                
                                handlePaymentCancelled(orderId, true);
                                
                                if (currentNotification) {
                                    currentNotification();
                                }
                                currentNotification = showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                                submitBtn.innerHTML = originalText;
                                submitBtn.disabled = false;
                                
                                // STOP - jangan lanjut ke pengecekan API
                                return;
                            }
                            
                            console.log('⏰ User spent enough time (' + elapsedTime + 'ms) - checking payment status...');
                            
                            // Jika lebih dari 5 detik, cek status dulu
                            fetch('/NexusFigure/api/check_payment.php?order_id=' + orderId)
                            .then(function(response) {
                                return response.json();
                            })
                            .then(function(data) {
                                console.log('📊 Payment status response:', data);
                                
                                paymentInProgress = false;
                                
                                if (!data.success) {
                                    console.log('❌ Check payment failed - CANCELLING');
                                    handlePaymentCancelled(orderId, true);
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    currentNotification = showNotification('Pembayaran dibatalkan.', 'warning');
                                    submitBtn.innerHTML = originalText;
                                    submitBtn.disabled = false;
                                    return;
                                }
                                
                                var paymentStatus = data.payment_status;
                                console.log('Current payment status:', paymentStatus);
                                
                                // Jika status masih waiting_payment, user benar-benar cancel
                                if (paymentStatus === 'waiting_payment') {
                                    console.log('❌ Status still waiting_payment - user cancelled without selecting method');
                                    handlePaymentCancelled(orderId, true);
                                    
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    currentNotification = showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                                    submitBtn.innerHTML = originalText;
                                    submitBtn.disabled = false;
                                } else if (paymentStatus === 'pending') {
                                    // Status pending - user sudah pilih metode, redirect ke pending page
                                    console.log('✅ Status is pending - user selected payment method, redirecting...');
                                    if (currentNotification) {
                                        currentNotification();
                                        currentNotification = null;
                                    }
                                    window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                                } else if (paymentStatus === 'paid' || paymentStatus === 'settlement') {
                                    // Pembayaran sukses
                                    console.log('✅ Payment successful - redirecting to success page');
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    window.location.href = '/NexusFigure/pages/order_success.php?order_id=' + orderId;
                                } else {
                                    // Status lainnya (expired, failed, etc)
                                    console.log('⚠️ Payment status:', paymentStatus, '- redirecting to pending page');
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                                }
                            })
                            .catch(function(error) {
                                console.error('❌ Error checking payment status:', error);
                                
                                paymentInProgress = false;
                                
                                // Jika error dan waktu < 10 detik, anggap cancel
                                if (elapsedTime < 10000) {
                                    console.log('Error occurred and time < 10s - CANCELLING');
                                    handlePaymentCancelled(orderId, true);
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    currentNotification = showNotification('Pembayaran dibatalkan', 'warning');
                                    submitBtn.innerHTML = originalText;
                                    submitBtn.disabled = false;
                                } else {
                                    console.log('Error occurred but time >= 10s - redirecting to pending');
                                    window.location.href = '/NexusFigure/pages/order_pending.php?order_number=' + result.order_number;
                                }
                            });
                        }
                    });
                } else {
                    openVTWeb(result.snap_token, result.order_id);
                }
            })
            .catch(function(error) {
                console.error('❌ Error creating order:', error);
                if (currentNotification) {
                    currentNotification();
                }
                currentNotification = showNotification('Error: ' + error.message, 'error');
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        }
        
        function processOrderWithFallback() {
            var orderData = {
                full_name: fullName,
                email: email,
                phone: phone,
                address: address,
                city: city,
                province: province,
                postal_code: postalCode,
                payment_method: paymentMethod.value,
                notes: document.getElementById('notes').value.trim(),
                shipping_cost: <?php echo $shippingCost; ?>,
                cart_items: <?php echo json_encode($cartItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                is_direct_buy: <?php echo $isDirectBuy ? 'true' : 'false'; ?>,
                user_id: <?php echo $userId; ?>,
                product_details: [] // Tambahkan array untuk detail produk
            };
            
            // Tambahkan detail produk ke array
            <?php foreach ($cartItems as $item): ?>
            orderData.product_details.push({
                id_produk: <?php echo $item['id_produk']; ?>,
                nama_produk: "<?php echo addslashes($item['nama_produk']); ?>",
                quantity: <?php echo $item['quantity']; ?>,
                harga: <?php echo $item['harga']; ?>,
                stok: <?php echo $item['stok']; ?>
            });
            <?php endforeach; ?>
            
            <?php if ($isDirectBuy): ?>
            orderData.product_id = <?php echo $productId; ?>;
            orderData.quantity = <?php echo $quantity; ?>;
            <?php endif; ?>
            
            if (currentNotification) {
                currentNotification();
            }
            
            currentNotification = showNotification('Menggunakan metode pembayaran alternatif...', 'info');
            
            fetch('/NexusFigure/api/create_order.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(orderData)
            })
            .then(function(response) {
                return response.json();
            })
            .then(function(result) {
                if (result.success && result.snap_token) {
                    if (currentNotification) {
                        currentNotification();
                    }
                    currentNotification = showNotification('Order created! Using alternative payment...', 'success');
                    openVTWeb(result.snap_token, result.order_id);
                } else {
                    throw new Error(result.message || 'Order creation failed');
                }
            })
            .catch(function(error) {
                console.error('❌ Fallback error:', error);
                if (currentNotification) {
                    currentNotification();
                }
                currentNotification = showNotification('Error: ' + error.message, 'error');
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        }
        
        function openVTWeb(token, orderId) {
            var vtwebUrl = 'https://app.sandbox.midtrans.com/snap/v2/vtweb/' + token;
            
            if (currentNotification) {
                currentNotification();
                currentNotification = null;
            }
            
            // Set waktu mulai pembayaran
            paymentStartTime = Date.now();
            
            var paymentWindow = window.open(vtwebUrl, 'midtrans_payment', 
                'width=500,height=700,scrollbars=yes,resizable=yes');
            
            if (paymentWindow) {
                currentNotification = showNotification('Payment page opened in new window!', 'success');
                
                var checkWindow = setInterval(function() {
                    if (paymentWindow.closed) {
                        clearInterval(checkWindow);
                        
                        var elapsedTime = paymentStartTime ? Date.now() - paymentStartTime : 0;
                        console.log('VT-Web window closed after', elapsedTime, 'ms');
                        
                        // Jika user tutup terlalu cepat (< 5 detik), anggap cancel
                        if (elapsedTime < minimumPaymentTime) {
                            console.log('User closed VT-Web too quickly - cancelling order');
                            paymentStartTime = null;
                            handlePaymentCancelled(orderId, true);
                            
                            if (currentNotification) {
                                currentNotification();
                            }
                            currentNotification = showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                            return;
                        }
                        
                        // Cek status pembayaran setelah window ditutup
                        fetch('/NexusFigure/api/check_payment.php?order_id=' + orderId)
                        .then(function(response) {
                            return response.json();
                        })
                        .then(function(data) {
                            console.log('Payment status after VT-Web close:', data);
                            paymentStartTime = null;
                            
                            if (data.success) {
                                // Jika masih waiting_payment, user cancel tanpa pilih metode
                                if (data.payment_status === 'waiting_payment') {
                                    console.log('Payment still waiting - user cancelled VT-Web without selecting method');
                                    handlePaymentCancelled(orderId, true);
                                    
                                    if (currentNotification) {
                                        currentNotification();
                                    }
                                    currentNotification = showNotification('Pembayaran dibatalkan. Stok dikembalikan.', 'warning');
                                } else if (data.payment_status === 'pending') {
                                    // Status pending - user sudah pilih metode, redirect ke pending page
                                    console.log('Payment status is pending - user selected payment method');
                                    if (currentNotification) {
                                        currentNotification();
                                        currentNotification = null;
                                    }
                                    window.location.href = '/NexusFigure/pages/order_pending.php?order_id=' + orderId;
                                    return;
                                } else if (data.payment_status === 'paid' || data.payment_status === 'settlement') {
                                    // Pembayaran sukses
                                    if (currentNotification) {
                                        currentNotification();
                                        currentNotification = null;
                                    }
                                    window.location.href = '/NexusFigure/pages/order_success.php?order_id=' + orderId;
                                    return;
                                } else {
                                    // Status lainnya
                                    if (currentNotification) {
                                        currentNotification();
                                        currentNotification = null;
                                    }
                                    window.location.href = '/NexusFigure/pages/order_pending.php?order_id=' + orderId;
                                    return;
                                }
                            } else {
                                // Error atau order not found - cancel
                                handlePaymentCancelled(orderId, true);
                            }
                        })
                        .catch(function(error) {
                            console.error('Error checking VT-Web payment:', error);
                            paymentStartTime = null;
                            // Jika error dan waktu < 5 detik, cancel
                            if (elapsedTime < minimumPaymentTime) {
                                handlePaymentCancelled(orderId, true);
                            } else {
                                // Jika lebih dari 5 detik, asumsikan user sudah coba bayar
                                window.location.href = '/NexusFigure/pages/order_pending.php?order_id=' + orderId;
                            }
                        });
                    }
                }, 1000);
                
            } else {
                currentNotification = showNotification('Popup blocked! Redirecting to payment page...', 'warning');
                setTimeout(function() {
                    if (currentNotification) {
                        currentNotification();
                        currentNotification = null;
                    }
                    window.location.href = vtwebUrl;
                }, 2000);
            }
            
            setTimeout(function() {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }, 3000);
        }
    });
    
    // Pre-check Snap.js saat page load
    document.addEventListener('DOMContentLoaded', function() {
        console.log('DOM loaded, checking Snap.js...');
        
        if (isSnapLoaded()) {
            console.log('✅ Snap.js pre-loaded');
        } else {
            console.log('⏳ Snap.js not pre-loaded, will load on demand');
        }
    });
</script>
</body>
</html>