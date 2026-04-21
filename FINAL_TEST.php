<?php
/**
 * FINAL TEST - Verifikasi semua perbaikan kategori
 */

echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║         FINAL TEST - PERBAIKAN KATEGORI                    ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n\n";

include 'db.php';
$conn = get_db_connection();

$allPassed = true;

// TEST 1: Cek struktur tabel
echo "📋 TEST 1: Struktur Tabel\n";
echo "─────────────────────────────────────────────────────────────\n";

$result = $conn->query("SHOW COLUMNS FROM produk LIKE 'id_kategori'");
if ($result->num_rows > 0) {
    echo "✅ Kolom id_kategori ada di tabel produk\n";
} else {
    echo "❌ Kolom id_kategori TIDAK ada di tabel produk\n";
    $allPassed = false;
}

$result = $conn->query("SELECT COUNT(*) as count FROM kategori");
$row = $result->fetch_assoc();
if ($row['count'] > 0) {
    echo "✅ Tabel kategori memiliki {$row['count']} kategori\n";
} else {
    echo "❌ Tabel kategori kosong\n";
    $allPassed = false;
}
echo "\n";

// TEST 2: Cek produk memiliki kategori
echo "📦 TEST 2: Produk dengan Kategori\n";
echo "─────────────────────────────────────────────────────────────\n";

$result = $conn->query("SELECT COUNT(*) as count FROM produk WHERE id_kategori IS NOT NULL AND id_kategori != 0");
$withCategory = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM produk");
$totalProducts = $result->fetch_assoc()['count'];

$percentage = $totalProducts > 0 ? round(($withCategory / $totalProducts) * 100, 2) : 0;

echo "Total produk: $totalProducts\n";
echo "Produk dengan kategori: $withCategory ($percentage%)\n";

if ($percentage == 100) {
    echo "✅ Semua produk memiliki kategori\n";
} elseif ($percentage >= 80) {
    echo "⚠️ Sebagian besar produk memiliki kategori\n";
} else {
    echo "❌ Banyak produk tanpa kategori\n";
    $allPassed = false;
}
echo "\n";

// TEST 3: Cek JOIN query
echo "🔗 TEST 3: Query JOIN\n";
echo "─────────────────────────────────────────────────────────────\n";

$result = $conn->query("
    SELECT p.id_produk, p.nama_produk, p.id_kategori, k.nama_kategori 
    FROM produk p 
    LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
    LIMIT 3
");

$joinWorks = true;
while ($row = $result->fetch_assoc()) {
    if ($row['id_kategori'] && !$row['nama_kategori']) {
        $joinWorks = false;
        echo "❌ JOIN gagal untuk produk: {$row['nama_produk']}\n";
    } else {
        echo "✅ {$row['nama_produk']} → {$row['nama_kategori']}\n";
    }
}

if ($joinWorks) {
    echo "✅ Query JOIN berfungsi dengan baik\n";
} else {
    $allPassed = false;
}
echo "\n";

// TEST 4: Cek API Response
echo "🌐 TEST 4: API Response\n";
echo "─────────────────────────────────────────────────────────────\n";

ob_start();
include 'API/get_products.php';
$apiOutput = ob_get_clean();

$apiData = json_decode($apiOutput, true);

if ($apiData && isset($apiData['success']) && $apiData['success']) {
    echo "✅ API berhasil mereturn data\n";
    
    if (isset($apiData['products']) && count($apiData['products']) > 0) {
        echo "✅ API mereturn " . count($apiData['products']) . " produk\n";
        
        $firstProduct = $apiData['products'][0];
        if (isset($firstProduct['category'])) {
            echo "✅ Field 'category' ada di response\n";
            echo "   Sample: {$firstProduct['name']} → {$firstProduct['category']}\n";
        } else {
            echo "❌ Field 'category' TIDAK ada di response\n";
            $allPassed = false;
        }
    } else {
        echo "⚠️ API tidak mereturn produk\n";
    }
} else {
    echo "❌ API gagal\n";
    $allPassed = false;
}
echo "\n";

// TEST 5: Cek kategori unik
echo "🏷️ TEST 5: Kategori Unik\n";
echo "─────────────────────────────────────────────────────────────\n";

$result = $conn->query("
    SELECT k.nama_kategori, COUNT(p.id_produk) as jumlah_produk
    FROM kategori k
    LEFT JOIN produk p ON k.id_kategori = p.id_kategori
    GROUP BY k.id_kategori, k.nama_kategori
    ORDER BY jumlah_produk DESC
");

$hasProducts = false;
while ($row = $result->fetch_assoc()) {
    echo "📁 {$row['nama_kategori']}: {$row['jumlah_produk']} produk\n";
    if ($row['jumlah_produk'] > 0) {
        $hasProducts = true;
    }
}

if ($hasProducts) {
    echo "✅ Kategori memiliki produk\n";
} else {
    echo "❌ Tidak ada kategori dengan produk\n";
    $allPassed = false;
}
echo "\n";

// FINAL RESULT
echo "╔════════════════════════════════════════════════════════════╗\n";
if ($allPassed) {
    echo "║                  ✅ SEMUA TEST PASSED!                     ║\n";
    echo "║                                                            ║\n";
    echo "║  Sistem kategori berfungsi dengan sempurna!               ║\n";
} else {
    echo "║                  ❌ ADA TEST YANG GAGAL                    ║\n";
    echo "║                                                            ║\n";
    echo "║  Silakan cek error di atas dan perbaiki                   ║\n";
}
echo "╚════════════════════════════════════════════════════════════╝\n";

$conn->close();
?>
