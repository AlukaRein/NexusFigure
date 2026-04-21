<?php
include '../db.php';

// Development-friendly error logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error.log');
error_reporting(E_ALL);

// Server-side registration handler
$server_errors = [];
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $username = trim($_POST['username'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $address = trim($_POST['address'] ?? '');

        // Validasi input
        if (strlen($username) < 3) $server_errors[] = 'Username minimal 3 karakter.';
        if (!preg_match('/^\+?[0-9]{7,15}$/', $phone)) $server_errors[] = 'Nomor HP tidak valid (7-15 digit).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $server_errors[] = 'Email tidak valid.';
        if (strlen($password) < 6) $server_errors[] = 'Password minimal 6 karakter.';
        if ($password !== $confirm) $server_errors[] = 'Password dan konfirmasi tidak cocok.';
        if (strlen($address) < 10) $server_errors[] = 'Alamat minimal 10 karakter.';

        if (empty($server_errors)) {
            $mysqli = get_db_connection();
            if (!$mysqli) {
                $server_errors[] = 'Gagal koneksi database.';
            } else {
                // Cek duplikat
                $checkSql = 'SELECT id_account FROM account WHERE email = ? OR username = ? OR phone = ? LIMIT 1';
                if ($stmt = $mysqli->prepare($checkSql)) {
                    $stmt->bind_param('sss', $email, $username, $phone);
                    $stmt->execute();
                    $stmt->store_result();
                    if ($stmt->num_rows > 0) {
                        $server_errors[] = 'Email / Username / Nomor HP sudah terdaftar.';
                    }
                    $stmt->close();
                }

                if (empty($server_errors)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $insSql = 'INSERT INTO account (username, phone, email, password, address, role, status) VALUES (?, ?, ?, ?, ?, ?, ?)';
                    if ($ins = $mysqli->prepare($insSql)) {
                        $role = 'buyer';
                        $status = 'active';
                        $ins->bind_param('sssssss', $username, $phone, $email, $hash, $address, $role, $status);
                        if ($ins->execute()) {
                            $success_message = 'Registrasi berhasil! Anda akan dialihkan ke halaman login.';
                        } else {
                            $server_errors[] = 'Gagal menyimpan data: ' . $ins->error;
                        }
                        $ins->close();
                    }
                }
                $mysqli->close();
            }
        }

        if ($isAjax) {
            header('Content-Type: application/json');
            if (empty($server_errors) && $success_message) {
                echo json_encode(['success' => true, 'message' => $success_message]);
            } else {
                echo json_encode(['success' => false, 'errors' => $server_errors]);
            }
            exit;
        }
    } catch (Throwable $e) {
        error_log("Register error: " . $e->getMessage());
        if (!headers_sent() && !empty($isAjax)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'errors' => ['Server error: ' . $e->getMessage()]]);
            exit;
        } else {
            $server_errors[] = 'Terjadi kesalahan server.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Nexus Figura Shop</title>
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
            overflow-y: auto;
        }

        body::before {
            content: '';
            position: fixed;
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
            max-width: 500px;
            position: relative;
            z-index: 10;
            margin: 40px auto;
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
            max-height: none;
            overflow: visible;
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
            word-break: break-word;
        }

        .alert-error {
            background: rgba(244, 67, 54, 0.1);
            border: 2px solid #f44336;
            color: #c62828;
        }

        .alert-success {
            background: rgba(76, 175, 80, 0.1);
            border: 2px solid #4caf50;
            color: #2e7d32;
        }

        .form-group {
            margin-bottom: 24px;
            position: relative;
        }

        .input-wrapper {
            position: relative;
        }

        .form-input, textarea {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid rgba(255, 193, 112, 0.3);
            border-radius: 12px;
            font-size: 16px;
            background: rgba(255, 248, 225, 0.6);
            color: #3e220f;
            transition: all 0.3s ease;
            font-family: inherit;
            resize: vertical;
        }

        textarea {
            min-height: 100px;
        }

        .form-input:focus, textarea:focus {
            outline: none;
            border-color: #bb773cff;
            background: white;
            box-shadow: 0 0 0 4px rgba(187, 119, 60, 0.15);
            transform: translateY(-2px);
        }

        .form-input::placeholder, textarea::placeholder {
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
            z-index: 1;
        }

        textarea + .floating-label {
            top: 26px;
            transform: none;
        }

        .form-input:focus + .floating-label,
        .form-input:not(:placeholder-shown) + .floating-label,
        textarea:focus + .floating-label,
        textarea:not(:placeholder-shown) + .floating-label {
            top: 0;
            font-size: 14px;
            color: #bb773cff;
            background: white;
            transform: translateY(-50%);
        }

        textarea:focus + .floating-label,
        textarea:not(:placeholder-shown) + .floating-label {
            transform: translateY(-50%);
            top: 0;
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
            z-index: 2;
        }
        
        .password-toggle:hover {
            color: #bb773cff;
        }

        .password-toggle i {
            font-size: 18px;
            line-height: 1;
        }

        /* Password Requirements - Hidden by default */
        .password-requirements {
            max-height: 0;
            overflow: hidden;
            transition: all 0.3s ease;
            opacity: 0;
            margin-top: 0;
        }

        .password-requirements.show {
            max-height: 200px;
            opacity: 1;
            margin-top: 12px;
        }

        .password-strength {
            height: 4px;
            background: #e0e0e0;
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
            position: relative;
        }
        
        .strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s ease, background 0.3s ease;
        }
        
        .strength-text {
            font-size: 12px;
            margin-top: 4px;
            text-align: right;
            color: #666;
            font-weight: 500;
        }
        
        .requirements {
            font-size: 12px;
            color: #666;
            margin-top: 8px;
            padding-left: 16px;
            background: rgba(255, 248, 225, 0.8);
            border-radius: 8px;
            padding: 12px 12px 12px 28px;
            border: 1px solid rgba(255, 193, 112, 0.3);
        }
        
        .requirement {
            margin-bottom: 6px;
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .requirement::before {
            content: '○';
            position: absolute;
            left: -16px;
            color: #ccc;
            font-size: 14px;
        }
        
        .requirement.met::before {
            content: '✓';
            color: #4caf50;
        }
        
        .phone-hint {
            font-size: 12px;
            color: #666;
            margin-top: 4px;
            font-style: italic;
        }

        /* Example Text inside input */
        .example-text {
            position: absolute;
            right: 50px;
            top: 50%;
            transform: translateY(-50%);
            color: rgba(142, 103, 73, 0.5);
            font-size: 14px;
            pointer-events: none;
            display: none;
        }

        .form-input:focus ~ .example-text {
            display: block;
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

        @media (max-width: 768px) {
            .auth-card {
                padding: 30px 20px;
                margin: 10px 0;
            }
            
            .auth-header h1 {
                font-size: 28px;
            }
            
            .auth-logo img {
                height: 120px;
            }
        }

        @media (max-width: 480px) {
            .auth-card {
                padding: 24px 16px;
            }
            
            .auth-logo img {
                height: 100px;
            }
            
            .form-input, textarea {
                padding: 14px 16px;
            }
            
            .btn {
                padding: 16px 20px;
            }
            
            body {
                padding: 10px;
            }
            
            .requirements {
                padding: 10px 10px 10px 24px;
                font-size: 11px;
            }
        }

        /* Custom scrollbar */
        body::-webkit-scrollbar {
            width: 8px;
        }

        body::-webkit-scrollbar-track {
            background: rgba(255, 248, 225, 0.3);
            border-radius: 4px;
        }

        body::-webkit-scrollbar-thumb {
            background: rgba(187, 119, 60, 0.5);
            border-radius: 4px;
        }

        body::-webkit-scrollbar-thumb:hover {
            background: rgba(187, 119, 60, 0.7);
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
                <h1>Register</h1>
                <p>Buat akun baru untuk mulai berbelanja</p>
            </div>

            <?php if (!empty($server_errors) && !isset($_SERVER['HTTP_X_REQUESTED_WITH'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo implode('<br>', array_map('htmlspecialchars', $server_errors)); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message && !isset($_SERVER['HTTP_X_REQUESTED_WITH'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <form id="registerForm" method="POST" action="">
                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="text" id="username" name="username" 
                               class="form-input" placeholder=" " 
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" required>
                        <div class="floating-label"><i class="fa-solid fa-user"></i> Username</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="tel" id="phone" name="phone" 
                               class="form-input" placeholder=" " 
                               value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" 
                               pattern="\+?[0-9]{7,15}" required>
                        <div class="floating-label"><i class="fas fa-phone"></i> Nomor HP</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="email" id="email" name="email" 
                               class="form-input" placeholder=" " 
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
                        <div class="floating-label"><i class="fas fa-envelope"></i> Email</div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="password" id="password" name="password" 
                               class="form-input" placeholder=" " 
                               required>
                        <div class="floating-label"><i class="fas fa-lock"></i> Password</div>
                        <button type="button" class="password-toggle" id="togglePassword">
                            <i class="fas fa-eye"></i>
                        </button>
                        <div class="example-text">Minimal 6 karakter</div>
                    </div>
                    
                    <div class="password-requirements" id="passwordRequirements">
                        <div class="password-strength">
                            <div class="strength-bar" id="strengthBar"></div>
                        </div>
                        <div class="strength-text" id="strengthText">Kekuatan password</div>
                        <div class="requirements">
                            <div class="requirement" id="reqLength">Minimal 6 karakter</div>
                            <div class="requirement" id="reqUppercase">Minimal 1 huruf besar</div>
                            <div class="requirement" id="reqLowercase">Minimal 1 huruf kecil</div>
                            <div class="requirement" id="reqNumber">Minimal 1 angka</div>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="password" id="confirm_password" name="confirm_password" 
                               class="form-input" placeholder=" " required>
                        <div class="floating-label"><i class="fas fa-lock"></i> Konfirmasi Password</div>
                        <button type="button" class="password-toggle" id="toggleConfirmPassword">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <div class="input-wrapper">
                        <textarea id="address" name="address" 
                                  class="form-input" placeholder=" " 
                                  rows="3" required><?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?></textarea>
                        <div class="floating-label"><i class="fa-solid fa-house"></i> Alamat Lengkap</div>
                    </div>
                </div>

                <button type="submit" class="btn" id="registerBtn">
                    <span class="btn-text">Daftar Sekarang</span>
                    <div class="loading"></div>
                </button>

                <div class="auth-link">
                    Sudah punya akun? <a href="login.php">Login di sini</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Load Font Awesome JS -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('registerForm');
            const registerBtn = document.getElementById('registerBtn');
            const btnText = registerBtn.querySelector('.btn-text');
            const loading = registerBtn.querySelector('.loading');
            const passwordInput = document.getElementById('password');
            const confirmPasswordInput = document.getElementById('confirm_password');
            const togglePassword = document.getElementById('togglePassword');
            const toggleConfirmPassword = document.getElementById('toggleConfirmPassword');
            const passwordRequirements = document.getElementById('passwordRequirements');
            
            // Password strength checker
            function checkPasswordStrength(password) {
                let strength = 0;
                const requirements = {
                    length: false,
                    uppercase: false,
                    lowercase: false,
                    number: false
                };
                
                // Check length
                if (password.length >= 6) {
                    strength += 25;
                    requirements.length = true;
                }
                
                // Check uppercase
                if (/[A-Z]/.test(password)) {
                    strength += 25;
                    requirements.uppercase = true;
                }
                
                // Check lowercase
                if (/[a-z]/.test(password)) {
                    strength += 25;
                    requirements.lowercase = true;
                }
                
                // Check number
                if (/[0-9]/.test(password)) {
                    strength += 25;
                    requirements.number = true;
                }
                
                return { strength, requirements };
            }
            
            function updatePasswordStrength() {
                const password = passwordInput.value;
                const { strength, requirements } = checkPasswordStrength(password);
                const strengthBar = document.getElementById('strengthBar');
                const strengthText = document.getElementById('strengthText');
                
                // Update strength bar
                strengthBar.style.width = `${strength}%`;
                
                // Update bar color
                if (strength === 0) {
                    strengthBar.style.background = 'transparent';
                    strengthText.textContent = 'Masukkan password';
                    strengthText.style.color = '#666';
                } else if (strength < 50) {
                    strengthBar.style.background = '#f44336';
                    strengthText.textContent = 'Lemah';
                    strengthText.style.color = '#f44336';
                } else if (strength < 75) {
                    strengthBar.style.background = '#ff9800';
                    strengthText.textContent = 'Cukup';
                    strengthText.style.color = '#ff9800';
                } else if (strength < 100) {
                    strengthBar.style.background = '#4caf50';
                    strengthText.textContent = 'Kuat';
                    strengthText.style.color = '#4caf50';
                } else {
                    strengthBar.style.background = '#2e7d32';
                    strengthText.textContent = 'Sangat Kuat';
                    strengthText.style.color = '#2e7d32';
                }
                
                // Update requirements
                document.getElementById('reqLength').classList.toggle('met', requirements.length);
                document.getElementById('reqUppercase').classList.toggle('met', requirements.uppercase);
                document.getElementById('reqLowercase').classList.toggle('met', requirements.lowercase);
                document.getElementById('reqNumber').classList.toggle('met', requirements.number);
            }
            
            // Show/hide password requirements
            passwordInput.addEventListener('focus', function() {
                passwordRequirements.classList.add('show');
            });
            
            passwordInput.addEventListener('blur', function() {
                if (!this.value) {
                    passwordRequirements.classList.remove('show');
                }
            });
            
            // Password visibility toggles - PERBAIKAN DI SINI
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // PERBAIKAN: Gunakan innerHTML untuk mengubah ikon
                if (type === 'password') {
                    this.innerHTML = '<i class="fas fa-eye"></i>';
                } else {
                    this.innerHTML = '<i class="fas fa-eye-slash"></i>';
                }
            });
            
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPasswordInput.setAttribute('type', type);
                
                // PERBAIKAN: Gunakan innerHTML untuk mengubah ikon
                if (type === 'password') {
                    this.innerHTML = '<i class="fas fa-eye"></i>';
                } else {
                    this.innerHTML = '<i class="fas fa-eye-slash"></i>';
                }
            });
            
            // Real-time password strength check
            passwordInput.addEventListener('input', updatePasswordStrength);
            
            // Form validation and submission
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                
                // Basic validation
                const username = document.getElementById('username').value.trim();
                const phone = document.getElementById('phone').value.trim();
                const email = document.getElementById('email').value.trim();
                const password = passwordInput.value.trim();
                const confirmPassword = confirmPasswordInput.value.trim();
                const address = document.getElementById('address').value.trim();
                
                const errors = [];
                
                if (username.length < 3) errors.push('Username minimal 3 karakter');
                if (!/^\+?[0-9]{7,15}$/.test(phone)) errors.push('Nomor HP tidak valid');
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push('Email tidak valid');
                if (password.length < 6) errors.push('Password minimal 6 karakter');
                if (password !== confirmPassword) errors.push('Password tidak cocok');
                if (address.length < 10) errors.push('Alamat minimal 10 karakter');
                
                if (errors.length > 0) {
                    alert(errors.join('\n'));
                    return;
                }
                
                // Show loading
                btnText.style.display = 'none';
                loading.style.display = 'block';
                registerBtn.disabled = true;
                
                // Submit via AJAX
                const formData = new FormData(form);
                
                fetch('', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Show success message
                        const successDiv = document.createElement('div');
                        successDiv.className = 'alert alert-success';
                        successDiv.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
                        form.parentNode.insertBefore(successDiv, form);
                        
                        // Clear form
                        form.reset();
                        updatePasswordStrength();
                        passwordRequirements.classList.remove('show');
                        
                        // Reset password toggle icons
                        togglePassword.innerHTML = '<i class="fas fa-eye"></i>';
                        toggleConfirmPassword.innerHTML = '<i class="fas fa-eye"></i>';
                        
                        // Redirect to login after 2 seconds
                        setTimeout(() => {
                            window.location.href = 'login.php';
                        }, 2000);
                    } else {
                        // Show errors
                        alert(data.errors.join('\n'));
                    }
                })
                .catch(error => {
                    alert('Terjadi kesalahan: ' + error.message);
                })
                .finally(() => {
                    // Reset button
                    btnText.style.display = 'block';
                    loading.style.display = 'none';
                    registerBtn.disabled = false;
                });
            });
            
            // Initialize password strength
            updatePasswordStrength();
            
            // Input focus effects
            document.querySelectorAll('.form-input, textarea').forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            });
            
            // Auto format phone number
            const phoneInput = document.getElementById('phone');
            phoneInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                
                // If starts with 0, keep as is
                // If starts with 8 (Indonesia), add +62
                if (value.startsWith('8') && !value.startsWith('+')) {
                    value = '+62' + value.substring(1);
                } else if (value.startsWith('0')) {
                    value = '+62' + value.substring(1);
                }
                
                e.target.value = value;
            });
            
            // Pastikan halaman bisa scroll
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
    </script>
</body>
</html>