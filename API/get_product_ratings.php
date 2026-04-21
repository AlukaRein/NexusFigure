<?php
header('Content-Type: application/json');

include '../db.php';
$conn = get_db_connection();

$productId = intval($_GET['product_id'] ?? 0);

if ($productId <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID produk tidak valid']);
    exit;
}

// Buat tabel ratings jika belum ada
$createTable = "CREATE TABLE IF NOT EXISTS ratings (
    id_rating INT AUTO_INCREMENT PRIMARY KEY,
    id_account INT NOT NULL,
    id_produk INT NOT NULL,
    id_order INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_account) REFERENCES account(id_account) ON DELETE CASCADE,
    FOREIGN KEY (id_produk) REFERENCES produk(id_produk) ON DELETE CASCADE,
    FOREIGN KEY (id_order) REFERENCES orders(id_order) ON DELETE CASCADE,
    UNIQUE KEY unique_rating (id_order, id_produk, id_account)
)";
$conn->query($createTable);

// Get rating statistics
$statsQuery = "SELECT 
    COUNT(*) as total_reviews,
    AVG(rating) as avg_rating,
    SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
    SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
    SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
    SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
    SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
FROM ratings 
WHERE id_produk = ?";

$stmt = $conn->prepare($statsQuery);
$stmt->bind_param("i", $productId);
$stmt->execute();
$statsResult = $stmt->get_result();
$stats = $statsResult->fetch_assoc();

// Get individual reviews
$reviewsQuery = "SELECT 
    r.rating,
    r.review,
    r.created_at,
    COALESCE(a.full_name, a.username, 'Customer') as customer_name,
    o.order_number
FROM ratings r
LEFT JOIN account a ON r.id_account = a.id_account
LEFT JOIN orders o ON r.id_order = o.id_order
WHERE r.id_produk = ?
ORDER BY r.created_at DESC
LIMIT 20";

$reviewsStmt = $conn->prepare($reviewsQuery);
$reviewsStmt->bind_param("i", $productId);
$reviewsStmt->execute();
$reviewsResult = $reviewsStmt->get_result();

$reviews = [];
while ($review = $reviewsResult->fetch_assoc()) {
    $reviews[] = [
        'rating' => intval($review['rating']),
        'review' => $review['review'],
        'customer_name' => $review['customer_name'],
        'order_number' => $review['order_number'],
        'created_at' => $review['created_at'],
        'created_at_formatted' => date('d F Y', strtotime($review['created_at']))
    ];
}

// Format response
$response = [
    'success' => true,
    'product_id' => $productId,
    'stats' => [
        'total_reviews' => intval($stats['total_reviews']),
        'avg_rating' => round(floatval($stats['avg_rating']), 1),
        'rating_distribution' => [
            '5' => intval($stats['five_star']),
            '4' => intval($stats['four_star']),
            '3' => intval($stats['three_star']),
            '2' => intval($stats['two_star']),
            '1' => intval($stats['one_star'])
        ]
    ],
    'reviews' => $reviews
];

echo json_encode($response);

$stmt->close();
$reviewsStmt->close();
$conn->close();
?>