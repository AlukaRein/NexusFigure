<?php
// File: /NexusFigure/pages/notifications.php
session_start();

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

include '../db.php';
$conn = get_db_connection();
$userId = $_SESSION['user_id'];

// Ambil notifikasi dari database
$notifications = $conn->query("
    SELECT * FROM notifications 
    WHERE user_id = $userId 
    ORDER BY created_at DESC 
    LIMIT 50
");

// Tandai sebagai dibaca
if (isset($_GET['mark_as_read'])) {
    $notifId = intval($_GET['mark_as_read']);
    $conn->query("UPDATE notifications SET is_read = 1 WHERE id = $notifId AND user_id = $userId");
    
    // Hapus dari session juga jika ada
    if (isset($_SESSION['customer_notifications'][$userId])) {
        foreach ($_SESSION['customer_notifications'][$userId] as $key => $notif) {
            if ($notif['id_order'] == $_GET['id_order']) {
                unset($_SESSION['customer_notifications'][$userId][$key]);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Notifikasi - Nexus Figura Shop</title>
    <style>
        .notification-item {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            background: white;
            transition: all 0.3s ease;
        }
        
        .notification-item.unread {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
        }
        
        .notification-item.cancelled {
            background: #ffebee;
            border-left: 4px solid #f44336;
        }
        
        .notification-item .time {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        
        .notification-item .message {
            font-size: 14px;
            line-height: 1.5;
        }
        
        .notification-item .admin-note {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
            font-style: italic;
            border-left: 3px solid #8b6f47;
        }
    </style>
</head>
<body>
    <h1><i class="fas fa-bell"></i> Notifikasi</h1>
    
    <?php if ($notifications && $notifications->num_rows > 0): ?>
        <?php while ($notif = $notifications->fetch_assoc()): ?>
            <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?> <?php echo $notif['type'] == 'order_cancelled' ? 'cancelled' : ''; ?>">
                <div class="message">
                    <?php if ($notif['type'] == 'order_cancelled'): ?>
                        <i class="fas fa-ban" style="color: #f44336;"></i>
                    <?php else: ?>
                        <i class="fas fa-info-circle"></i>
                    <?php endif; ?>
                    
                    <?php echo htmlspecialchars($notif['message']); ?>
                    
                    <?php if ($notif['type'] == 'order_cancelled'): ?>
                        <br>
                        <div class="admin-note">
                            <strong><i class="fas fa-user-shield"></i> Catatan Admin:</strong> 
                            <?php 
                            // Ambil catatan admin dari orders table jika ada
                            $orderQuery = $conn->query("SELECT cancel_admin_note FROM orders WHERE id_order = {$notif['related_id']}");
                            if ($orderQuery && $row = $orderQuery->fetch_assoc()) {
                                echo htmlspecialchars($row['cancel_admin_note'] ?: 'Tidak ada catatan tambahan');
                            }
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="time">
                    <i class="far fa-clock"></i> 
                    <?php echo date('d F Y H:i', strtotime($notif['created_at'])); ?>
                    
                    <?php if (!$notif['is_read']): ?>
                        <a href="?mark_as_read=<?php echo $notif['id']; ?>&id_order=<?php echo $notif['related_id']; ?>" 
                           style="float: right; color: #8b6f47; text-decoration: none;">
                            <i class="fas fa-check"></i> Tandai dibaca
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <p>Tidak ada notifikasi.</p>
    <?php endif; ?>
    
    <!-- Tambahkan juga badge notifikasi di header/layout customer -->
</body>
</html>