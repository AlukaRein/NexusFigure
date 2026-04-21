<?php
/**
 * AUTOMATED BUG DETECTOR
 * Scan otomatis untuk mendeteksi bug dan error di seluruh website
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include '../db.php';
$conn = get_db_connection();

$bugs = [];
$warnings = [];
$passed = [];

// Test 1: Database Connection
try {
    if ($conn && $conn->ping()) {
        $passed[] = "Database connection successful";
    } else {
        $bugs[] = ["critical", "Database connection failed"];
    }
} catch (Exception $e) {
    $bugs[] = ["critical", "Database error: " . $e->getMessage()];
}

// Test 2: Check Required Tables
$requiredTables = [
    'account', 'produk', 'kategori', 'orders', 'order_items',
    'cart', 'wishlist', 'ratings', 'notifications'
];

foreach ($requiredTables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result && $result->num_rows > 0) {
        $passed[] = "Table '$table' exists";
    } else {
        $bugs[] = ["high", "Table '$table' missing"];
    }
}

// Test 3: Check Required Files
$requiredFiles = [
    'Account/login.php',
    'Account/register.php',
    'pages/marketplace.php',
    'pages/product.php',
    'pages/cart.php',
    'pages/checkout.php',
    'pages/purchase-history.php',
    'admin/dashboard.php',
    'API/create_order.php',
    'API/add_to_cart.php'
];

foreach ($requiredFiles as $file) {
    if (file_exists('../' . $file)) {
        $passed[] = "File '$file' exists";
    } else {
        $bugs[] = ["high", "File '$file' missing"];
    }
}
