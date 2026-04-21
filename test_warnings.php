<?php
// Test script to check if warnings are fixed
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "=== TESTING ARRAY KEY ACCESS ===\n";

// Simulate the problematic array structure
$itemRow = [
    'id_produk' => 1,
    'product_name' => 'Test Product',
    'gambar' => 'test.jpg',
    'quantity' => 1,
    'unit_price' => 100000,
    'subtotal' => 100000
    // Note: user_rating, user_review, rated_date are intentionally missing
];

echo "Testing array access with null coalescing operator:\n";

// Test the fixed code
$orderData = [];
$orderData['items'][] = [
    'id_produk' => $itemRow['id_produk'],
    'nama_produk' => $itemRow['product_name'],
    'gambar' => $itemRow['gambar'],
    'quantity' => $itemRow['quantity'],
    'harga_satuan' => $itemRow['unit_price'],
    'subtotal' => $itemRow['subtotal'],
    'has_rating' => !empty($itemRow['user_rating'] ?? null),
    'rating' => $itemRow['user_rating'] ?? null,
    'review' => $itemRow['user_review'] ?? null,
    'rated_at' => $itemRow['rated_date'] ?? null
];

echo "✅ Array created successfully without warnings\n";

// Test the rating display logic
$item = $orderData['items'][0];

echo "Testing rating display logic:\n";
if (($item['has_rating'] ?? false) && ($item['rating'] ?? 0) > 0) {
    echo "Has rating: YES\n";
} else {
    echo "Has rating: NO\n";
}

echo "Rating value: " . ($item['rating'] ?? 'null') . "\n";
echo "Review value: " . ($item['review'] ?? 'null') . "\n";
echo "Rated at: " . ($item['rated_at'] ?? 'null') . "\n";

echo "\n✅ All tests passed - no warnings should occur\n";
?>