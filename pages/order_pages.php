<?php
// File: /NexusFigure/pages/order_success.php
session_start();

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$orderNumber = $_GET['order_number'] ?? '';

// If no order number, send user back to marketplace
if (empty($orderNumber)) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

// SAFE REDIRECT: this file was deprecated/duplicated. Redirect to the
// canonical `order_success.php` page while preserving the query string.
// Keeping the rest of the original content below as a fallback so this
// change is non-destructive and easily reversible.
$qs = isset($_SERVER['QUERY_STRING']) ? ltrim($_SERVER['QUERY_STRING'], '?') : '';
$redirect = '/NexusFigure/pages/order_success.php' . (!empty($qs) ? ('?' . $qs) : '');
header('Location: ' . $redirect);
exit;

require_once '../db.php';
$conn = get_db_connection();

// Get order details
$stmt = $conn->prepare("SELECT * FROM orders WHERE order_number = ? AND id_account = ?");
$stmt->bind_param("si", $orderNumber, $_SESSION['user_id']);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

if (!$order) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran Berhasil - Nexus Figura</title>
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
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .success-container {
            background: white;
            border-radius: 20px;
            padding: 50px;
            max-width: 600px;
            text-align: center;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }

        .success-icon {
            font-size: 80px;
            margin-bottom: 20px;
            animation: scaleIn 0.5s ease-out;
            color: #28a745;
        }

        @keyframes scaleIn {
            from {
                transform: scale(0);
            }
            to {
                transform: scale(1);
            }
        }

        h1 {
            font-size: 32px;
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .order-number {
            font-size: 18px;
            color: #6c757d;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .order-number strong {
            color: #00aa5b;
            font-weight: 700;
        }

        .info-box {
            background: linear-gradient(135deg, #f0fdff, #fff5f8);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            text-align: left;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            align-items: center;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: #495057;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-value {
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .button-group {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #a8edea, #fed6e3);
            color: #2c3e50;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(168, 237, 234, 0.4);
        }

        .btn-secondary {
            background: #f8f9fa;
            color: #495057;
        }

        .btn-secondary:hover {
            background: #e9ecef;
        }
    </style>
</head>
<body>
    <div class="success-container">
        <div class="success-icon"><i class="fas fa-check-circle"></i></div>
        <h1><i class="fas fa-check-circle"></i> Pembayaran Berhasil!</h1>
        <p class="order-number">
            <i class="fas fa-hashtag"></i> Order Number: <strong><?php echo htmlspecialchars($orderNumber); ?></strong>
        </p>
        
        <div class="info-box">
            <div class="info-row">
                <span class="info-label"><i class="fas fa-money-bill-wave"></i> Total Pembayaran</span>
                <span class="info-value">Rp <?php echo number_format($order['total_price'], 0, ',', '.'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label"><i class="fas fa-credit-card"></i> Metode Pembayaran</span>
                <span class="info-value"><?php echo strtoupper($order['payment_method']); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label"><i class="fas fa-info-circle"></i> Status</span>
                <span class="info-value" style="color: #00aa5b; font-weight: 700;">
                    <i class="fas fa-check"></i> LUNAS
                </span>
            </div>
        </div>

        <p style="color: #6c757d; margin-bottom: 30px; display: flex; align-items: center; justify-content: center; gap: 10px;">
            <i class="fas fa-thumbs-up"></i> Terima kasih atas pembelian Anda! Pesanan Anda sedang diproses dan akan segera dikirim.
        </p>

        <div class="button-group">
            <a href="/NexusFigure/pages/order_history.php" class="btn btn-primary">
                <i class="fas fa-history"></i> Lihat Pesanan
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="btn btn-secondary">
                <i class="fas fa-shopping-cart"></i> Belanja Lagi
            </a>
        </div>
    </div>
</body>
</html>

<?php
// ============================================================
// File: /NexusFigure/pages/order_pending.php
// ============================================================
?>

<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$orderNumber = $_GET['order_number'] ?? '';
$paymentCode = $_GET['payment_code'] ?? '';

if (empty($orderNumber)) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}

require_once '../db.php';
$conn = get_db_connection();

$stmt = $conn->prepare("SELECT * FROM orders WHERE order_number = ? AND id_account = ?");
$stmt->bind_param("si", $orderNumber, $_SESSION['user_id']);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

if (!$order) {
    header("Location: /NexusFigure/pages/marketplace.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menunggu Pembayaran - Nexus Figura</title>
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
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .pending-container {
            background: white;
            border-radius: 20px;
            padding: 50px;
            max-width: 600px;
            text-align: center;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }

        .pending-icon {
            font-size: 80px;
            margin-bottom: 20px;
            animation: pulse 2s ease-in-out infinite;
            color: #ff9a9e;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
        }

        h1 {
            font-size: 32px;
            color: #2c3e50;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }

        .order-number {
            font-size: 18px;
            color: #6c757d;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .order-number strong {
            color: #ff9a9e;
            font-weight: 700;
        }

        .info-box {
            background: linear-gradient(135deg, #fff5f8, #f0fdff);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            text-align: left;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            align-items: center;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: #495057;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-value {
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .payment-code {
            background: #2c3e50;
            color: white;
            padding: 15px;
            border-radius: 10px;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: 2px;
            margin: 20px 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .instructions {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            text-align: left;
            margin-bottom: 30px;
        }

        .instructions h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .instructions ol {
            margin-left: 20px;
        }

        .instructions li {
            color: #495057;
            margin-bottom: 10px;
            line-height: 1.6;
            display: flex;
            align-items: flex-start;
            gap: 8px;
        }

        .instructions li:before {
            content: "•";
            color: #ff9a9e;
            font-weight: bold;
            font-size: 18px;
        }

        .button-group {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #a8edea, #fed6e3);
            color: #2c3e50;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(168, 237, 234, 0.4);
        }

        .btn-secondary {
            background: #f8f9fa;
            color: #495057;
        }

        .btn-secondary:hover {
            background: #e9ecef;
        }
    </style>
</head>
<body>
    <div class="pending-container">
        <div class="pending-icon"><i class="fas fa-clock"></i></div>
        <h1><i class="fas fa-clock"></i> Menunggu Pembayaran</h1>
        <p class="order-number">
            <i class="fas fa-hashtag"></i> Order Number: <strong><?php echo htmlspecialchars($orderNumber); ?></strong>
        </p>
        
        <?php if ($paymentCode): ?>
        <div class="payment-code">
            <i class="fas fa-qrcode"></i> <?php echo htmlspecialchars($paymentCode); ?>
        </div>
        <?php endif; ?>
        
        <div class="info-box">
            <div class="info-row">
                <span class="info-label"><i class="fas fa-money-bill-wave"></i> Total Pembayaran</span>
                <span class="info-value">Rp <?php echo number_format($order['total_price'], 0, ',', '.'); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label"><i class="fas fa-credit-card"></i> Metode Pembayaran</span>
                <span class="info-value"><?php echo strtoupper($order['payment_method']); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label"><i class="fas fa-info-circle"></i> Status</span>
                <span class="info-value" style="color: #ff9a9e; font-weight: 700;">
                    <i class="fas fa-clock"></i> MENUNGGU PEMBAYARAN
                </span>
            </div>
        </div>

        <div class="instructions">
            <h3><i class="fas fa-list-alt"></i> Cara Pembayaran:</h3>
            <ol>
                <li>Silakan selesaikan pembayaran melalui metode yang telah dipilih</li>
                <li>Gunakan kode pembayaran di atas jika diperlukan</li>
                <li>Setelah pembayaran berhasil, status pesanan akan otomatis diupdate</li>
                <li>Anda akan menerima konfirmasi melalui email</li>
            </ol>
        </div>

        <p style="color: #6c757d; margin-bottom: 30px; display: flex; align-items: center; justify-content: center; gap: 10px;">
            <i class="fas fa-exclamation-triangle"></i> Pesanan akan dibatalkan otomatis jika pembayaran tidak diselesaikan dalam 24 jam.
        </p>

        <div class="button-group">
            <a href="/NexusFigure/pages/order_history.php" class="btn btn-primary">
                <i class="fas fa-history"></i> Lihat Pesanan
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    <script>
        // Auto refresh setiap 10 detik untuk cek status pembayaran
        setTimeout(() => {
            location.reload();
        }, 10000);
    </script>
</body>
</html>