<?php
session_start();

// Jika sudah login, redirect
if (isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true) {
    header("Location: /NexusFigure/index.php");
    exit;
}

// Import PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../Composer/vendor/autoload.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Email tidak valid!';
        $messageType = 'error';
    } else {
        include '../db.php';
        $conn = get_db_connection();

        // include schema helpers if available
        $inc_helpers = __DIR__ . '/../inc/db_helpers.php';
        if (file_exists($inc_helpers)) { include $inc_helpers; }

        // Determine user id column on `account` table
        $uid_col = 'id_account';
        if (function_exists('find_user_id_column')) {
            $found = find_user_id_column($conn, 'account');
            if ($found) $uid_col = $found;
        }

        // Check if email exists
        $sql = "SELECT " . $conn->real_escape_string($uid_col) . " AS uid, username FROM account WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Generate 6-digit verification code
            $verificationCode = sprintf("%06d", mt_rand(0, 999999));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            
            // Store verification code in database — be schema-aware
            // Detect which user-id column password_reset uses (if any)
            $pr_uid_col = false;
            if (function_exists('find_user_id_column')) {
                $pr_uid_col = find_user_id_column($conn, 'password_reset');
            }

            // Detect code/token column
            $code_candidates = ['verification_code', 'verification', 'code', 'token', 'reset_token'];
            $code_col = null;
            foreach ($code_candidates as $c) {
                if (function_exists('column_exists') && column_exists($conn, 'password_reset', $c)) { $code_col = $c; break; }
            }

            // Detect expires column
            $exp_candidates = ['expires_at', 'expires', 'expiry', 'valid_until', 'valid_until_at'];
            $exp_col = null;
            foreach ($exp_candidates as $c) {
                if (function_exists('column_exists') && column_exists($conn, 'password_reset', $c)) { $exp_col = $c; break; }
            }

            // Detect 'used' column (optional)
            $used_col = null;
            if (function_exists('column_exists') && column_exists($conn, 'password_reset', 'used')) {
                $used_col = 'used';
            }

            // Build INSERT/UPDATE dynamically based on discovered columns
            $insert_cols = [];
            $placeholders = [];
            $types = '';
            $values = [];

            if ($pr_uid_col) {
                $insert_cols[] = $pr_uid_col;
                $placeholders[] = '?';
                $types .= 'i';
                $values[] = $user['uid'];
            }

            // Email column must exist in many schemas; check it
            if (function_exists('column_exists') && column_exists($conn, 'password_reset', 'email')) {
                $insert_cols[] = 'email';
                $placeholders[] = '?';
                $types .= 's';
                $values[] = $email;
            }

            if ($code_col) {
                $insert_cols[] = $code_col;
                $placeholders[] = '?';
                $types .= 's';
                $values[] = $verificationCode;
            }

            if ($exp_col) {
                $insert_cols[] = $exp_col;
                $placeholders[] = '?';
                $types .= 's';
                $values[] = $expiresAt;
            }

            if (count($insert_cols) === 0) {
                // Nothing to insert — skip DB write but continue flow
                $stmt2 = null;
            } else {
                $cols_sql = implode(', ', array_map(function($c){ return $c; }, $insert_cols));
                $vals_sql = implode(', ', $placeholders);

                // Build ON DUPLICATE KEY UPDATE part — update code and expiry if available, else no-op
                $updates = [];
                if ($code_col) $updates[] = "$code_col = ?";
                if ($exp_col) $updates[] = "$exp_col = ?";
                if ($used_col) $updates[] = "$used_col = 0";
                if (count($updates) === 0) {
                    // fallback no-op update
                    $updates[] = "email = email";
                }

                $sql2 = "INSERT INTO password_reset (" . $cols_sql . ") VALUES (" . $vals_sql . ") ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
                $stmt2 = $conn->prepare($sql2);

                // Bind params for VALUES
                $bind_params = [];
                $bind_params[] = & $types;
                // need references
                foreach ($values as $k => $v) { $bind_params[] = & $values[$k]; }

                // For ON DUPLICATE UPDATE, append duplicate params for code/exp if present
                if ($code_col) { $types .= 's'; $dup_code = $verificationCode; $bind_params[] = & $dup_code; }
                if ($exp_col) { $types .= 's'; $dup_exp = $expiresAt; $bind_params[] = & $dup_exp; }

                // Call bind_param with dynamic params
                call_user_func_array([$stmt2, 'bind_param'], $bind_params);
            }
            
            if ($stmt2->execute()) {
                // Send email using PHPMailer
                if (sendVerificationEmailPHPMailer($email, $user['username'], $verificationCode)) {
                    $_SESSION['reset_email'] = $email;
                    header("Location: verify-code.php");
                    exit;
                } else {
                    $message = 'Gagal mengirim email. Silakan coba lagi.';
                    $messageType = 'error';
                }
            }
            $stmt2->close();
        } else {
            // Don't reveal if email exists or not (security)
            $message = 'Jika email terdaftar, kode verifikasi telah dikirim.';
            $messageType = 'success';
        }
        
        $stmt->close();
        $conn->close();
    }
}

function sendVerificationEmailPHPMailer($to, $name, $code) {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ariamusic1891@gmail.com';
        $mail->Password   = 'lxln qtua aazi vdww';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->SMTPDebug  = 0;
        
        // Recipients
        $mail->setFrom('ariamusic1891@gmail.com', 'Nexus Figura Shop');
        $mail->addAddress($to, $name);
        $mail->addReplyTo('ariamusic1891@gmail.com', 'Support Nexus Figura');
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Kode Verifikasi Reset Password - Nexus Figura Shop';
        $mail->CharSet = 'UTF-8';
        
        // Email body
        $mail->Body = getEmailHTMLTemplate($name, $code);
        
        // Plain text version
        $mail->AltBody = "Halo $name,\n\n"
                       . "Kode verifikasi reset password Anda adalah: $code\n\n"
                       . "Kode ini berlaku selama 15 menit.\n\n"
                       . "Jika Anda tidak meminta reset password, abaikan email ini.\n\n"
                       . "Terima kasih,\n"
                       . "Tim Nexus Figura Shop";
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("PHPMailer Error: {$mail->ErrorInfo}");
        error_log("Exception: " . $e->getMessage());
        return false;
    }
}

function getEmailHTMLTemplate($name, $code) {
    return "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <style>
            body { 
                font-family: 'Segoe UI', Arial, sans-serif; 
                line-height: 1.6; 
                color: #333; 
                margin: 0;
                padding: 0;
                background-color: #f4f4f4;
            }
            .email-wrapper {
                max-width: 600px;
                margin: 0 auto;
                background: #ffffff;
            }
            .container { 
                max-width: 600px; 
                margin: 20px auto; 
                background: #f9f9f9; 
                border-radius: 10px;
                overflow: hidden;
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            }
            .header { 
                background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%); 
                color: white; 
                padding: 40px 30px; 
                text-align: center; 
            }
            .header h1 {
                margin: 0;
                font-size: 28px;
                font-weight: 600;
            }
            .content { 
                background: white; 
                padding: 40px 30px; 
            }
            .content p {
                margin: 0 0 15px 0;
                font-size: 16px;
            }
            .code-box { 
                background: #fff3e0;
                border: 2px dashed #ff9800;
                border-radius: 12px;
                padding: 25px;
                margin: 30px 0;
                text-align: center;
            }
            .code { 
                font-size: 36px; 
                font-weight: bold; 
                color: #bb773cff; 
                letter-spacing: 8px;
                display: inline-block;
                padding: 10px 20px;
                background: white;
                border-radius: 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            .expiry {
                margin-top: 15px;
                font-size: 14px;
                color: #f57c00;
                font-weight: 600;
            }
            .divider {
                border: none;
                border-top: 1px solid #e0e0e0;
                margin: 25px 0;
            }
            .security-tips {
                background: #f0f7ff;
                border-left: 4px solid #2196f3;
                padding: 15px 20px;
                border-radius: 4px;
                margin: 20px 0;
            }
            .security-tips h3 {
                margin: 0 0 10px 0;
                color: #1976d2;
                font-size: 16px;
            }
            .security-tips ul {
                margin: 0;
                padding-left: 20px;
            }
            .security-tips li {
                margin: 5px 0;
                font-size: 14px;
                color: #555;
            }
            .footer { 
                background: #f5f5f5;
                text-align: center; 
                padding: 25px 30px; 
                color: #666; 
                font-size: 13px; 
                border-top: 1px solid #e0e0e0;
            }
            .footer a {
                color: #bb773cff;
                text-decoration: none;
            }
            .button {
                display: inline-block;
                padding: 12px 30px;
                background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
                color: white !important;
                text-decoration: none;
                border-radius: 8px;
                font-weight: 600;
                margin: 20px 0;
            }
            @media only screen and (max-width: 600px) {
                .container {
                    margin: 10px;
                    border-radius: 0;
                }
                .content, .header {
                    padding: 20px;
                }
                .code {
                    font-size: 28px;
                    letter-spacing: 5px;
                }
            }
        </style>
    </head>
    <body>
        <div class='email-wrapper'>
            <div class='container'>
                <div class='header'>
                    <h1>🔐 Reset Password</h1>
                    <p style='margin: 10px 0 0 0; opacity: 0.9;'>Nexus Figura Shop</p>
                </div>
                <div class='content'>
                    <p>Halo <strong>$name</strong>,</p>
                    <p>Anda menerima email ini karena ada permintaan untuk mereset password akun Anda di <strong>Nexus Figura Shop</strong>.</p>
                    <p>Gunakan kode verifikasi berikut untuk melanjutkan proses reset password:</p>
                    
                    <div class='code-box'>
                        <div class='code'>$code</div>
                        <div class='expiry'>⏱️ Kode berlaku selama 15 menit</div>
                    </div>
                    
                    <p style='text-align: center;'>
                        <a href='http://localhost/NexusFigure/Account/verify-code.php' class='button'>
                            Verifikasi Sekarang →
                        </a>
                    </p>
                    
                    <hr class='divider'>
                    
                    <div class='security-tips'>
                        <h3>🛡️ Tips Keamanan</h3>
                        <ul>
                            <li>Jangan bagikan kode verifikasi kepada siapapun</li>
                            <li>Nexus Figura Shop tidak akan pernah meminta password via email</li>
                            <li>Gunakan password yang kuat dan unik (minimal 8 karakter)</li>
                            <li>Aktifkan verifikasi 2 faktor untuk keamanan ekstra</li>
                        </ul>
                    </div>
                    
                    <p style='color: #999; font-size: 14px; margin-top: 20px;'>
                        Jika Anda tidak meminta reset password, abaikan email ini atau hubungi 
                        <a href='mailto:support@nexusfigura.com'>support@nexusfigura.com</a> jika Anda khawatir tentang keamanan akun Anda.
                    </p>
                </div>
                <div class='footer'>
                    <p style='margin: 0 0 10px 0;'>&copy; 2025 Nexus Figura Shop. All rights reserved.</p>
                    <p style='margin: 0;'>
                        Email ini dikirim secara otomatis, mohon tidak membalas.<br>
                        <a href='http://localhost/NexusFigure'>Kunjungi Website</a> | 
                        <a href='mailto:support@nexusfigura.com'>Bantuan</a>
                    </p>
                </div>
            </div>
        </div>
    </body>
    </html>
    ";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - Nexus Figura Shop</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f9f5eb 0%, #fff8e1 100%);
            color: #333;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle at 30% 30%, rgba(187, 119, 60, 0.1) 0%, transparent 50%);
            animation: float 20s infinite linear;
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
            margin-bottom: 20px;
        }

        .auth-logo img {
            height: 60px;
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

        .info-box {
            background: rgba(176, 216, 255, 0.1);
            border: 2px solid #90caf9;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 24px;
        }

        .info-box p {
            color: #1565c0;
            font-size: 14px;
            line-height: 1.6;
            margin: 0;
        }

        @media (max-width: 768px) {
            .auth-card {
                padding: 30px 20px;
                margin: 10px;
            }
            
            .auth-header h1 {
                font-size: 28px;
            }
        }

        @media (max-width: 480px) {
            .auth-card {
                padding: 24px 16px;
            }
            
            .form-input {
                padding: 14px 16px;
            }
            
            .btn {
                padding: 16px 20px;
            }
            
            body {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <a href="/NexusFigure/index.php" class="auth-logo">
                    <img src="lupa chibi.jpg" alt="Nexus Figura Shop">
                </a>
                <h1>Lupa Password?</h1>
                <p>Masukkan email Anda untuk reset password</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="info-box">
                <p>
                    📧 Kami akan mengirimkan kode verifikasi 6 digit ke email Anda. 
                    Kode berlaku selama 15 menit.
                </p>
            </div>

            <form method="POST" action="" id="resetForm">
                <div class="form-group">
                    <div class="input-wrapper">
                        <input type="email" name="email" 
                               class="form-input" placeholder=" "
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                               required>
                        <div class="floating-label">✉️ Email Address</div>
                    </div>
                </div>

                <button type="submit" class="btn" id="resetBtn">
                    <span class="btn-text">📨 Kirim Kode Verifikasi</span>
                    <div class="loading"></div>
                </button>

                <div class="auth-link">
                    <a href="login.php">← Kembali ke Login</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('resetForm');
            const resetBtn = document.getElementById('resetBtn');
            const btnText = resetBtn.querySelector('.btn-text');
            const loading = resetBtn.querySelector('.loading');
            
            // Form submission
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const email = form.querySelector('[name="email"]').value.trim();
                
                if (!email) {
                    alert('Harap masukkan email Anda!');
                    return;
                }
                
                // Email validation
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email)) {
                    alert('Harap masukkan email yang valid!');
                    return;
                }
                
                // Show loading
                btnText.style.display = 'none';
                loading.style.display = 'block';
                resetBtn.disabled = true;
                
                // Submit form
                this.submit();
            });
            
            // Input focus effects
            document.querySelectorAll('.form-input').forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            });
        });
    </script>
</body>
</html>