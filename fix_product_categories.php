<?php
/**
 * Script untuk memperbaiki id_kategori pada produk yang NULL
 * Akan mengisi id_kategori berdasarkan nama produk
 */

include 'db.php';
$conn = get_db_connection();

echo "=== MEMPERBAIKI KATEGORI PRODUK ===\n\n";

// Ambil semua kategori
$categories = [];
$result = $conn->query("SELECT id_kategori, nama_kategori FROM kategori");
while($row = $result->fetch_assoc()) {
    $categories[$row['nama_kategori']] = $row['id_kategori'];
}

echo "Kategori yang tersedia:\n";
foreach($categories as $name => $id) {
    echo "- $name (ID: $id)\n";
}
echo "\n";

// Ambil produk yang id_kategori nya NULL atau 0
$result = $conn->query("SELECT id_produk, nama_produk, id_kategori FROM produk WHERE id_kategori IS NULL OR id_kategori = 0 OR id_kategori = ''");

$updated = 0;
$failed = 0;

while($product = $result->fetch_assoc()) {
    $productName = strtolower($product['nama_produk']);
    $newCategoryId = null;
    
    // Deteksi kategori berdasarkan nama produk
    if (preg_match('/(iron man|captain america|thor|hulk|spider|avenger|batman|superman|wonder woman|flash|aquaman|joker)/i', $productName)) {
        // Marvel atau DC
        if (preg_match('/(iron man|captain america|thor|hulk|spider|avenger)/i', $productName)) {
            $newCategoryId = $categories['Marvel'] ?? null;
            $categoryName = 'Marvel';
        } else {
            $newCategoryId = $categories['DC'] ?? null;
            $categoryName = 'DC';
        }
    } elseif (preg_match('/(naruto|sasuke|luffy|one piece|goku|dragon ball|demon slayer|tanjiro|attack on titan|eren|hinata|haikyuu|anime)/i', $productName)) {
        $newCategoryId = $categories['Anime'] ?? null;
        $categoryName = 'Anime';
    } elseif (preg_match('/(game|minecraft|fortnite|pubg|valorant)/i', $productName)) {
        $newCategoryId = $categories['Games'] ?? null;
        $categoryName = 'Games';
    } else {
        // Default ke Lainnya
        $newCategoryId = $categories['Lainnya'] ?? null;
        $categoryName = 'Lainnya';
    }
    
    if ($newCategoryId) {
        $stmt = $conn->prepare("UPDATE produk SET id_kategori = ? WHERE id_produk = ?");
        $stmt->bind_param("ii", $newCategoryId, $product['id_produk']);
        
        if ($stmt->execute()) {
            echo "✅ Produk '{$product['nama_produk']}' → Kategori: $categoryName (ID: $newCategoryId)\n";
            $updated++;
        } else {
            echo "❌ Gagal update produk '{$product['nama_produk']}': " . $stmt->error . "\n";
            $failed++;
        }
        $stmt->close();
    } else {
        echo "⚠️ Kategori tidak ditemukan untuk produk '{$product['nama_produk']}'\n";
        $failed++;
    }
}

echo "\n=== HASIL ===\n";
echo "✅ Berhasil diupdate: $updated produk\n";
echo "❌ Gagal: $failed produk\n";

// Verifikasi hasil
echo "\n=== VERIFIKASI ===\n";
$result = $conn->query("
    SELECT p.id_produk, p.nama_produk, p.id_kategori, k.nama_kategori 
    FROM produk p 
    LEFT JOIN kategori k ON p.id_kategori = k.id_kategori 
    ORDER BY p.id_produk
");

while($row = $result->fetch_assoc()) {
    $kategori = $row['nama_kategori'] ?? 'NULL';
    echo "ID: {$row['id_produk']} - {$row['nama_produk']} → Kategori: $kategori\n";
}

$conn->close();
echo "\n✅ Selesai!\n";
?>
