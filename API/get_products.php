<?php
// Prevent any output before JSON
ob_start();

// Set error reporting to not display errors (log them instead)
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Include db.php from parent directory
require_once __DIR__ . '/../db.php';

// Clear any accidental output
ob_end_clean();

// Set JSON header
header('Content-Type: application/json; charset=utf-8');

try {
    // Get database connection
    $mysqli = get_db_connection();
    
    if (!$mysqli) {
        throw new Exception('Database connection failed');
    }

    // Query products with JOIN to kategori table
    $sql = "SELECT 
                p.id_produk AS id_product, 
                p.nama_produk AS name, 
                COALESCE(p.deskripsi, '') AS description,
                p.harga AS price, 
                p.stok AS stock, 
                COALESCE(k.nama_kategori, 'Tidak ada kategori') AS category, 
                p.gambar AS image_url,
                p.id_kategori
            FROM produk p
            LEFT JOIN kategori k ON p.id_kategori = k.id_kategori
            ORDER BY p.id_produk DESC";

    $result = $mysqli->query($sql);
    
    if (!$result) {
        throw new Exception('Query failed: ' . $mysqli->error);
    }

    $products = [];
    while ($row = $result->fetch_assoc()) {
        $products[] = [
            'id_product' => (int)$row['id_product'],
            'name' => $row['name'],
            'description' => $row['description'],
            'price' => (float)$row['price'],
            'stock' => (int)$row['stock'],
            'category' => $row['category'],
            'image_url' => $row['image_url'],
            'id_kategori' => $row['id_kategori'] ? (int)$row['id_kategori'] : null
        ];
    }

    $mysqli->close();

    echo json_encode([
        'success' => true, 
        'products' => $products
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
exit;