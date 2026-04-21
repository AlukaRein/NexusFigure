<?php
/**
 * Test Script untuk Verifikasi Perbaikan Status Pesanan
 * File: test_status_fix.php
 */

echo "<h1>🧪 Test Perbaikan Status Pesanan</h1>";
echo "<hr>";

// Simulasi data transaksi dari database
$testCases = [
    [
        'name' => 'Order Baru (Belum Bayar)',
        'status_pembayaran' => 'waiting_payment',
        'order_status' => 'pending',
        'expected' => 'Tombol Lacak TIDAK muncul'
    ],
    [
        'name' => 'Sudah Bayar, Belum Diproses',
        'status_pembayaran' => 'paid',
        'order_status' => 'pending',
        'expected' => 'Tombol Lacak TIDAK muncul'
    ],
    [
        'name' => 'Sudah Bayar, Sedang Diproses',
        'status_pembayaran' => 'paid',
        'order_status' => 'processing',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Sudah Bayar, Sedang Dikirim',
        'status_pembayaran' => 'paid',
        'order_status' => 'shipped',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Sudah Bayar, Sudah Sampai',
        'status_pembayaran' => 'paid',
        'order_status' => 'delivered',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Sudah Selesai',
        'status_pembayaran' => 'paid',
        'order_status' => 'completed',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Settlement (Midtrans), Diproses',
        'status_pembayaran' => 'settlement',
        'order_status' => 'diproses',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Capture (Midtrans), Dikirim',
        'status_pembayaran' => 'capture',
        'order_status' => 'dikirim',
        'expected' => 'Tombol Lacak MUNCUL ✅'
    ],
    [
        'name' => 'Expired',
        'status_pembayaran' => 'expired',
        'order_status' => 'expired',
        'expected' => 'Tombol Lacak TIDAK muncul'
    ],
    [
        'name' => 'Cancelled',
        'status_pembayaran' => 'cancelled',
        'order_status' => 'cancelled',
        'expected' => 'Tombol Lacak TIDAK muncul'
    ]
];

echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
echo "<tr style='background: #8b6f47; color: white;'>";
echo "<th>Test Case</th>";
echo "<th>payment_status</th>";
echo "<th>order_status</th>";
echo "<th>Hasil</th>";
echo "<th>Expected</th>";
echo "<th>Status</th>";
echo "</tr>";

$passCount = 0;
$failCount = 0;

foreach ($testCases as $test) {
    // Simulasi logika yang diperbaiki
    $transaction = [
        'status_pembayaran' => $test['status_pembayaran'],
        'order_status' => $test['order_status']
    ];
    
    $paymentStatus = strtolower($transaction['status_pembayaran'] ?? '');
    $orderStatus = strtolower($transaction['order_status'] ?? '');
    
    $isPaidForTracking = in_array($paymentStatus, ['paid', 'settlement', 'capture', 'completed']);
    $isTrackableStatus = in_array($orderStatus, ['processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai']);
    
    $showTrackButton = $isPaidForTracking && $isTrackableStatus;
    
    $result = $showTrackButton ? 'Tombol Lacak MUNCUL ✅' : 'Tombol Lacak TIDAK muncul';
    $isPass = ($result === $test['expected']);
    
    if ($isPass) {
        $passCount++;
        $statusColor = '#d4edda';
        $statusText = '✅ PASS';
    } else {
        $failCount++;
        $statusColor = '#f8d7da';
        $statusText = '❌ FAIL';
    }
    
    echo "<tr>";
    echo "<td><strong>{$test['name']}</strong></td>";
    echo "<td><code>{$test['status_pembayaran']}</code></td>";
    echo "<td><code>{$test['order_status']}</code></td>";
    echo "<td>{$result}</td>";
    echo "<td>{$test['expected']}</td>";
    echo "<td style='background: {$statusColor}; font-weight: bold;'>{$statusText}</td>";
    echo "</tr>";
}

echo "</table>";

echo "<hr>";
echo "<h2>📊 Hasil Test</h2>";
echo "<div style='padding: 20px; background: #f8f9fa; border-radius: 10px;'>";
echo "<p style='font-size: 18px;'><strong>Total Test:</strong> " . count($testCases) . "</p>";
echo "<p style='font-size: 18px; color: green;'><strong>✅ Pass:</strong> {$passCount}</p>";
echo "<p style='font-size: 18px; color: red;'><strong>❌ Fail:</strong> {$failCount}</p>";

if ($failCount === 0) {
    echo "<h3 style='color: green;'>🎉 SEMUA TEST BERHASIL!</h3>";
    echo "<p>Logika status pesanan sudah benar dan tidak ada error.</p>";
} else {
    echo "<h3 style='color: red;'>⚠️ ADA TEST YANG GAGAL!</h3>";
    echo "<p>Silakan periksa kembali logika status pesanan.</p>";
}
echo "</div>";

echo "<hr>";
echo "<h2>📝 Penjelasan Logika</h2>";
echo "<div style='padding: 20px; background: #fff3cd; border-radius: 10px;'>";
echo "<h3>Kondisi Tombol 'Lacak Pesanan' Muncul:</h3>";
echo "<ol>";
echo "<li><strong>payment_status</strong> harus salah satu dari: <code>paid</code>, <code>settlement</code>, <code>capture</code>, <code>completed</code></li>";
echo "<li><strong>DAN</strong></li>";
echo "<li><strong>order_status</strong> harus salah satu dari: <code>processing</code>, <code>diproses</code>, <code>shipped</code>, <code>dikirim</code>, <code>delivered</code>, <code>completed</code>, <code>selesai</code></li>";
echo "</ol>";
echo "<p><strong>Kesimpulan:</strong> Tombol hanya muncul jika pesanan sudah dibayar DAN sedang dalam proses pengiriman.</p>";
echo "</div>";

echo "<hr>";
echo "<h2>🔍 Verifikasi Database</h2>";
echo "<div style='padding: 20px; background: #d1ecf1; border-radius: 10px;'>";
echo "<p>Untuk memverifikasi di database, jalankan query berikut:</p>";
echo "<pre style='background: #fff; padding: 15px; border-radius: 5px;'>";
echo "SELECT \n";
echo "    order_number,\n";
echo "    payment_status,\n";
echo "    order_status,\n";
echo "    CASE \n";
echo "        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')\n";
echo "             AND order_status IN ('processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai')\n";
echo "        THEN 'Tombol Lacak MUNCUL ✅'\n";
echo "        ELSE 'Tombol Lacak TIDAK muncul'\n";
echo "    END as tracking_button_status\n";
echo "FROM orders\n";
echo "ORDER BY created_at DESC\n";
echo "LIMIT 10;";
echo "</pre>";
echo "</div>";

echo "<hr>";
echo "<p style='text-align: center; color: #666;'><em>Test selesai pada " . date('d F Y H:i:s') . "</em></p>";
?>
