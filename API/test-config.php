<?php
echo "Testing config paths...\n\n";

$configPath = __DIR__ . '/../config/midtrans_config.php';
echo "Config path: " . $configPath . "\n";
echo "File exists: " . (file_exists($configPath) ? 'YES' : 'NO') . "\n\n";

if (file_exists($configPath)) {
    require_once $configPath;
    echo "MIDTRANS_SERVER_KEY defined: " . (defined('MIDTRANS_SERVER_KEY') ? 'YES' : 'NO') . "\n";
    echo "MIDTRANS_CLIENT_KEY defined: " . (defined('MIDTRANS_CLIENT_KEY') ? 'YES' : 'NO') . "\n";
    
    if (defined('MIDTRANS_SERVER_KEY')) {
        echo "Server Key: " . substr(MIDTRANS_SERVER_KEY, 0, 10) . "...\n";
    }
}

$dbPath = __DIR__ . '/../db.php';
echo "\nDB path: " . $dbPath . "\n";
echo "DB exists: " . (file_exists($dbPath) ? 'YES' : 'NO') . "\n";
?>