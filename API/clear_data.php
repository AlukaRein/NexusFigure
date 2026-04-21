<?php
/**
 * API: Clear User Data
 * Endpoint untuk menghapus data user (search history, cache, atau akun)
 */

session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

$userId = $_SESSION['user_id'];

// Get JSON data
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!isset($data['type'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Missing type parameter'
    ]);
    exit;
}

$type = $data['type'];

// Connect to database
include '../db.php';
$conn = get_db_connection();

if (!$conn) {
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed'
    ]);
    exit;
}

$success = false;
$message = '';

switch ($type) {
    case 'search_history':
        // Delete search history
        $stmt = $conn->prepare("DELETE FROM search_history WHERE id_account = ?");
        $stmt->bind_param("i", $userId);
        $success = $stmt->execute();
        $stmt->close();
        $message = $success ? 'Riwayat pencarian berhasil dihapus' : 'Gagal menghapus riwayat pencarian';
        break;
        
    case 'cache':
        // Clear cache/temporary data
        // This could include clearing temporary cart items, viewed products, etc.
        $stmt = $conn->prepare("DELETE FROM user_cache WHERE id_account = ?");
        $stmt->bind_param("i", $userId);
        $success = $stmt->execute();
        $stmt->close();
        $message = $success ? 'Cache berhasil dibersihkan' : 'Gagal membersihkan cache';
        break;
        
    case 'delete_account':
        // Verify confirmation
        if (!isset($data['confirmation']) || $data['confirmation'] !== 'HAPUS AKUN') {
            echo json_encode([
                'success' => false,
                'message' => 'Konfirmasi tidak valid'
            ]);
            $conn->close();
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Delete user data in order (respecting foreign key constraints)
            
            // 1. Delete from wishlist
            $stmt = $conn->prepare("DELETE FROM wishlist WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 2. Delete from cart
            $stmt = $conn->prepare("DELETE FROM cart WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 3. Delete from orders (update to null or delete depending on your schema)
            $stmt = $conn->prepare("UPDATE orders SET id_account = NULL WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 4. Delete from user_settings
            $stmt = $conn->prepare("DELETE FROM user_settings WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 5. Delete from search_history
            $stmt = $conn->prepare("DELETE FROM search_history WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 6. Delete from user_cache
            $stmt = $conn->prepare("DELETE FROM user_cache WHERE id_account = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // 7. Finally, delete the account
            $stmt = $conn->prepare("DELETE FROM accounts WHERE id = ?");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
            
            // Commit transaction
            $conn->commit();
            
            $success = true;
            $message = 'Akun berhasil dihapus';
            
            // Destroy session
            session_destroy();
            
        } catch (Exception $e) {
            // Rollback on error
            $conn->rollback();
            $success = false;
            $message = 'Gagal menghapus akun: ' . $e->getMessage();
        }
        break;
        
    default:
        $message = 'Invalid type';
        break;
}

$conn->close();

echo json_encode([
    'success' => $success,
    'message' => $message
]);
?>