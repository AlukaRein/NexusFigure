<?php
session_start();

if (!isset($_SESSION['reset_email'])) {
    header("Location: lupapassword.php");
    exit;
}

$message = '';
$messageType = '';
$email = $_SESSION['reset_email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['code'])) {
    $code = trim($_POST['code']);
    
    include '../db.php';
    $conn = get_db_connection();

    // include schema helpers if available
    $inc_helpers = __DIR__ . '/../inc/db_helpers.php';
    if (file_exists($inc_helpers)) { include $inc_helpers; }

    // detect columns in password_reset
    $code_candidates = ['verification_code','verification','code','token','reset_token'];
    $code_col = null;
    foreach ($code_candidates as $c) {
        if (function_exists('column_exists') && column_exists($conn, 'password_reset', $c)) { $code_col = $c; break; }
    }

    $exp_candidates = ['expires_at','expires','expiry','valid_until','valid_until_at'];
    $exp_col = null;
    foreach ($exp_candidates as $c) {
        if (function_exists('column_exists') && column_exists($conn, 'password_reset', $c)) { $exp_col = $c; break; }
    }

    $used_col = null;
    if (function_exists('column_exists') && column_exists($conn, 'password_reset', 'used')) { $used_col = 'used'; }

    $uid_col = null;
    if (function_exists('find_user_id_column')) {
        $uid_col = find_user_id_column($conn, 'password_reset');
    }

    // Build select list
    $select_parts = [];
    if ($uid_col) { $select_parts[] = $uid_col . ' AS uid'; }
    if ($exp_col) { $select_parts[] = $exp_col; }
    if ($used_col) { $select_parts[] = $used_col; }
    // Always need something to select
    if (count($select_parts) === 0) { $select_parts[] = 'email'; }

    // Fallback code column
    if (!$code_col) {
        // try to guess a code-like column by scanning all common names
        $code_col = 'verification_code';
    }

    $sql = "SELECT " . implode(', ', $select_parts) . " FROM password_reset WHERE email = ? AND " . $conn->real_escape_string($code_col) . " = ?";
    if ($used_col) { $sql .= " AND " . $conn->real_escape_string($used_col) . " = 0"; }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $email, $code);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $reset = $result->fetch_assoc();
        
        // Check if code expired
        if (strtotime($reset['expires_at']) < time()) {
            $message = 'Kode verifikasi sudah kadaluarsa. Silakan minta kode baru.';
            $messageType = 'error';
        } else {
            // Code is valid, redirect to reset password
            $_SESSION['reset_user_id'] = $reset['id_account'];
            $_SESSION['reset_code'] = $code;
            header("Location: reset-password.php");
            exit;
        }
    } else {
        $message = 'Kode verifikasi salah!';
        $messageType = 'error';
    }
    
    $stmt->close();
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Kode - Nexus Figura Shop</title>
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

        .email-display {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
        }

        .email-display strong {
            color: #bb773cff;
        }

        .code-inputs {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-bottom: 25px;
        }

        .code-input {
            width: 60px;
            height: 70px;
            text-align: center;
            font-size: 32px;
            font-weight: bold;
            border: 3px solid #e0e0e0;
            border-radius: 12px;
            transition: all 0.3s ease;
        }

        .code-input:focus {
            outline: none;
            border-color: #bb773cff;
            box-shadow: 0 0 0 3px rgba(187, 119, 60, 0.1);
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
            margin-bottom: 15px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #bb773cff 0%, #8d6749ff 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(187, 119, 60, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #bb773cff;
            border: 2px solid #bb773cff;
        }

        .btn-secondary:hover {
            background: #bb773cff;
            color: white;
        }

        .timer {
            text-align: center;
            color: #666;
            font-size: 14px;
            margin-top: 15px;
        }

        .timer.warning {
            color: #f57c00;
            font-weight: 600;
        }

        .timer.expired {
            color: #c62828;
            font-weight: 700;
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
        }

        .back-link a {
            color: #bb773cff;
            text-decoration: none;
            font-weight: 600;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        .info-box {
            background: #f0f7ff;
            border: 2px solid #90caf9;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .info-box p {
            color: #1565c0;
            font-size: 14px;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-icon">📬</div>
            <h1>Masukkan Kode Verifikasi</h1>
            <p>Kode telah dikirim ke email Anda</p>
        </div>

        <div class="content">
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="email-display">
                <p>Kode dikirim ke: <strong><?php echo htmlspecialchars($email); ?></strong></p>
            </div>

            <div class="info-box">
                <p>🔐 Masukkan kode 6 digit yang telah dikirim ke email Anda</p>
            </div>

            <form method="POST" action="" id="verifyForm">
                <div class="code-inputs">
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                    <input type="text" class="code-input" maxlength="1" pattern="[0-9]" required>
                </div>
                <input type="hidden" name="code" id="fullCode">

                <button type="submit" class="btn btn-primary">
                    ✓ Verifikasi Kode
                </button>
            </form>

            <button class="btn btn-secondary" onclick="resendCode()">
                📨 Kirim Ulang Kode
            </button>

            <div class="timer" id="timer">
                ⏱️ Kode berlaku: <span id="timeLeft">15:00</span>
            </div>

            <div class="back-link">
                <a href="lupapassword.php">← Ganti Email</a>
            </div>
        </div>
    </div>

    <script>
        // Auto-focus and auto-advance for code inputs
        const inputs = document.querySelectorAll('.code-input');
        const form = document.getElementById('verifyForm');
        const fullCodeInput = document.getElementById('fullCode');

        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                if (e.target.value.length === 1) {
                    if (index < inputs.length - 1) {
                        inputs[index + 1].focus();
                    }
                }
                updateFullCode();
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && e.target.value === '') {
                    if (index > 0) {
                        inputs[index - 1].focus();
                    }
                }
            });

            input.addEventListener('paste', (e) => {
                e.preventDefault();
                const pasteData = e.clipboardData.getData('text');
                const digits = pasteData.replace(/\D/g, '').split('');
                
                digits.forEach((digit, i) => {
                    if (i < inputs.length) {
                        inputs[i].value = digit;
                    }
                });
                
                if (digits.length > 0) {
                    const lastIndex = Math.min(digits.length, inputs.length) - 1;
                    inputs[lastIndex].focus();
                }
                updateFullCode();
            });
        });

        function updateFullCode() {
            const code = Array.from(inputs).map(input => input.value).join('');
            fullCodeInput.value = code;
        }

        // Auto-focus first input
        inputs[0].focus();

        // Timer countdown
        let timeLeft = 15 * 60; // 15 minutes in seconds
        const timerElement = document.getElementById('timer');
        const timeLeftSpan = document.getElementById('timeLeft');

        function updateTimer() {
            const minutes = Math.floor(timeLeft / 60);
            const seconds = timeLeft % 60;
            timeLeftSpan.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;

            if (timeLeft <= 180) { // 3 minutes
                timerElement.classList.add('warning');
            }

            if (timeLeft <= 0) {
                timerElement.classList.remove('warning');
                timerElement.classList.add('expired');
                timeLeftSpan.textContent = 'KADALUARSA';
                alert('Kode verifikasi sudah kadaluarsa. Silakan minta kode baru.');
            } else {
                timeLeft--;
                setTimeout(updateTimer, 1000);
            }
        }

        updateTimer();

        async function resendCode() {
            if (!confirm('Kirim ulang kode verifikasi ke email Anda?')) return;
            try {
                const res = await fetch('resend-code.php', { method: 'POST', headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                alert(data.message || (data.success ? 'Kode dikirim.' : 'Gagal mengirim kode'));
                if (data.success) {
                    // reset timer to 15:00
                    timeLeft = 15 * 60;
                }
            } catch (e) {
                alert('Terjadi kesalahan saat mengirim ulang kode.');
            }
        }
    </script>
</body>
</html>