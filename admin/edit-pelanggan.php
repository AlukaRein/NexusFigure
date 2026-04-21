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
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: daftar-pelanggan.php");
    exit;
}

$customer_id = intval($_GET['id']);
$message = '';
$message_type = '';

// Ambil data pelanggan
$customer = null;
$conn = get_db_connection();
if ($conn) {
    $stmt = $conn->prepare("SELECT * FROM account WHERE id_account = ? AND role = 'buyer'");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $customer = $result->fetch_assoc();
    } else {
        header("Location: daftar-pelanggan.php");
        exit;
    }
    $stmt->close();
    $conn->close();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $status = trim($_POST['status']);
    
    $conn = get_db_connection();
    if ($conn) {
        $stmt = $conn->prepare("UPDATE account SET username = ?, email = ?, phone = ?, address = ?, status = ?, updated_at = NOW() WHERE id_account = ?");
        $stmt->bind_param("sssssi", $username, $email, $phone, $address, $status, $customer_id);
        
        if ($stmt->execute()) {
            $message = 'Data pelanggan berhasil diperbarui!';
            $message_type = 'success';
            // Update local data
            $customer['username'] = $username;
            $customer['email'] = $email;
            $customer['phone'] = $phone;
            $customer['address'] = $address;
            $customer['status'] = $status;
        } else {
            $message = 'Gagal memperbarui data: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Pelanggan - Nexus Figura Shop</title>
    <style>
        /* Tambahkan style yang sama seperti detail-pelanggan.php */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        .header { margin-bottom: 30px; }
        .header h1 { color: #3e220f; margin-bottom: 10px; }
        .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .form-group { margin-bottom: 20px; }
        .form-label { display: block; margin-bottom: 8px; font-weight: 600; color: #333; }
        .form-input { width: 100%; padding: 12px; border: 2px solid #ddd; border-radius: 8px; font-size: 16px; }
        .form-input:focus { outline: none; border-color: #bb773cff; }
        .btn { padding: 12px 24px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .btn-primary { background: #bb773cff; color: white; }
        .btn-secondary { background: #6c757d; color: white; margin-left: 10px; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Edit Pelanggan</h1>
            <p>Perbarui informasi pelanggan</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="form-card">
            <form method="POST" action="">
                <div class="form-group">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-input" 
                           value="<?php echo htmlspecialchars($customer['username']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-input" 
                           value="<?php echo htmlspecialchars($customer['email']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Telepon</label>
                    <input type="tel" name="phone" class="form-input" 
                           value="<?php echo htmlspecialchars($customer['phone']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Alamat</label>
                    <textarea name="address" class="form-input" rows="4" required><?php echo htmlspecialchars($customer['address']); ?></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-input" required>
                        <option value="active" <?php echo $customer['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $customer['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        <option value="banned" <?php echo $customer['status'] === 'banned' ? 'selected' : ''; ?>>Banned</option>
                    </select>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    <a href="detail-pelanggan.php?id=<?php echo $customer_id; ?>" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>