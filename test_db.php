<?php
require_once __DIR__ . '/Account/db.php';

$mysqli = get_db_connection();
if (!$mysqli) {
    echo "Connection failed or DB not found.<br>";
    exit;
}

echo "Connected to database. Driver: mysqli<br>\n";

try {
    $res = $mysqli->query("SHOW TABLES");
    $tables = [];
    while ($row = $res->fetch_array(MYSQLI_NUM)) {
        $tables[] = $row[0];
    }
    echo "Tables found (" . count($tables) . "): <br>\n";
    echo "<ul>";
    foreach ($tables as $t) {
        echo "<li>" . htmlspecialchars($t) . "</li>\n";
    }
    echo "</ul>";
} catch (Exception $e) {
    echo "Failed to list tables: " . $e->getMessage();
}

?>
