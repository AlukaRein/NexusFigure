<?php
// File: /NexusFigure/api/check_payment.php

session_start();
require_once '../db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$orderId = $_GET['order_id'] ?? 0;
$userId = $_SESSION['user_id'];

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

$conn = get_db_connection();

// Ambil status pembayaran dan juga cek apakah stok sudah dikurangi
$stmt = $conn->prepare("
    SELECT 
        payment_status, 
        order_status,
        (SELECT COUNT(*) FROM order_items WHERE order_id = o.id_order) as item_count
    FROM orders o 
    WHERE id_order = ? AND id_account = ?
");
$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();

$stmt->close();
// Include Midtrans config for fallback status check
require_once 'midtrans_config.php';

// If order found, attempt Midtrans status check when DB shows pending
if ($order) {
    $wasPending = in_array(strtolower($order['payment_status']), ['pending','waiting_payment','']);
    // If pending-like and order_number exists, try to query Midtrans and update DB
    if ($wasPending) {
        // retrieve order_number from DB to call Midtrans (we need a fresh query)
        $stmt2 = $conn->prepare("SELECT order_number FROM orders WHERE id_order = ? AND id_account = ?");
        $stmt2->bind_param("ii", $orderId, $userId);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        $row2 = $res2->fetch_assoc();
        $stmt2->close();

        if (!empty($row2['order_number'])) {
            $orderNumber = $row2['order_number'];
            $statusUrl = MIDTRANS_STATUS_URL . '/' . urlencode($orderNumber) . '/status';

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $statusUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERPWD, MIDTRANS_SERVER_KEY . ':');
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: application/json',
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

            $midResp = curl_exec($ch);
            $midErr = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (!$midErr && $httpCode >= 200 && $midResp) {
                $midData = json_decode($midResp, true);
                $transactionStatus = $midData['transaction_status'] ?? null;
                $fraudStatus = $midData['fraud_status'] ?? null;

                if ($transactionStatus) {
                    $newPaymentStatus = null;
                    $newOrderStatus = null;
                    if ($transactionStatus === 'capture') {
                        if ($fraudStatus === 'accept') {
                            $newPaymentStatus = 'paid';
                            $newOrderStatus = 'pending'; // ✅ FIXED: Tetap pending, menunggu admin proses
                        } elseif ($fraudStatus === 'challenge') {
                            $newPaymentStatus = 'challenge';
                            $newOrderStatus = 'pending';
                        } else {
                            $newPaymentStatus = 'fraud';
                            $newOrderStatus = 'cancelled';
                        }
                    } elseif ($transactionStatus === 'settlement') {
                        $newPaymentStatus = 'paid';
                        $newOrderStatus = 'pending'; // ✅ FIXED: Tetap pending, menunggu admin proses
                    } elseif ($transactionStatus === 'pending') {
                        $newPaymentStatus = 'waiting_payment';
                        $newOrderStatus = 'pending';
                    } elseif ($transactionStatus === 'deny') {
                        $newPaymentStatus = 'failed';
                        $newOrderStatus = 'cancelled';
                    } elseif ($transactionStatus === 'expire') {
                        $newPaymentStatus = 'expired';
                        $newOrderStatus = 'cancelled';
                    } elseif ($transactionStatus === 'cancel') {
                        $newPaymentStatus = 'cancelled';
                        $newOrderStatus = 'cancelled';
                    }

                    if ($newPaymentStatus && $newOrderStatus) {
                        $upd = $conn->prepare("UPDATE orders SET payment_status = ?, order_status = ?, updated_at = NOW() WHERE id_order = ? AND id_account = ?");
                        $upd->bind_param("ssii", $newPaymentStatus, $newOrderStatus, $orderId, $userId);
                        $upd->execute();
                        $upd->close();

                        // reflect changes for response
                        $order['payment_status'] = $newPaymentStatus;
                        $order['order_status'] = $newOrderStatus;
                    }
                }
            } else {
                error_log("Midtrans status check failed for order {$orderNumber}: HTTP {$httpCode} - {$midErr}");
            }
        }
    }

    $conn->close();

    echo json_encode([
        'success' => true,
        'payment_status' => $order['payment_status'],
        'order_status' => $order['order_status'],
        'has_items' => ($order['item_count'] > 0)
    ]);
    exit;
} else {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit;
}
?>