<?php
require 'db.php';
$conn = get_db_connection();

echo "=== Struktur Tabel NOTIFICATIONS ===\n\n";
$result = $conn->query('DESCRIBE notifications');

if ($result) {
    while($row = $result->fetch_assoc()) {
        echo $row['Field'] . " - " . $row['Type'] . " - " . $row['Null'] . " - " . $row['Key'] . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

echo "\n=== Struktur Tabel ORDERS ===\n\n";
$result2 = $conn->query('DESCRIBE orders');

if ($result2) {
    while($row = $result2->fetch_assoc()) {
        echo $row['Field'] . " - " . $row['Type'] . "\n";
    }
} else {
    echo "Error: " . $conn->error . "\n";
}

$conn->close();
