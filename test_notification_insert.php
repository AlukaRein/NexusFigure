<?php
require 'db.php';
$conn = get_db_connection();

// Test insert
$testUserId = 1;
$testType = 'test';
$testMessage = 'Test message';
$testOrderId = 1;

$query = "INSERT INTO notifications (user_id, type, message, related_id, is_read, created_at) 
          VALUES ($testUserId, '$testType', '$testMessage', $testOrderId, 0, NOW())";

echo "Query: $query\n\n";

if ($conn->query($query)) {
    echo "✅ Insert berhasil!\n";
    echo "Insert ID: " . $conn->insert_id . "\n";
} else {
    echo "❌ Error: " . $conn->error . "\n";
}

$conn->close();
