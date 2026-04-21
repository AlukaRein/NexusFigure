<?php
session_start();

if (!isset($_SESSION['reset_code']) || !isset($_SESSION['reset_email'])) {
    header("Location: lupapassword.php");
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = $_POST['password'];
    $confirmPassword = $_POST['confirm_password'];
    
    if (strlen($newPassword) < 8) {
        $message = 'Password minimal 8 karakter!';
        $messageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'Password dan konfirmasi password tidak cocok!';
        $messageType = 'error';
    } else {
        include '../db.php';
        $conn = get_db_connection();

        // include schema helpers if available
        $inc_helpers = __DIR__ . '/../inc/db_helpers.php';
        if (file_exists($inc_helpers)) { include $inc_helpers; }

        $sessionUserId = $_SESSION['reset_user_id'] ?? null;
        $code = $_SESSION['reset_code'];
        $email = $_SESSION['reset_email'];

        // Hash new password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        // Determine account id column name
        $uid_col = 'id_account';
        if (function_exists('find_user_id_column')) {
            $found = find_user_id_column($conn, 'account');
            if ($found) $uid_col = $found;
        }

        // If we have a numeric session user id, use it; otherwise try to find the user by email
        $updateOk = false;
        if ($sessionUserId) {
            $stmt = $conn->prepare("UPDATE account SET password = ? WHERE " . $conn->real_escape_string($uid_col) . " = ?");
            $stmt->bind_param("si", $hashedPassword, $sessionUserId);
            $updateOk = $stmt->execute();
            $stmt->close();
        } else {
            // fallback: try update by email if email column exists
            if (function_exists('column_exists') && column_exists($conn, 'account', 'email')) {
                $stmt = $conn->prepare("UPDATE account SET password = ? WHERE email = ?");
                $stmt->bind_param("ss", $hashedPassword, $email);
                $updateOk = $stmt->execute();
                $stmt->close();
            }
        }

        if ($updateOk) {
            // Mark reset code as used if table supports it
            if (function_exists('column_exists') && column_exists($conn, 'password_reset', 'used')) {
                // detect code column name
                $code_col = 'verification_code';
                $cands = ['verification_code','verification','code','token','reset_token'];
                foreach ($cands as $c) { if (column_exists($conn, 'password_reset', $c)) { $code_col = $c; break; } }

                $stmt2 = $conn->prepare("UPDATE password_reset SET used = 1 WHERE email = ? AND " . $conn->real_escape_string($code_col) . " = ?");
                $stmt2->bind_param("ss", $email, $code);
                $stmt2->execute();
                $stmt2->close();
            }

            // Clear session
            unset($_SESSION['reset_user_id']);
            unset($_SESSION['reset_code']);
            unset($_SESSION['reset_email']);

            // Redirect to success page
            header("Location: reset-success.php");
            exit;
        } else {
            $message = 'Gagal mereset password. Silakan coba lagi.';
            $messageType = 'error';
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
    <title>Reset Password - Nexus Figura Shop</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #a8edea 25%, #fed6e3 50%, #ffffff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 500px;
            width: 100%;
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }

        .header-icon {
            font-size: 60px;
            margin-bottom: 15px;
        }

        .header h1 {
            font-size: 28px;
            margin-bottom: 10px;
        }

        .content {
            padding: 40px 30px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 600;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 2px solid #f44336;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: #3e220f;
            font-weight: 600;
        }

        .password-wrapper {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 15px;
            padding-right: 50px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
        }

        .form-input:focus {
            outline: none;
            border-color: #bb773cff;
            box-shadow: 0 0 0 3px rgba(187, 119, 60, 0.1);
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            font-size: 20px;
            user-select: none;
        }

        .password-requirements {
            background: #f0f7ff;
            border: 2px solid #90caf9;
            border-radius: 10px;
            padding: 15px;
            margin-top: 10px;
            font-size: 14px;
        }

        .password-requirements ul {
            list-style: none;
            padding-left: 0;
        }

        .password-requirements li {
            padding: 5px 0;
            color: #1565c0;
        }

        .password-requirements li::before {
            content: "✓ ";
            font-weight: bold;
        }

        .password-strength {
            margin-top: 10px;
        }

        .strength-bar {
            height: 8px;
            background: #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 5px;
        }

        .strength-fill {
            height: 100%;
            transition: all 0.3s ease;
            border-radius: 4px;
        }

        .strength-text {
            font-size: 13px;
            font-weight: 600;
        }

        .btn {
            width: 100%;
            padding: 18px;
            border: none;
            border-radius: 12px;
            font-size: 18px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(187, 119, 60, 0.4);
        }

        .btn-primary:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-icon">🔑</div>
            <h1>Buat Password Baru</h1>
            <p>Pastikan password yang kuat dan aman</p>
        </div>

        <div class="content">
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="resetForm">
                <div class="form-group">
                    <label class="form-label">Password Baru</label>
                    <div class="password-wrapper">
                        <input type="password" name="password" id="password" 
                               class="form-input" placeholder="Masukkan password baru" 
                               required minlength="8">
                        <span class="toggle-password" onclick="togglePassword('password')">👁️</span>
                    </div>
                    <div class="password-strength" id="strengthMeter" style="display: none;">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <div class="strength-text" id="strengthText"></div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Konfirmasi Password</label>
                    <div class="password-wrapper">
                        <input type="password" name="confirm_password" id="confirmPassword" 
                               class="form-input" placeholder="Masukkan ulang password baru" 
                               required minlength="8">
                        <span class="toggle-password" onclick="togglePassword('confirmPassword')">👁️</span>
                    </div>
                </div>

                <div class="password-requirements">
                    <strong>Persyaratan Password:</strong>
                    <ul>
                        <li>Minimal 8 karakter</li>
                        <li>Gunakan kombinasi huruf dan angka</li>
                        <li>Tambahkan simbol untuk keamanan lebih</li>
                        <li>Hindari informasi pribadi yang mudah ditebak</li>
                    </ul>
                </div>

                <button type="submit" class="btn btn-primary" id="submitBtn">
                    🔒 Reset Password
                </button>
            </form>
        </div>
    </div>

    <script>
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirmPassword');
        const strengthMeter = document.getElementById('strengthMeter');
        const strengthFill = document.getElementById('strengthFill');
        const strengthText = document.getElementById('strengthText');
        const submitBtn = document.getElementById('submitBtn');

        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            if (input.type === 'password') {
                input.type = 'text';
            } else {
                input.type = 'password';
            }
        }

        passwordInput.addEventListener('input', function() {
            const password = this.value;
            
            if (password.length === 0) {
                strengthMeter.style.display = 'none';
                return;
            }

            strengthMeter.style.display = 'block';
            const strength = calculatePasswordStrength(password);
            
            strengthFill.style.width = strength.percentage + '%';
            strengthFill.style.background = strength.color;
            strengthText.textContent = strength.text;
            strengthText.style.color = strength.color;
        });

        confirmPasswordInput.addEventListener('input', function() {
            validatePasswordMatch();
        });

        passwordInput.addEventListener('input', function() {
            validatePasswordMatch();
        });

        function validatePasswordMatch() {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;

            if (confirmPassword.length > 0) {
                if (password !== confirmPassword) {
                    confirmPasswordInput.setCustomValidity('Password tidak cocok');
                    submitBtn.disabled = true;
                } else {
                    confirmPasswordInput.setCustomValidity('');
                    submitBtn.disabled = false;
                }
            }
        }

        function calculatePasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 8) strength += 25;
            if (password.length >= 12) strength += 15;
            if (/[a-z]/.test(password)) strength += 15;
            if (/[A-Z]/.test(password)) strength += 15;
            if (/[0-9]/.test(password)) strength += 15;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 15;

            let result = {
                percentage: strength,
                color: '',
                text: ''
            };

            if (strength < 40) {
                result.color = '#f44336';
                result.text = 'Lemah';
            } else if (strength < 60) {
                result.color = '#ff9800';
                result.text = 'Sedang';
            } else if (strength < 80) {
                result.color = '#2196f3';
                result.text = 'Kuat';
            } else {
                result.color = '#4caf50';
                result.text = 'Sangat Kuat';
            }

            return result;
        }

        // Prevent form submission if passwords don't match
        document.getElementById('resetForm').addEventListener('submit', function(e) {
            if (passwordInput.value !== confirmPasswordInput.value) {
                e.preventDefault();
                alert('Password dan konfirmasi password tidak cocok!');
            }
        });
    </script>
</body>
</html>