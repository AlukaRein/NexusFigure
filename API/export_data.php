<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$conn = get_db_connection();

// Get user data
$userData = [];

// Account info
$stmt = $conn->prepare("SELECT id_account, nama, email, telepon, alamat, role, created_at FROM account WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData['account'] = $result->fetch_assoc();
$stmt->close();

// Cart items
$stmt = $conn->prepare("SELECT c.*, p.nama_produk, p.harga FROM cart c JOIN produk p ON c.id_produk = p.id_produk WHERE c.id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData['cart'] = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Wishlist
$stmt = $conn->prepare("SELECT w.*, p.nama_produk, p.harga FROM wishlist w JOIN produk p ON w.id_produk = p.id_produk WHERE w.id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData['wishlist'] = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Transactions
$stmt = $conn->prepare("SELECT * FROM transaksi WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData['transactions'] = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Settings
$stmt = $conn->prepare("SELECT * FROM user_settings WHERE id_account = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$userData['settings'] = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$conn->close();

// Create JSON file
$filename = 'user_data_' . $userId . '_' . date('Ymd_His') . '.json';
$jsonData = json_encode($userData, JSON_PRETTY_PRINT);

// Send email with data (in production, you should attach the file)
$userEmail = $userData['account']['email'];
$userName = $userData['account']['nama'];

$subject = "Data Ekspor Akun Anda - Nexus Figura Shop";
$message = "
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #bb773cff; color: white; padding: 20px; text-align: center; }
        .content { padding: 20px; background: #f9f9f9; }
    </style>
</head>
<body>
    <div class='container'>
        <div class='header'>
            <h1>Data Ekspor Akun</h1>
        </div>
        <div class='content'>
            <p>Halo <strong>$userName</strong>,</p>
            <p>Berikut adalah ringkasan data akun Anda:</p>
            <ul>
                <li>Total item di cart: " . count($userData['cart']) . "</li>
                <li>Total item di wishlist: " . count($userData['wishlist']) . "</li>
                <li>Total transaksi: " . count($userData['transactions']) . "</li>
            </ul>
            <p>Data lengkap dalam format JSON telah disiapkan dan akan dikirimkan sebagai attachment (fitur dalam pengembangan).</p>
            <p>Jika Anda tidak meminta ekspor data ini, abaikan email ini.</p>
        </div>
    </div>
</body>
</html>
";

$headers = "MIME-Version: 1.0" . "\r\n";
$headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
$headers .= "From: Nexus Figura Shop <noreply@nexusfigura.com>" . "\r\n";

if (mail($userEmail, $subject, $message, $headers)) {
    echo json_encode([
        'success' => true,
        'message' => 'Permintaan ekspor data telah dikirim ke email Anda',
        'data_summary' => [
            'cart_items' => count($userData['cart']),
            'wishlist_items' => count($userData['wishlist']),
            'transactions' => count($userData['transactions'])
        ]
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Gagal mengirim email'
    ]);
}
?>