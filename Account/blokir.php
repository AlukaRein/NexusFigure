<?php
// blokir.php - untuk handle action block/unblock via AJAX
session_start();
include '../db.php';

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['success' => false, 'message' => 'Admin only']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'])) {
    $customer_id = intval($_POST['customer_id']);
    $action = isset($_POST['action']) ? $_POST['action'] : 'toggle';
    
    $conn = get_db_connection();
    if ($conn) {
        if ($action === 'toggle') {
            // Get current status
            $stmt = $conn->prepare("SELECT is_blocked FROM account WHERE id_account = ? AND role = 'buyer'");
            $stmt->bind_param("i", $customer_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $customer = $result->fetch_assoc();
                $new_status = $customer['is_blocked'] ? 0 : 1;
                
                // Update status
                $update_stmt = $conn->prepare("UPDATE account SET is_blocked = ?, updated_at = NOW() WHERE id_account = ?");
                $update_stmt->bind_param("ii", $new_status, $customer_id);
                
                if ($update_stmt->execute()) {
                    echo json_encode([
                        'success' => true,
                        'message' => $new_status ? 'Pelanggan berhasil diblokir' : 'Pelanggan berhasil dibuka blokir',
                        'is_blocked' => $new_status
                    ]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Gagal mengupdate status']);
                }
                $update_stmt->close();
            } else {
                echo json_encode(['success' => false, 'message' => 'Pelanggan tidak ditemukan']);
            }
            $stmt->close();
        }
        $conn->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>