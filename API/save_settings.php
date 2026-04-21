<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['setting_type']) || !isset($input['value'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid payload']);
    exit;
}

$userId = $_SESSION['user_id'];
$key = trim($input['setting_type']);
$value = $input['value'];

include __DIR__ . '/../db.php';
$conn = get_db_connection();
if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'DB connection failed']);
    exit;
}

// Check existing
$stmt = $conn->prepare("SELECT id_setting FROM user_settings WHERE id_account = ? AND setting_key = ?");
$stmt->bind_param('is', $userId, $key);
$stmt->execute();
$res = $stmt->get_result();

if ($row = $res->fetch_assoc()) {
    // update
    $stmt->close();
    $stmt2 = $conn->prepare("UPDATE user_settings SET setting_value = ? WHERE id_setting = ?");
    $stmt2->bind_param('si', $value, $row['id_setting']);
    $ok = $stmt2->execute();
    $stmt2->close();
    echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Setting updated' : 'Update failed']);
    $conn->close();
    exit;
} else {
    $stmt->close();
    $stmt3 = $conn->prepare("INSERT INTO user_settings (id_account, setting_key, setting_value) VALUES (?, ?, ?)");
    $stmt3->bind_param('iss', $userId, $key, $value);
    $ok = $stmt3->execute();
    $stmt3->close();
    echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Setting saved' : 'Insert failed']);
    $conn->close();
    exit;
}

?>
<?php
session_start();
header('Content-Type: application/json');

// Check login session
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

$userId = $_SESSION['user_id'];

// Get JSON data (and fallback if raw empty)
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!$data) {
    // Fallback ke $_POST (jika dikirim form-urlencoded)
    $data = $_POST;
}

// Debug opsional (sementara aja buat tes)
# file_put_contents('debug_save_settings.txt', print_r($data, true));

$settingType = $data['setting_type'] ?? null;
$value = $data['value'] ?? null;

if (!$settingType || $value === null) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing parameters',
        'debug' => $data // opsional: hapus nanti
    ]);
    exit;
}

$validSettings = [
    'notification_email',
    'notification_promo',
    'notification_order',
    'notification_stock',
    'theme',
    'language'
];

if (!in_array($settingType, $validSettings)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid setting type'
    ]);
    exit;
}

include '../db.php';
$conn = get_db_connection();

if (!$conn) {
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed'
    ]);
    exit;
}

// Check if setting already exists
$stmt = $conn->prepare("SELECT id FROM user_settings WHERE id_account = ? AND setting_type = ?");
$stmt->bind_param("is", $userId, $settingType);
$stmt->execute();
$result = $stmt->get_result();
$exists = $result->fetch_assoc();
$stmt->close();

if ($exists) {
    $stmt = $conn->prepare("UPDATE user_settings SET value = ?, updated_at = NOW() WHERE id_account = ? AND setting_type = ?");
    $stmt->bind_param("sis", $value, $userId, $settingType);
} else {
    $stmt = $conn->prepare("INSERT INTO user_settings (id_account, setting_type, value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())");
    $stmt->bind_param("iss", $userId, $settingType, $value);
}

$success = $stmt->execute();
$stmt->close();
$conn->close();

echo json_encode([
    'success' => $success,
    'message' => $success ? 'Setting saved successfully' : 'Failed to save setting'
]);
