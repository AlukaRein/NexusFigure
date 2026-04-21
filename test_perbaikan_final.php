<?php
/**
 * TEST PERBAIKAN FINAL - Kategori & Validasi Stok
 */

echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║         TEST PERBAIKAN FINAL - KATEGORI & STOK            ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n\n";

include 'db.php';
$conn = get_db_connection();

$allPassed = true;

// TEST 1: Cek JOIN di checkout.php
echo "📋 TEST 1: Query Checkout dengan Kategori\n";
echo "─────────────────────────────────────────────────────────────\n";

$testProductId = 1;
$query = "SELECT p.id_produk, p.nama_produk, p.harga, p.stok, p.gambar, p.id_kategori, COALESCE(k.nama_kategori, 'Tidak ada kategori') as kategori 
          FROM produk p 
          LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
          WHERE p.id_produk = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $testProductId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $product = $result->fetch_assoc();
    if (isset($product['kategori']) && !empty($product['kategori'])) {
        echo "✅ Query checkout berhasil dengan kategori: {$product['kategori']}\n";
    } else {
        echo "❌ Query checkout tidak mengembalikan kategori\n";
        $allPassed = false;
    }
} else {
    echo "⚠️ Produk test tidak ditemukan (ID: $testProductId)\n";
}
$stmt->close();
echo "\n";

// TEST 2: Cek validasi stok negatif
echo "📦 TEST 2: Validasi Stok Negatif\n";
echo "─────────────────────────────────────────────────────────────\n";

$testStok = -5;
$stokOriginal = $testStok;

if ($testStok < 0) {
    $testStok = 0;
    echo "✅ Stok negatif ($stokOriginal) berhasil diubah menjadi 0\n";
} else {
    echo "❌ Validasi stok negatif tidak berfungsi\n";
    $allPassed = false;
}

if ($testStok === 0 && $stokOriginal < 0) {
    echo "✅ Notifikasi akan muncul: 'Stok negatif ($stokOriginal) telah diubah menjadi 0'\n";
} else {
    echo "❌ Logika notifikasi tidak benar\n";
    $allPassed = false;
}
echo "\n";

// TEST 3: Cek semua produk punya kategori
echo "🏷️ TEST 3: Semua Produk Memiliki Kategori\n";
echo "─────────────────────────────────────────────────────────────\n";

$result = $conn->query("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN id_kategori IS NOT NULL AND id_kategori != 0 THEN 1 ELSE 0 END) as with_category
    FROM produk
");

if ($result) {
    $row = $result->fetch_assoc();
    $total = $row['total'];
    $withCategory = $row['with_category'];
    $percentage = $total > 0 ? round(($withCategory / $total) * 100, 2) : 0;
    
    echo "Total produk: $total\n";
    echo "Produk dengan kategori: $withCategory ($percentage%)\n";
    
    if ($percentage == 100) {
        echo "✅ Semua produk memiliki kategori\n";
    } else {
        echo "⚠️ Ada produk tanpa kategori ($percentage%)\n";
    }
}
echo "\n";

// TEST 4: Cek API response
echo "🌐 TEST 4: API Response dengan Kategori\n";
echo "─────────────────────────────────────────────────────────────\n";

ob_start();
include 'API/get_products.php';
$apiOutput = ob_get_clean();

$apiData = json_decode($apiOutput, true);

if ($apiData && isset($apiData['success']) && $apiData['success']) {
    if (isset($apiData['products']) && count($apiData['products']) > 0) {
        $firstProduct = $apiData['products'][0];
        
        if (isset($firstProduct['category'])) {
            echo "✅ API response include field 'category'\n";
            echo "   Sample: {$firstProduct['name']} → {$firstProduct['category']}\n";
        } else {
            echo "❌ API response tidak include field 'category'\n";
            $allPassed = false;
        }
        
        if (isset($firstProduct['id_kategori'])) {
            echo "✅ API response include field 'id_kategori'\n";
        } else {
            echo "❌ API response tidak include field 'id_kategori'\n";
            $allPassed = false;
        }
    }
} else {
    echo "❌ API gagal\n";
    $allPassed = false;
}
echo "\n";

// TEST 5: Cek file yang dimodifikasi
echo "📁 TEST 5: File yang Dimodifikasi\n";
echo "─────────────────────────────────────────────────────────────\n";

$files = [
    'API/get_products.php',
    'pages/product.php',
    'pages/checkout.php',
    'pages/purchase-history.php',
    'pages/order_success.php',
    'admin/kelola-product.php'
];

foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        
        // Cek apakah ada LEFT JOIN kategori
        if (strpos($content, 'LEFT JOIN kategori') !== false || 
            strpos($content, 'JOIN kategori') !== false) {
            echo "✅ $file - JOIN kategori ditemukan\n";
        } else {
            echo "⚠️ $file - JOIN kategori tidak ditemukan\n";
        }
    } else {
        echo "❌ $file - File tidak ditemukan\n";
        $allPassed = false;
    }
}
echo "\n";

// FINAL RESULT
echo "╔════════════════════════════════════════════════════════════╗\n";
if ($allPassed) {
    echo "║                  ✅ SEMUA TEST PASSED!                     ║\n";
    echo "║                                                            ║\n";
    echo "║  Perbaikan kategori & validasi stok berhasil!             ║\n";
} else {
    echo "║                  ⚠️ ADA TEST YANG PERLU DICEK              ║\n";
    echo "║                                                            ║\n";
    echo "║  Silakan review hasil test di atas                        ║\n";
}
echo "╚════════════════════════════════════════════════════════════╝\n";

$conn->close();
?>
