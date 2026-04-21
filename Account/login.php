<?php
session_start();
include '../db.php';

// Konstanta untuk pengaturan blokir
define('MAX_LOGIN_ATTEMPTS', 5);
define('BLOCK_DURATION_MINUTES', 5);

// Inisialisasi variabel error di awal
$error = '';
$is_blocked_due_to_attempts = false;
$block_reason = '';
$remaining_minutes = 0;
$blocked_until = '';

// Buat folder logs jika belum ada
$log_dir = __DIR__ . '/../logs';
if (!file_exists($log_dir)) {
    mkdir($log_dir, 0755, true);
}

// Buat file log jika belum ada
$log_file = $log_dir . '/login_attempts.log';
if (!file_exists($log_file)) {
    file_put_contents($log_file, "=== Login Attempts Log ===\n" . date('Y-m-d H:i:s') . " - Log file created\n");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $identifier = trim($_POST['identifier']);
    $password = trim($_POST['password']);
    $ip_address = $_SERVER['REMOTE_ADDR'];

    $conn = get_db_connection();

    if (!$conn) {
        $error = "❌ Koneksi database gagal.";
    } else {
        // Tentukan query: login bisa pakai email ATAU nama
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $query = "SELECT * FROM account WHERE email = ? LIMIT 1";
        } else {
            $query = "SELECT * FROM account WHERE username = ? LIMIT 1";
        }

        $stmt = $conn->prepare($query);
        if (!$stmt) {
            $error = "❌ Error dalam persiapan query.";
        } else {
            $stmt->bind_param("s", $identifier);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // CEK APAKAH USER DIBLOKIR KARENA TERLALU BANYAK PERCOBAAN
                $is_blocked_due_to_attempts = false;
                $block_reason = "";
                $remaining_minutes = 0;
                
                if (isset($user['login_attempts']) && $user['login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
                    // Cek waktu blokir terakhir
                    if (isset($user['last_attempt_time']) && !empty($user['last_attempt_time'])) {
                        $last_attempt = new DateTime($user['last_attempt_time']);
                        $now = new DateTime();
                        $interval = $last_attempt->diff($now);
                        $minutes_passed = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;
                        
                        if ($minutes_passed < BLOCK_DURATION_MINUTES) {
                            $is_blocked_due_to_attempts = true;
                            $remaining_minutes = BLOCK_DURATION_MINUTES - $minutes_passed;
                            $block_reason = "Akun Anda diblokir sementara karena terlalu banyak percobaan login gagal. Tunggu {$remaining_minutes} menit lagi.";
                        } else {
                            // Reset percobaan login setelah waktu blokir habis
                            $reset_stmt = $conn->prepare("UPDATE account SET login_attempts = 0, last_attempt_time = NULL WHERE id_account = ?");
                            $reset_stmt->bind_param("i", $user['id_account']);
                            $reset_stmt->execute();
                            $reset_stmt->close();
                        }
                    } else {
                        $is_blocked_due_to_attempts = true;
                        $block_reason = "Akun Anda diblokir karena terlalu banyak percobaan login gagal.";
                    }
                }
                
                // CEK APAKAH USER DIBLOKIR (baik oleh admin maupun karena percobaan login)
                if ((isset($user['is_blocked']) && $user['is_blocked'] == 1) || $is_blocked_due_to_attempts) {
                    $error = $is_blocked_due_to_attempts ? "❌ " . $block_reason : "❌ Akun Anda telah diblokir. Silakan hubungi administrator.";
                    
                    // Catat log blokir ke file log
                    $log_message = date('Y-m-d H:i:s') . " - Account blocked: " . $user['username'] . 
                                  " (ID: " . $user['id_account'] . ") - IP: " . $ip_address . 
                                  " - Reason: " . ($is_blocked_due_to_attempts ? "Too many attempts" : "Admin blocked") . "\n";
                    error_log($log_message, 3, $log_file);
                    
                } else {
                    // Verifikasi password
                    if (password_verify($password, $user['password'])) {
                        // LOGIN BERHASIL - Reset login_attempts
                        $reset_stmt = $conn->prepare("UPDATE account SET login_attempts = 0, last_attempt_time = NULL WHERE id_account = ?");
                        $reset_stmt->bind_param("i", $user['id_account']);
                        $reset_stmt->execute();
                        $reset_stmt->close();
                        
                        // Set session jika berhasil login
                        $_SESSION['user_id'] = $user['id_account'];
                        $_SESSION['full_name'] = $user['username'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['is_logged_in'] = true;

                        // Catat login berhasil ke file log
                        $log_message = date('Y-m-d H:i:s') . " - Login success: " . $user['username'] . 
                                      " (ID: " . $user['id_account'] . ") - IP: " . $ip_address . "\n";
                        error_log($log_message, 3, $log_file);

                        // Redirect berdasarkan role
                        if ($user['role'] === 'admin' || $user['role'] === 'penjual') {
                            header("Location: /NexusFigure/admin/dashboard.php");
                        } else {
                            header("Location: /NexusFigure/index.php");
                        }
                        exit;
                    } else {
                        // LOGIN GAGAL - Tambah login_attempts
                        $attempts = isset($user['login_attempts']) ? $user['login_attempts'] + 1 : 1;
                        $now = date('Y-m-d H:i:s');
                        
                        $update_stmt = $conn->prepare("UPDATE account SET login_attempts = ?, last_attempt_time = ? WHERE id_account = ?");
                        $update_stmt->bind_param("isi", $attempts, $now, $user['id_account']);
                        $update_stmt->execute();
                        $update_stmt->close();
                        
                        $remaining_attempts = MAX_LOGIN_ATTEMPTS - $attempts;
                        
                        if ($remaining_attempts > 0) {
                            $error = "❌ Password salah! Percobaan ke-$attempts. Sisa percobaan: $remaining_attempts";
                        } else {
                            $error = "❌ Password salah! Akun akan diblokir sementara selama " . BLOCK_DURATION_MINUTES . " menit.";
                        }
                        
                        // Catat login gagal ke file log
                        $log_message = date('Y-m-d H:i:s') . " - Login failed: " . $identifier . 
                                      " (User ID: " . $user['id_account'] . ") - IP: " . $ip_address . 
                                      " - Attempt: " . $attempts . "/" . MAX_LOGIN_ATTEMPTS . "\n";
                        error_log($log_message, 3, $log_file);
                    }
                }
            } else {
                $error = "❌ Username atau email tidak ditemukan!";
                
                // Catat percobaan login dengan user tidak ditemukan
                $log_message = date('Y-m-d H:i:s') . " - User not found: " . $identifier . 
                              " - IP: " . $ip_address . "\n";
                error_log($log_message, 3, $log_file);
            }

            $stmt->close();
        }
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Nexus Figura Shop</title>
    <!-- Load Font Awesome di head -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
            width: 100%;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f9f5eb 0%, #fff8e1 100%);
            color: #333;
            min-height: 100vh;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
            overflow-y: auto; /* PERUBAHAN: Biarkan scroll vertikal */
        }

        body::before {
            content: '';
            position: fixed; /* PERUBAHAN: Gunakan fixed agar background tidak scroll */
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 30%, rgba(187, 119, 60, 0.1) 0%, transparent 50%);
            animation: float 20s infinite linear;
            z-index: -1;
        }

        @keyframes float {
            0%, 100% { transform: rotate(0deg) translate(0, 0); }
            25% { transform: rotate(1deg) translate(5px, 5px); }
            75% { transform: rotate(-1deg) translate(-5px, -5px); }
        }

        .auth-container {
            width: 100%;
            max-width: 450px;
            position: relative;
            z-index: 10;
            margin: 40px auto; /* PERUBAHAN: Tambah margin atas bawah */
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 0;
        }

        .auth-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 24px;
            padding: 40px;
            width: 100%;
            box-shadow: 
                0 20px 60px rgba(187, 119, 60, 0.15),
                0 8px 32px rgba(0, 0, 0, 0.08),
                inset 0 1px 0 rgba(255, 255, 255, 0.8);
            border: 1px solid rgba(255, 193, 112, 0.2);
            animation: slideUp 0.6s ease-out;
            max-height: none; /* PERUBAHAN: Hilangkan batas tinggi */
            overflow: visible; /* PERUBAHAN: Biarkan konten overflow */
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .auth-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .auth-logo {
            display: inline-block;
        }

        .auth-logo img {
            height: 150px;
            width: auto;
            transition: transform 0.3s ease;
        }

        .auth-logo:hover img {
            transform: scale(1.05);
        }

        .auth-header h1 {
            font-size: 32px;
            font-weight: 700;
            color: #3e220f;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .auth-header p {
            color: #666;
            font-size: 16px;
        }

        .alert {
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-weight: 600;
            animation: slideUp 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
            word-break: break-word; /* PERUBAHAN: Biarkan teks wrap */
        }

        .alert-error {
            background: rgba(244, 67, 54, 0.1);
            border: 2px solid #f44336;
            color: #c62828;
        }

        .alert-warning {
            background: rgba(255, 152, 0, 0.1);
            border: 2px solid #ff9800;
            color: #ef6c00;
        }

        .alert-info {
            background: rgba(33, 150, 243, 0.1);
            border: 2px solid #2196f3;
            color: #1565c0;
        }

        .form-group {
            margin-bottom: 24px;
            position: relative;
        }

        .input-wrapper {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid rgba(255, 193, 112, 0.3);
            border-radius: 12px;
            font-size: 16px;
            background: rgba(255, 248, 225, 0.6);
            color: #3e220f;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-input:focus {
            outline: none;
            border-color: #bb773cff;
            background: white;
            box-shadow: 0 0 0 4px rgba(187, 119, 60, 0.15);
            transform: translateY(-2px);
        }

        .form-input::placeholder {
            color: rgba(142, 103, 73, 0.5);
        }

        .floating-label {
            position: absolute;
            left: 20px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255, 248, 225, 0.9);
            padding: 0 8px;
            color: rgba(142, 103, 73, 0.7);
            transition: all 0.3s ease;
            pointer-events: none;
        }

        .form-input:focus + .floating-label,
        .form-input:not(:placeholder-shown) + .floating-label {
            top: 0;
            font-size: 14px;
            color: #bb773cff;
            background: white;
            transform: translateY(-50%);
        }

        .password-toggle {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: rgba(142, 103, 73, 0.7);
            cursor: pointer;
            font-size: 18px;
            padding: 0;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.3s ease;
        }
        
        .password-toggle:hover {
            color: #bb773cff;
        }

        .password-toggle i {
            font-size: 18px;
            line-height: 1;
        }

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 20px 0 30px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            user-select: none;
        }

        .remember-me input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #bb773cff;
        }

        .forgot-password {
            color: #bb773cff;
            text-decoration: none;
            font-weight: 600;
            font-size: 15px;
            transition: all 0.3s ease;
        }

        .forgot-password:hover {
            color: #8d6749ff;
            text-decoration: underline;
        }

        .contact-admin {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #666;
            border-left: 4px solid #bb773cff;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            word-break: break-word; /* PERUBAHAN: Biarkan teks wrap */
        }

        .contact-admin i {
            color: #bb773cff;
            margin-top: 2px;
        }

        .contact-admin a {
            color: #bb773cff;
            font-weight: 600;
            text-decoration: none;
        }

        .contact-admin a:hover {
            text-decoration: underline;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 18px 24px;
            background: linear-gradient(135deg, #bb773cff, #8d6749ff);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.6s;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(187, 119, 60, 0.4);
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn:active {
            transform: translateY(-1px);
        }

        .btn-text {
            position: relative;
            z-index: 1;
        }

        .btn-disabled {
            background: #cccccc !important;
            cursor: not-allowed !important;
        }

        .btn-disabled:hover {
            transform: none !important;
            box-shadow: none !important;
        }

        .btn-disabled:hover::before {
            left: -100% !important;
        }

        .loading {
            display: none;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top: 2px solid white;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-left: 10px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .auth-link {
            text-align: center;
            margin-top: 24px;
            font-size: 15px;
            color: #666;
        }

        .auth-link a {
            color: #bb773cff;
            text-decoration: none;
            font-weight: 700;
            transition: all 0.3s ease;
            position: relative;
        }

        .auth-link a::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 2px;
            background: #bb773cff;
            transition: width 0.3s ease;
        }

        .auth-link a:hover::after {
            width: 100%;
        }

        .attempts-warning {
            background: #fff3e0;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #e65100;
            border-left: 4px solid #ff9800;
            display: none;
            align-items: center;
            gap: 10px;
        }

        .blocked-notice {
            background: #ffebee;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 20px;
            border: 2px solid #f44336;
            animation: pulse 2s infinite;
            word-break: break-word; /* PERUBAHAN: Biarkan teks wrap */
        }

        @keyframes pulse {
            0%, 100% { border-color: #f44336; }
            50% { border-color: #ff8a80; }
        }

        .attempts-count {
            background: #e3f2fd;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #1565c0;
            border-left: 4px solid #2196f3;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .countdown-timer {
            background: #fff8e1;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #f57c00;
            border-left: 4px solid #ffb300;
            display: flex;
            align-items: center;
            gap: 10px;
            word-break: break-word; /* PERUBAHAN: Biarkan teks wrap */
        }

        /* PERUBAHAN: Media query untuk tampilan mobile */
        @media (max-width: 768px) {
            body {
                padding: 10px;
                display: block; /* PERUBAHAN: Ubah dari flex ke block */
                overflow-y: auto; /* Pastikan bisa scroll di mobile */
            }
            
            .auth-container {
                margin: 20px auto;
                padding: 10px 0;
                min-height: auto;
                display: block;
            }
            
            .auth-card {
                padding: 30px 20px;
                margin: 0;
                max-width: 100%;
            }
            
            .auth-header h1 {
                font-size: 28px;
            }
            
            .auth-logo img {
                height: 120px;
            }
            
            .remember-forgot {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .contact-admin {
                font-size: 13px;
                padding: 12px;
            }
        }

        @media (max-width: 480px) {
            .auth-card {
                padding: 24px 16px;
            }
            
            .auth-logo img {
                height: 100px;
            }
            
            .form-input {
                padding: 14px 16px;
            }
            
            .btn {
                padding: 16px 20px;
            }
            
            .alert {
                padding: 12px 16px;
                font-size: 14px;
            }
            
            .auth-header h1 {
                font-size: 24px;
            }
            
            .auth-header p {
                font-size: 14px;
            }
        }

        /* PERUBAHAN: Styling tambahan untuk konten panjang */
        .long-content {
            max-height: none;
            overflow-y: visible;
        }

        /* PERUBAHAN: Tambahan untuk scroll smooth */
        .scrollable-container {
            max-height: 80vh;
            overflow-y: auto;
            scroll-behavior: smooth;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <a href="/NexusFigure/index.php" class="auth-logo">
                    <img src="/NexusFigure/NexusFigure.png" alt="Nexus Figura Shop">
                </a>
                <h1>Login</h1>
                <p>Selamat datang kembali!</p>
            </div>

            <?php if (!empty($error)): ?>
                <?php if (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false): ?>
                <div class="blocked-notice">
                    <div class="alert alert-error">
                        <i class="fas fa-ban"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                    
                    <?php if (strpos($error, 'diblokir') !== false && strpos($error, 'Tunggu') === false): ?>
                    <div class="contact-admin">
                        <i class="fas fa-info-circle"></i>
                        <div>
                            <strong>Akun Anda telah diblokir oleh administrator.</strong><br>
                            Silakan hubungi:<br>
                            • Email: <a href="mailto:admin@nexusfigura.com">admin@nexusfigura.com</a><br>
                            • Telepon: <strong>+62 812-3456-7890</strong><br>
                            • WhatsApp: <strong>+62 812-3456-7890</strong>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="countdown-timer">
                        <i class="fas fa-clock"></i>
                        <span>Akun akan terbuka kembali dalam: <span id="countdown"><?php echo $remaining_minutes; ?>:00</span> menit</span>
                    </div>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>


            <form id="loginForm" method="POST" action="">
                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="text" id="identifier" name="identifier" 
                               class="form-input" placeholder=" " 
                               value="<?php echo isset($_POST['identifier']) ? htmlspecialchars($_POST['identifier']) : ''; ?>" 
                               required
                               autocomplete="username"
                               <?php echo (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'disabled' : ''; ?>>
                        <div class="floating-label">Username atau Email</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="password" id="password" name="password" 
                               class="form-input" placeholder=" " 
                               required
                               autocomplete="current-password"
                               <?php echo (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'disabled' : ''; ?>>
                        <div class="floating-label">Password</div>
                        <button type="button" class="password-toggle" id="togglePassword" 
                                <?php echo (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'disabled' : ''; ?>>
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="remember-forgot">
                    <a href="lupapassword.php" class="forgot-password">Lupa password?</a>
                </div>

                <button type="submit" class="btn <?php echo (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'btn-disabled' : ''; ?>" 
                        id="loginBtn" <?php echo (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'disabled' : ''; ?>>
                    <span class="btn-text">
                        <?php 
                        if (!empty($error)) {
                            if (strpos($error, 'diblokir') !== false && strpos($error, 'Tunggu') === false) {
                                echo 'Akun Diblokir';
                            } elseif (strpos($error, 'Tunggu') !== false) {
                                echo 'Tunggu ' . $remaining_minutes . ' Menit';
                            } else {
                                echo 'Login';
                            }
                        } else {
                            echo 'Login';
                        }
                        ?>
                    </span>
                    <div class="loading"></div>
                </button>

                <div class="auth-link">
                    Belum punya akun? <a href="register.php">Daftar sekarang!</a>
                </div>
            </form>
            
            <?php if (isset($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)): ?>
            <div class="auth-link" style="margin-top: 15px;">
                <a href="/NexusFigure/index.php" style="color: #666; font-weight: normal;">
                    <i class="fas fa-arrow-left"></i> Kembali ke Beranda
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Load Font Awesome JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('loginForm');
            const loginBtn = document.getElementById('loginBtn');
            const btnText = loginBtn.querySelector('.btn-text');
            const loading = loginBtn.querySelector('.loading');
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            
            // Cek apakah ada pesan blokir
            const isBlocked = <?php echo (!empty($error) && (strpos($error, 'diblokir') !== false || strpos($error, 'Tunggu') !== false)) ? 'true' : 'false'; ?>;
            
            // Password visibility toggle - PERBAIKAN DI SINI
            if (togglePassword) {
                togglePassword.addEventListener('click', function() {
                    if (this.disabled) return;
                    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                    passwordInput.setAttribute('type', type);
                    
                    // PERBAIKAN: Gunakan innerHTML untuk mengubah ikon
                    if (type === 'password') {
                        this.innerHTML = '<i class="fas fa-eye"></i>';
                    } else {
                        this.innerHTML = '<i class="fas fa-eye-slash"></i>';
                    }
                });
            }
            
            // Countdown timer jika akun diblokir sementara
            const countdownElement = document.getElementById('countdown');
            if (countdownElement) {
                let minutes = <?php echo isset($remaining_minutes) ? $remaining_minutes : 0; ?>;
                let seconds = 0;
                
                // Jika minutes 0, coba ambil dari teks
                if (minutes === 0) {
                    const countdownText = countdownElement.textContent;
                    const match = countdownText.match(/(\d+):(\d+)/);
                    if (match) {
                        minutes = parseInt(match[1]);
                        seconds = parseInt(match[2]);
                    }
                }
                
                function updateCountdown() {
                    if (seconds === 0) {
                        if (minutes === 0) {
                            // Waktu habis, refresh halaman
                            location.reload();
                            return;
                        }
                        minutes--;
                        seconds = 59;
                    } else {
                        seconds--;
                    }
                    
                    const formattedSeconds = seconds < 10 ? '0' + seconds : seconds;
                    countdownElement.textContent = minutes + ':' + formattedSeconds;
                }
                
                // Update setiap detik jika ada waktu countdown
                if (minutes > 0) {
                    setInterval(updateCountdown, 1000);
                }
            }
            
            // Form submission hanya jika tidak diblokir
            if (form && !isBlocked) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    
                    // Validasi rate limiting sederhana
                    const now = Date.now();
                    const lastAttempt = localStorage.getItem('lastLoginAttempt') || 0;
                    const attemptCount = parseInt(localStorage.getItem('loginAttempts') || 0);
                    
                    btnText.style.display = 'none';
                    loading.style.display = 'block';
                    loginBtn.disabled = true;
                    
                    // Validate form
                    const identifier = document.getElementById('identifier').value.trim();
                    const password = document.getElementById('password').value.trim();
                    
                    if (!identifier || !password) {
                        alert('Harap isi semua field!');
                        resetButton();
                        return;
                    }
                    
                    // Catat percobaan login
                    localStorage.setItem('lastLoginAttempt', now);
                    localStorage.setItem('loginAttempts', (attemptCount + 1).toString());
                    
                    // Submit form
                    this.submit();
                });
            }
            
            function resetButton() {
                btnText.style.display = 'block';
                loading.style.display = 'none';
                loginBtn.disabled = false;
            }
            
            // Check for remembered credentials
            if (localStorage.getItem('rememberMe') === 'true' && !isBlocked) {
                const savedEmail = localStorage.getItem('loginEmail');
                if (savedEmail) {
                    document.getElementById('identifier').value = savedEmail;
                    document.getElementById('remember_me').checked = true;
                }
            }
            
            // Save remember me preference
            const rememberMeCheckbox = document.getElementById('remember_me');
            if (rememberMeCheckbox && !isBlocked) {
                rememberMeCheckbox.addEventListener('change', function() {
                    if (this.checked) {
                        const email = document.getElementById('identifier').value;
                        localStorage.setItem('loginEmail', email);
                        localStorage.setItem('rememberMe', 'true');
                    } else {
                        localStorage.removeItem('loginEmail');
                        localStorage.setItem('rememberMe', 'false');
                    }
                });
            }
            
            // Input focus effects
            document.querySelectorAll('.form-input').forEach(input => {
                if (!input.disabled) {
                    input.addEventListener('focus', function() {
                        this.parentElement.style.transform = 'scale(1.02)';
                    });
                    
                    input.addEventListener('blur', function() {
                        this.parentElement.style.transform = 'scale(1)';
                    });
                }
            });
            
            // Jika akun diblokir, tambahkan efek visual
            if (isBlocked) {
                document.querySelectorAll('.form-input').forEach(input => {
                    input.style.background = '#f5f5f5';
                    input.style.borderColor = '#ddd';
                    input.style.cursor = 'not-allowed';
                });
                
                // Ganti teks tombol
                setTimeout(() => {
                    loginBtn.style.background = '#cccccc';
                    loginBtn.style.cursor = 'not-allowed';
                }, 100);
                
                // PERUBAHAN: Pastikan halaman bisa discroll
                document.body.style.overflowY = 'auto';
                document.documentElement.style.overflowY = 'auto';
            }
            
            // Reset percobaan login setelah berhasil login dari session lain
            window.addEventListener('storage', function(e) {
                if (e.key === 'loginSuccess' && e.newValue === 'true') {
                    localStorage.setItem('loginAttempts', '0');
                    localStorage.removeItem('lastLoginAttempt');
                }
            });
            
            // Alert untuk pengguna jika ada banyak percobaan gagal
            const attemptCount = parseInt(localStorage.getItem('loginAttempts') || 0);
            if (attemptCount >= 3 && !isBlocked) {
                const warningText = document.createElement('div');
                
                form.parentNode.insertBefore(warningText, form);
                
                // Auto remove setelah 5 detik
                setTimeout(() => {
                    warningText.style.opacity = '0';
                    warningText.style.transition = 'opacity 0.5s';
                    setTimeout(() => warningText.remove(), 500);
                }, 5000);
            }
            
            // Tambahkan ikon untuk input yang disabled
            if (isBlocked) {
                document.querySelectorAll('.form-input[disabled]').forEach(input => {
                    const wrapper = input.parentElement;
                    const lockIcon = document.createElement('div');
                    lockIcon.style.position = 'absolute';
                    lockIcon.style.right = '20px';
                    lockIcon.style.top = '50%';
                    lockIcon.style.transform = 'translateY(-50%)';
                    lockIcon.style.color = '#999';
                    lockIcon.innerHTML = '<i class="fas fa-lock"></i>';
                    wrapper.appendChild(lockIcon);
                });
            }
            
            // PERUBAHAN: Pastikan halaman selalu bisa discroll di mobile
            function checkScrollability() {
                const card = document.querySelector('.auth-card');
                const cardHeight = card.offsetHeight;
                const windowHeight = window.innerHeight;
                
                if (cardHeight > windowHeight * 0.8) {
                    document.body.style.overflowY = 'auto';
                } else {
                    document.body.style.overflowY = 'auto';
                }
            }
            
            // Check scrollability saat load dan resize
            window.addEventListener('load', checkScrollability);
            window.addEventListener('resize', checkScrollability);
            
            // Panggil sekali saat load
            checkScrollability();
        });
        
        // Signal login success ke tab lain
        function signalLoginSuccess() {
            localStorage.setItem('loginSuccess', 'true');
            setTimeout(() => localStorage.removeItem('loginSuccess'), 1000);
        }
    </script>
</body>
</html>