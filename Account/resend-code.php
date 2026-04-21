<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['reset_email'])) {
    echo json_encode(['success' => false, 'message' => 'Tidak ada alamat email untuk dikirim.']);
    exit;
}

$email = $_SESSION['reset_email'];

require __DIR__ . '/../Composer/vendor/autoload.php';
include __DIR__ . '/../db.php';
$conn = get_db_connection();

// include schema helpers if available
$inc_helpers = __DIR__ . '/../inc/db_helpers.php';
if (file_exists($inc_helpers)) { include $inc_helpers; }

// Find user in account table (if possible) to get username for personalization
$uid_col = 'id_account';
if (function_exists('find_user_id_column')) {
    $found = find_user_id_column($conn, 'account');
    if ($found) $uid_col = $found;
}

$username = '';
$stmt = $conn->prepare("SELECT username, " . $conn->real_escape_string($uid_col) . " AS uid FROM account WHERE email = ? LIMIT 1");
$stmt->bind_param('s', $email);
$stmt->execute();
$res = $stmt->get_result();
if ($res && $res->num_rows === 1) {
    $u = $res->fetch_assoc();
    $username = $u['username'] ?? '';
}
$stmt->close();

// Generate code and expiry
$verificationCode = sprintf("%06d", mt_rand(0, 999999));
$expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

// Insert or update into password_reset table (schema-aware)
$pr_uid_col = false;
if (function_exists('find_user_id_column')) {
    $pr_uid_col = find_user_id_column($conn, 'password_reset');
}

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

$insert_cols = [];
$placeholders = [];
$types = '';
$values = [];

if ($pr_uid_col && isset($u['uid'])) {
    $insert_cols[] = $pr_uid_col;
    $placeholders[] = '?';
    $types .= 'i';
    $values[] = $u['uid'];
}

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

if (count($insert_cols) > 0) {
    $cols_sql = implode(', ', $insert_cols);
    $vals_sql = implode(', ', $placeholders);

    $updates = [];
    if ($code_col) $updates[] = "$code_col = ?";
    if ($exp_col) $updates[] = "$exp_col = ?";
    if ($used_col) $updates[] = "$used_col = 0";
    if (count($updates) === 0) $updates[] = "email = email";

    $sql = "INSERT INTO password_reset (" . $cols_sql . ") VALUES (" . $vals_sql . ") ON DUPLICATE KEY UPDATE " . implode(', ', $updates);
    $stmt2 = $conn->prepare($sql);

    // bind dynamic params
    $bind_params = [];
    $bind_params[] = & $types;
    foreach ($values as $k => $v) { $bind_params[] = & $values[$k]; }

    if ($code_col) { $types .= 's'; $dup_code = $verificationCode; $bind_params[] = & $dup_code; }
    if ($exp_col) { $types .= 's'; $dup_exp = $expiresAt; $bind_params[] = & $dup_exp; }

    call_user_func_array([$stmt2, 'bind_param'], $bind_params);
    $ok = $stmt2->execute();
    $err = $stmt2->error;
    $stmt2->close();
} else {
    $ok = false;
    $err = 'No writable columns found in password_reset';
}

// Send email using PHPMailer (duplicate of function used elsewhere)
function sendVerificationEmail($to, $name, $code) {
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'ariamusic1891@gmail.com';
        $mail->Password   = 'lxln qtua aazi vdww';
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->SMTPDebug  = 0;

        $mail->setFrom('ariamusic1891@gmail.com', 'Nexus Figura Shop');
        $mail->addAddress($to, $name ?: '');
        $mail->addReplyTo('ariamusic1891@gmail.com', 'Support Nexus Figura');

        $mail->isHTML(true);
        $mail->Subject = 'Kode Verifikasi Reset Password - Nexus Figura Shop';
        $mail->CharSet = 'UTF-8';

        $body = "<p>Halo " . htmlspecialchars($name) . ",</p>";
        $body .= "<p>Kode verifikasi reset password Anda adalah: <strong>$code</strong></p>";
        $body .= "<p>Kode ini berlaku selama 15 menit.</p>";

        $mail->Body = $body;
        $mail->AltBody = "Kode verifikasi: $code";

        $mail->send();
        return [true, ''];
    } catch (Exception $e) {
        return [false, $mail->ErrorInfo ?: $e->getMessage()];
    }
}

if ($ok) {
    list($sent, $sendErr) = sendVerificationEmail($email, $username, $verificationCode);
    if ($sent) {
        echo json_encode(['success' => true, 'message' => 'Kode verifikasi telah dikirim ulang.']);
        exit;
    } else {
        echo json_encode(['success' => false, 'message' => 'Gagal mengirim email: ' . $sendErr]);
        exit;
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan kode: ' . ($err ?? 'unknown')]);
    exit;
}
