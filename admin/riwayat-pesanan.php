<?php
session_start();
include '../db.php';

// Cek auth
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

// Cek parameter
if (!isset($_GET['customer_id']) || !is_numeric($_GET['customer_id'])) {
    header("Location: daftar-pelanggan.php");
    exit;
}

$customer_id = intval($_GET['customer_id']);

// Ambil data pelanggan
$customer = null;
$conn = get_db_connection();
if ($conn) {
    $stmt = $conn->prepare("SELECT username FROM account WHERE id_account = ?");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $customer = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pesanan - Nexus Figura Shop</title>
    <style>
        /* Style sama seperti detail-pelanggan.php */
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-left">
                <h1>Riwayat Pesanan <?php echo htmlspecialchars($customer['username']); ?></h1>
                <p>Semua pesanan yang dibuat oleh pelanggan</p>
            </div>
            <a href="detail-pelanggan.php?id=<?php echo $customer_id; ?>" class="back-btn">
                ← Kembali ke Detail Pelanggan
            </a>
        </div>
        <!-- Tampilkan semua pesanan dengan pagination -->
    </div>
</body>
</html>