<?php
session_start();

// Check if user is admin/penjual
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'penjual') {
    header("Location: /NexusFigure/index.php");
    exit;
}

include '../db.php';
$userId = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? '';
$inc_helpers = __DIR__ . '/../inc/db_helpers.php';
$helpers_loaded = false;
if (file_exists($inc_helpers)) { 
    include $inc_helpers; 
    $helpers_loaded = true; 
}

$conn = get_db_connection();

// Hanya deklarasikan fungsi-fungsi yang belum ada di db_helpers.php
if (!function_exists('find_foreign_key_column')) {
    // Fungsi untuk mencari kolom foreign key
    function find_foreign_key_column($conn, $table, $referenced_table, $referenced_column) {
        $result = $conn->query("SHOW CREATE TABLE `{$table}`");
        
        if ($result && $row = $result->fetch_assoc()) {
            $create_table = $row['Create Table'];
            
            // Cari constraint foreign key
            if (preg_match_all('/CONSTRAINT `[^`]+` FOREIGN KEY \(`([^`]+)`\) REFERENCES `' . $referenced_table . '` \(`([^`]+)`\)/i', $create_table, $matches)) {
                for ($i = 0; $i < count($matches[0]); $i++) {
                    if ($matches[2][$i] == $referenced_column) {
                        return $matches[1][$i];
                    }
                }
            }
            
            // Coba pola lain untuk foreign key
            if (preg_match_all('/FOREIGN KEY \(`([^`]+)`\) REFERENCES `' . $referenced_table . '`/i', $create_table, $matches)) {
                return $matches[1][0] ?? false;
            }
        }
        
        return false;
    }
}

if (!function_exists('find_primary_key_column')) {
    // Fungsi untuk mencari primary key column
    function find_primary_key_column($conn, $table) {
        $result = $conn->query("SHOW COLUMNS FROM `{$table}`");
        
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                if (strtolower($row['Key']) == 'pri') {
                    return $row['Field'];
                }
            }
        }
        
        return false;
    }
}

// Fungsi untuk menghitung produk terjual dengan benar
function calculateProductsSold($conn, $helpers_loaded) {
    $totalSold = 0;
    
    if ($helpers_loaded) {
        // Cek tabel mana yang ada
        if (table_exists($conn, 'orders') && table_exists($conn, 'order_items')) {
            $orders_table = 'orders';
            $items_table = 'order_items';
            $status_col = find_status_column($conn, $orders_table);
            $qty_col = find_quantity_column($conn, $items_table) ?: 'quantity';
            
            // Cari nama kolom foreign key di order_items
            $fk_column = find_foreign_key_column($conn, $items_table, 'orders', 'id_order');
            if (!$fk_column) {
                // Coba tebak nama kolom yang umum digunakan
                $possible_fk_names = ['order_id', 'id_order', 'orderid', 'orders_id', 'id_orders'];
                $fk_column = 'order_id'; // default
                
                foreach ($possible_fk_names as $col) {
                    if (function_exists('column_exists') && column_exists($conn, $items_table, $col)) {
                        $fk_column = $col;
                        break;
                    }
                }
            }
            
            // Cari nama kolom primary key di orders
            $pk_column = find_primary_key_column($conn, 'orders');
            if (!$pk_column) {
                $pk_column = 'id_order'; // default
            }
            
            // Debug: Tampilkan informasi join
            if (isset($_GET['debug']) && $_GET['debug'] == '1') {
                echo "<div style='background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
                echo "Debug - Orders system:<br>";
                echo "Items table: {$items_table}<br>";
                echo "Orders table: {$orders_table}<br>";
                echo "FK column: {$fk_column}<br>";
                echo "PK column: {$pk_column}<br>";
                echo "Status column: {$status_col}<br>";
                echo "Quantity column: {$qty_col}<br>";
                echo "</div>";
            }
            
            // Hitung produk terjual dari transaksi berhasil
            $q_success = "SELECT SUM(oi.`" . $conn->real_escape_string($qty_col) . "`) as total 
                         FROM " . $items_table . " oi
                         JOIN " . $orders_table . " o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                         WHERE o.`" . $conn->real_escape_string($status_col) . "` 
                         IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
            
            // Hitung produk yang dikembalikan dari transaksi dibatalkan
            $q_cancelled = "SELECT SUM(oi.`" . $conn->real_escape_string($qty_col) . "`) as total 
                           FROM " . $items_table . " oi
                           JOIN " . $orders_table . " o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                           WHERE o.`" . $conn->real_escape_string($status_col) . "` 
                           IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result_success = $conn->query($q_success);
            $success_qty = $result_success ? ($result_success->fetch_assoc()['total'] ?? 0) : 0;
            
            $result_cancelled = $conn->query($q_cancelled);
            $cancelled_qty = $result_cancelled ? ($result_cancelled->fetch_assoc()['total'] ?? 0) : 0;
            
            $totalSold = $success_qty - $cancelled_qty;
            
        } elseif (table_exists($conn, 'transaksi') && table_exists($conn, 'detail_transaksi')) {
            $transaksi_table = 'transaksi';
            $detail_table = 'detail_transaksi';
            $status_col = find_status_column($conn, $transaksi_table);
            $qty_col = find_quantity_column($conn, $detail_table) ?: 'amount';
            
            // Cari nama kolom foreign key di detail_transaksi
            $fk_column = find_foreign_key_column($conn, $detail_table, 'transaksi', 'id_transaksi');
            if (!$fk_column) {
                $fk_column = 'id_transaksi'; // default
            }
            
            // Cari nama kolom primary key di transaksi
            $pk_column = find_primary_key_column($conn, 'transaksi');
            if (!$pk_column) {
                $pk_column = 'id_transaksi'; // default
            }
            
            // Hitung produk terjual dari transaksi berhasil
            $q_success = "SELECT SUM(dt.`" . $conn->real_escape_string($qty_col) . "`) as total 
                         FROM " . $detail_table . " dt
                         JOIN " . $transaksi_table . " t ON dt.`" . $conn->real_escape_string($fk_column) . "` = t.`" . $conn->real_escape_string($pk_column) . "`
                         WHERE t.`" . $conn->real_escape_string($status_col) . "` 
                         IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
            
            // Hitung produk yang dikembalikan dari transaksi dibatalkan
            $q_cancelled = "SELECT SUM(dt.`" . $conn->real_escape_string($qty_col) . "`) as total 
                           FROM " . $detail_table . " dt
                           JOIN " . $transaksi_table . " t ON dt.`" . $conn->real_escape_string($fk_column) . "` = t.`" . $conn->real_escape_string($pk_column) . "`
                           WHERE t.`" . $conn->real_escape_string($status_col) . "` 
                           IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result_success = $conn->query($q_success);
            $success_qty = $result_success ? ($result_success->fetch_assoc()['total'] ?? 0) : 0;
            
            $result_cancelled = $conn->query($q_cancelled);
            $cancelled_qty = $result_cancelled ? ($result_cancelled->fetch_assoc()['total'] ?? 0) : 0;
            
            $totalSold = $success_qty - $cancelled_qty;
        }
    } else {
        // Non-helper version
        // Cek tabel mana yang ada
        $check_orders = $conn->query("SHOW TABLES LIKE 'orders'");
        $check_transaksi = $conn->query("SHOW TABLES LIKE 'transaksi'");
        $check_order_items = $conn->query("SHOW TABLES LIKE 'order_items'");
        $check_detail = $conn->query("SHOW TABLES LIKE 'detail_transaksi'");
        
        if ($check_orders->num_rows > 0 && $check_order_items->num_rows > 0) {
            // Sistem orders - cari nama kolom yang benar
            $result = $conn->query("SHOW COLUMNS FROM order_items");
            $fk_column = 'order_id'; // default
            
            if ($result && $result->num_rows > 0) {
                $possible_fk = ['order_id', 'id_order', 'orderid', 'orders_id', 'id_orders'];
                $found = false;
                
                while ($row = $result->fetch_assoc()) {
                    if (in_array(strtolower($row['Field']), array_map('strtolower', $possible_fk))) {
                        $fk_column = $row['Field'];
                        $found = true;
                        break;
                    }
                }
                
                // Jika tidak ditemukan, coba cari kolom yang mengandung 'order'
                if (!$found) {
                    $result->data_seek(0);
                    while ($row = $result->fetch_assoc()) {
                        if (stripos($row['Field'], 'order') !== false) {
                            $fk_column = $row['Field'];
                            break;
                        }
                    }
                }
            }
            
            // Cari primary key di orders
            $result = $conn->query("SHOW COLUMNS FROM orders");
            $pk_column = 'id_order'; // default
            
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    if (strtolower($row['Key']) == 'pri') {
                        $pk_column = $row['Field'];
                        break;
                    }
                }
            }
            
            // Debug: Tampilkan informasi join
            if (isset($_GET['debug']) && $_GET['debug'] == '1') {
                echo "<div style='background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
                echo "Debug - Non-helper Orders system:<br>";
                echo "FK column: {$fk_column}<br>";
                echo "PK column: {$pk_column}<br>";
                echo "</div>";
            }
            
            // Hitung produk terjual dari transaksi berhasil
            $q_success = "SELECT SUM(oi.quantity) as total 
                         FROM order_items oi
                         JOIN orders o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                         WHERE o.order_status IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
            
            // Hitung produk yang dikembalikan dari transaksi dibatalkan
            $q_cancelled = "SELECT SUM(oi.quantity) as total 
                           FROM order_items oi
                           JOIN orders o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                           WHERE o.order_status IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result_success = $conn->query($q_success);
            $success_qty = $result_success ? ($result_success->fetch_assoc()['total'] ?? 0) : 0;
            
            $result_cancelled = $conn->query($q_cancelled);
            $cancelled_qty = $result_cancelled ? ($result_cancelled->fetch_assoc()['total'] ?? 0) : 0;
            
            $totalSold = $success_qty - $cancelled_qty;
            
        } elseif ($check_transaksi->num_rows > 0 && $check_detail->num_rows > 0) {
            // Sistem transaksi
            // Hitung produk terjual dari transaksi berhasil
            $q_success = "SELECT SUM(dt.jumlah) as total 
                         FROM detail_transaksi dt
                         JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
                         WHERE t.status_pembayaran IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
            
            // Hitung produk yang dikembalikan dari transaksi dibatalkan
            $q_cancelled = "SELECT SUM(dt.jumlah) as total 
                           FROM detail_transaksi dt
                           JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
                           WHERE t.status_pembayaran IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result_success = $conn->query($q_success);
            $success_qty = $result_success ? ($result_success->fetch_assoc()['total'] ?? 0) : 0;
            
            $result_cancelled = $conn->query($q_cancelled);
            $cancelled_qty = $result_cancelled ? ($result_cancelled->fetch_assoc()['total'] ?? 0) : 0;
            
            $totalSold = $success_qty - $cancelled_qty;
        }
    }
    
    return max(0, $totalSold); // Pastikan tidak negatif
}

// Fungsi untuk menghitung total pendapatan
function calculateTotalRevenue($conn, $helpers_loaded) {
    $totalRevenue = 0;
    
    if ($helpers_loaded) {
        if (table_exists($conn, 'orders')) {
            $total_col = find_total_column($conn, 'orders');
            $status_col = find_status_column($conn, 'orders');
            
            if ($total_col && $status_col) {
                $q = "SELECT SUM(`" . $conn->real_escape_string($total_col) . "`) AS total 
                      FROM orders 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
                $result = $conn->query($q);
                $totalRevenue = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        } elseif (table_exists($conn, 'transaksi')) {
            $total_col = find_total_column($conn, 'transaksi');
            $status_col = find_status_column($conn, 'transaksi');
            
            if ($total_col && $status_col) {
                $q = "SELECT SUM(`" . $conn->real_escape_string($total_col) . "`) AS total 
                      FROM transaksi 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
                $result = $conn->query($q);
                $totalRevenue = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        }
    } else {
        // Non-helper version
        if ($conn->query("SHOW TABLES LIKE 'transaksi'")->num_rows > 0) {
            $result = $conn->query("
                SELECT SUM(total_harga) AS total
                FROM transaksi
                WHERE status_pembayaran IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')
            ");
            $totalRevenue = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        } elseif ($conn->query("SHOW TABLES LIKE 'orders'")->num_rows > 0) {
            $result = $conn->query("
                SELECT SUM(total_price) AS total
                FROM orders
                WHERE order_status IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')
            ");
            $totalRevenue = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    }
    
    return $totalRevenue;
}

// Fungsi untuk menghitung total transaksi
function calculateTotalTransactions($conn, $helpers_loaded) {
    $totalTransactions = 0;
    
    if ($helpers_loaded) {
        if (table_exists($conn, 'orders')) {
            $status_col = find_status_column($conn, 'orders');
            if ($status_col) {
                $q = "SELECT COUNT(*) AS total 
                      FROM orders 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
                $result = $conn->query($q);
                $totalTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        } elseif (table_exists($conn, 'transaksi')) {
            $status_col = find_status_column($conn, 'transaksi');
            if ($status_col) {
                $q = "SELECT COUNT(*) AS total 
                      FROM transaksi 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
                $result = $conn->query($q);
                $totalTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        }
    } else {
        // Non-helper version
        if ($conn->query("SHOW TABLES LIKE 'transaksi'")->num_rows > 0) {
            $result = $conn->query("
                SELECT COUNT(*) AS total
                FROM transaksi
                WHERE status_pembayaran IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')
            ");
            $totalTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        } elseif ($conn->query("SHOW TABLES LIKE 'orders'")->num_rows > 0) {
            $result = $conn->query("
                SELECT COUNT(*) AS total
                FROM orders
                WHERE order_status IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')
            ");
            $totalTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    }
    
    return $totalTransactions;
}

// Fungsi untuk menghitung transaksi yang dibatalkan
function calculateCancelledTransactions($conn, $helpers_loaded) {
    $cancelledTransactions = 0;
    
    if ($helpers_loaded) {
        if (table_exists($conn, 'orders')) {
            $status_col = find_status_column($conn, 'orders');
            if ($status_col) {
                $q = "SELECT COUNT(*) AS total 
                      FROM orders 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('cancelled', 'dibatalkan', 'refunded')";
                $result = $conn->query($q);
                $cancelledTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        } elseif (table_exists($conn, 'transaksi')) {
            $status_col = find_status_column($conn, 'transaksi');
            if ($status_col) {
                $q = "SELECT COUNT(*) AS total 
                      FROM transaksi 
                      WHERE `" . $conn->real_escape_string($status_col) . "` 
                      IN ('cancelled', 'dibatalkan', 'refunded')";
                $result = $conn->query($q);
                $cancelledTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            }
        }
    } else {
        // Non-helper version
        if ($conn->query("SHOW TABLES LIKE 'transaksi'")->num_rows > 0) {
            $result = $conn->query("
                SELECT COUNT(*) AS total
                FROM transaksi
                WHERE status_pembayaran IN ('cancelled', 'dibatalkan', 'refunded')
            ");
            $cancelledTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        } elseif ($conn->query("SHOW TABLES LIKE 'orders'")->num_rows > 0) {
            $result = $conn->query("
                SELECT COUNT(*) AS total
                FROM orders
                WHERE order_status IN ('cancelled', 'dibatalkan', 'refunded')
            ");
            $cancelledTransactions = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    }
    
    return $cancelledTransactions;
}

// Fungsi untuk menghitung produk yang dikembalikan dari transaksi dibatalkan
function calculateReturnedProducts($conn, $helpers_loaded) {
    $returnedProducts = 0;
    
    if ($helpers_loaded) {
        if (table_exists($conn, 'orders') && table_exists($conn, 'order_items')) {
            $items_table = 'order_items';
            $qty_col = find_quantity_column($conn, $items_table) ?: 'quantity';
            $status_col = find_status_column($conn, 'orders');
            
            // Cari nama kolom foreign key di order_items
            $fk_column = find_foreign_key_column($conn, $items_table, 'orders', 'id_order');
            if (!$fk_column) {
                $possible_fk_names = ['order_id', 'id_order', 'orderid', 'orders_id', 'id_orders'];
                $fk_column = 'order_id'; // default
                
                foreach ($possible_fk_names as $col) {
                    if (function_exists('column_exists') && column_exists($conn, $items_table, $col)) {
                        $fk_column = $col;
                        break;
                    }
                }
            }
            
            // Cari nama kolom primary key di orders
            $pk_column = find_primary_key_column($conn, 'orders');
            if (!$pk_column) {
                $pk_column = 'id_order'; // default
            }
            
            $q = "SELECT SUM(oi.`" . $conn->real_escape_string($qty_col) . "`) as total 
                  FROM " . $items_table . " oi
                  JOIN orders o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                  WHERE o.`" . $conn->real_escape_string($status_col) . "` 
                  IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result = $conn->query($q);
            $returnedProducts = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
            
        } elseif (table_exists($conn, 'transaksi') && table_exists($conn, 'detail_transaksi')) {
            $detail_table = 'detail_transaksi';
            $qty_col = find_quantity_column($conn, $detail_table) ?: 'amount';
            $status_col = find_status_column($conn, 'transaksi');
            
            $q = "SELECT SUM(dt.`" . $conn->real_escape_string($qty_col) . "`) as total 
                  FROM " . $detail_table . " dt
                  JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
                  WHERE t.`" . $conn->real_escape_string($status_col) . "` 
                  IN ('cancelled', 'dibatalkan', 'refunded')";
            
            $result = $conn->query($q);
            $returnedProducts = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    } else {
        // Non-helper version
        if ($conn->query("SHOW TABLES LIKE 'order_items'")->num_rows > 0) {
            // Cari nama kolom foreign key di order_items
            $result = $conn->query("SHOW COLUMNS FROM order_items");
            $fk_column = 'order_id'; // default
            
            if ($result && $result->num_rows > 0) {
                $possible_fk = ['order_id', 'id_order', 'orderid', 'orders_id', 'id_orders'];
                $found = false;
                
                while ($row = $result->fetch_assoc()) {
                    if (in_array(strtolower($row['Field']), array_map('strtolower', $possible_fk))) {
                        $fk_column = $row['Field'];
                        $found = true;
                        break;
                    }
                }
                
                if (!$found) {
                    $result->data_seek(0);
                    while ($row = $result->fetch_assoc()) {
                        if (stripos($row['Field'], 'order') !== false) {
                            $fk_column = $row['Field'];
                            break;
                        }
                    }
                }
            }
            
            // Cari primary key di orders
            $result = $conn->query("SHOW COLUMNS FROM orders");
            $pk_column = 'id_order'; // default
            
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    if (strtolower($row['Key']) == 'pri') {
                        $pk_column = $row['Field'];
                        break;
                    }
                }
            }
            
            $result = $conn->query("
                SELECT SUM(oi.quantity) as total
                FROM order_items oi
                JOIN orders o ON oi.`" . $conn->real_escape_string($fk_column) . "` = o.`" . $conn->real_escape_string($pk_column) . "`
                WHERE o.order_status IN ('cancelled', 'dibatalkan', 'refunded')
            ");
            $returnedProducts = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        } elseif ($conn->query("SHOW TABLES LIKE 'detail_transaksi'")->num_rows > 0) {
            $result = $conn->query("
                SELECT SUM(dt.jumlah) as total
                FROM detail_transaksi dt
                JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
                WHERE t.status_pembayaran IN ('cancelled', 'dibatalkan', 'refunded')
            ");
            $returnedProducts = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    }
    
    return $returnedProducts;
}

// Hitung semua statistik
$totalPendapatan = calculateTotalRevenue($conn, $helpers_loaded);
$totalTransaksi = calculateTotalTransactions($conn, $helpers_loaded);
$produkTerjual = calculateProductsSold($conn, $helpers_loaded);
$transaksiDibatalkan = calculateCancelledTransactions($conn, $helpers_loaded);
$produkDikembalikan = calculateReturnedProducts($conn, $helpers_loaded);

// Hitung rata-rata nilai pesanan
$avgOrderValue = ($totalTransaksi > 0) ? $totalPendapatan / $totalTransaksi : 0;

// Hitung total pelanggan aktif (yang sudah melakukan transaksi berhasil)
$totalPelanggan = 0;
if ($helpers_loaded) {
    if (table_exists($conn, 'orders')) {
        $user_id_col = find_user_id_column($conn, 'orders');
        $status_col = find_status_column($conn, 'orders');
        
        if ($user_id_col && $status_col) {
            $q = "SELECT COUNT(DISTINCT `" . $conn->real_escape_string($user_id_col) . "`) AS total 
                  FROM orders 
                  WHERE `" . $conn->real_escape_string($status_col) . "` 
                  IN ('completed', 'selesai', 'success', 'paid', 'lunas', 'dibayar')";
            $result = $conn->query($q);
            $totalPelanggan = $result ? ($result->fetch_assoc()['total'] ?? 0) : 0;
        }
    }
}

// Debug: Tampilkan detail jika diperlukan
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    echo "<pre style='background: #333; color: #fff; padding: 20px; border-radius: 10px; margin: 20px 0;'>";
    echo "=== DEBUG LAPORAN ===\n\n";
    echo "Total Pendapatan: Rp " . number_format($totalPendapatan, 0, ',', '.') . "\n";
    echo "Total Transaksi Sukses: " . $totalTransaksi . "\n";
    echo "Transaksi Dibatalkan: " . $transaksiDibatalkan . "\n";
    echo "Produk Terjual (net): " . $produkTerjual . "\n";
    echo "Produk Dikembalikan: " . $produkDikembalikan . "\n";
    echo "Rata-rata Pesanan: Rp " . number_format($avgOrderValue, 0, ',', '.') . "\n";
    echo "Total Pelanggan Aktif: " . $totalPelanggan . "\n";
    
    // Hitung rates untuk debugging
    $totalAll = $totalTransaksi + $transaksiDibatalkan;
    $successRate = $totalAll > 0 ? ($totalTransaksi / $totalAll) * 100 : 0;
    $cancelRate = $totalAll > 0 ? ($transaksiDibatalkan / $totalAll) * 100 : 0;
    
    echo "\n=== PERHITUNGAN ===\n";
    echo "Total Semua Transaksi: " . $totalAll . "\n";
    echo "Tingkat Sukses: " . number_format($successRate, 1) . "%\n";
    echo "Rasio Pembatalan: " . number_format($cancelRate, 1) . "%\n";
    
    $grossSold = $produkTerjual + $produkDikembalikan;
    echo "\nProduk terjual kotor: " . $grossSold . "\n";
    echo "Produk dikembalikan: " . $produkDikembalikan . "\n";
    echo "Produk terjual net: " . $produkTerjual . "\n";
    
    echo "</pre>";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan - Nexus Figura Shop</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #bfe9e7 0%, #f5d5e0 100%);
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 280px;
            height: 100vh;
            background: #ffffff;
            box-shadow: 2px 0 15px rgba(0,0,0,0.1);
            z-index: 100;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            text-align: center;
            color: white;
        }

        .sidebar-header h2 {
            font-size: 24px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .sidebar-header p {
            font-size: 14px;
            opacity: 0.9;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 15px 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
            color: #2c3e50;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            background: #ffffff;
            position: relative;
            overflow: hidden;
        }

        .menu-item::before {
            content: '';
            position: absolute;
            left: -100%;
            top: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, rgba(139, 111, 71, 0.1), rgba(139, 111, 71, 0.05));
            transition: left 0.5s;
        }

        .menu-item:hover::before {
            left: 100%;
        }

        .menu-item:hover, .menu-item.active {
            background: #f9f6f2;
            border-left-color: #8b6f47;
            padding-left: 30px;
            color: #8b6f47;
        }

        .menu-item span:first-child {
            font-size: 20px;
            width: 24px;
            text-align: center;
        }

        .menu-item span:last-child {
            font-weight: 600;
            font-size: 15px;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 30px;
            min-height: 100vh;
        }

        .header {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: #2c3e50;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .welcome-text {
            color: #6c757d;
            font-size: 16px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border: 2px solid transparent;
            cursor: pointer;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            opacity: 0.1;
            border-radius: 0 20px 0 100%;
        }

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.15);
            border-color: #8b6f47;
        }

        .stat-icon {
            font-size: 48px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 70px;
            height: 70px;
            border-radius: 15px;
            background: linear-gradient(135deg, #f9f6f2 0%, #fff5e6 100%);
            color: #8b6f47;
        }

        .stat-value {
            font-size: 36px;
            font-weight: 800;
            color: #2c3e50;
            margin-bottom: 5px;
            line-height: 1;
        }

        .stat-label {
            color: #6c757d;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        /* Main Reports Section */
        .reports-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .reports-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .reports-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }

        .report-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            border-top: 5px solid;
        }

        .report-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }

        .report-card.revenue {
            border-top-color: #4caf50;
        }

        .report-card.transactions {
            border-top-color: #2196f3;
        }

        .report-card.products {
            border-top-color: #ff9800;
        }

        .report-card.customers {
            border-top-color: #9c27b0;
        }

        .report-card.avg {
            border-top-color: #f44336;
        }

        .report-card.cancelled {
            border-top-color: #757575;
        }

        .report-card-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }

        .report-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
        }

        .report-card.revenue .report-icon {
            background: rgba(76, 175, 80, 0.1);
            color: #4caf50;
        }

        .report-card.transactions .report-icon {
            background: rgba(33, 150, 243, 0.1);
            color: #2196f3;
        }

        .report-card.products .report-icon {
            background: rgba(255, 152, 0, 0.1);
            color: #ff9800;
        }

        .report-card.customers .report-icon {
            background: rgba(156, 39, 176, 0.1);
            color: #9c27b0;
        }

        .report-card.avg .report-icon {
            background: rgba(244, 67, 54, 0.1);
            color: #f44336;
        }

        .report-card.cancelled .report-icon {
            background: rgba(117, 117, 117, 0.1);
            color: #757575;
        }

        .report-title {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .report-description {
            font-size: 12px;
            color: #6c757d;
        }

        .report-value {
            font-size: 32px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .report-card.revenue .report-value {
            color: #4caf50;
        }

        .report-card.transactions .report-value {
            color: #2196f3;
        }

        .report-card.products .report-value {
            color: #ff9800;
        }

        .report-card.customers .report-value {
            color: #9c27b0;
        }

        .report-card.avg .report-value {
            color: #f44336;
        }

        .report-card.cancelled .report-value {
            color: #757575;
        }

        .report-trend {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 14px;
            font-weight: 600;
        }

        .trend-up {
            color: #4caf50;
        }

        .trend-down {
            color: #f44336;
        }

        /* Overview Section */
        .overview-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .overview-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .overview-card {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 15px;
            border-left: 4px solid;
        }

        .overview-card.performance {
            border-left-color: #4caf50;
        }

        .overview-card.ratios {
            border-left-color: #2196f3;
        }

        .overview-card h3 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .overview-stats {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .overview-stat {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #e0e0e0;
        }

        .overview-stat:last-child {
            border-bottom: none;
        }

        .overview-label {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #6c757d;
            font-size: 14px;
        }

        .overview-value {
            font-weight: 700;
            font-size: 16px;
        }

        .overview-value.success {
            color: #4caf50;
        }

        .overview-value.warning {
            color: #ff9800;
        }

        .overview-value.danger {
            color: #f44336;
        }

        .overview-value.info {
            color: #2196f3;
        }

        /* Breakdown Section */
        .breakdown-section {
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .breakdown-section h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .breakdown-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .breakdown-item {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            border: 2px solid #e0e0e0;
        }

        .breakdown-item h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .breakdown-details {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .breakdown-detail {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
        }

        .breakdown-detail:last-child {
            border-top: 2px solid #e0e0e0;
            margin-top: 5px;
            padding-top: 12px;
            font-weight: 700;
        }

        .detail-label {
            color: #6c757d;
            font-size: 13px;
        }

        .detail-value {
            font-weight: 600;
            color: #2c3e50;
        }

        .detail-value.success {
            color: #4caf50;
        }

        .detail-value.danger {
            color: #f44336;
        }

        .detail-value.primary {
            color: #2196f3;
        }

        /* Export Options */
        .export-options {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .export-options h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .export-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .export-btn {
            padding: 15px 25px;
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #2c3e50;
        }

        .export-btn:hover {
            background: #8b6f47;
            color: white;
            border-color: #8b6f47;
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(139, 111, 71, 0.2);
        }

        /* Debug Link */
        .debug-link {
            text-align: center;
            margin-top: 20px;
            font-size: 12px;
        }

        .debug-link a {
            color: #999;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .debug-link a:hover {
            color: #8b6f47;
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-280px);
                transition: transform 0.3s ease;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 15px;
            }

            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
                padding: 20px;
            }

            .stats-grid,
            .reports-grid,
            .overview-grid,
            .breakdown-content {
                grid-template-columns: 1fr;
            }

            .export-buttons {
                flex-direction: column;
            }

            .export-btn {
                width: 100%;
                justify-content: center;
            }
        }

        /* Print Styles */
        @media print {
            .sidebar, .export-options {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                padding: 0;
            }
            
            .header, .reports-section, .overview-section, .breakdown-section {
                box-shadow: none;
                border: 1px solid #ddd;
                margin-bottom: 20px;
            }
            
            .report-card, .stat-card, .overview-card, .breakdown-item {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-store"></i> Admin Panel</h2>
            <p><?php echo htmlspecialchars($username); ?></p>
            <div style="margin-top: 10px; font-size: 12px; background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 15px; display: inline-block;">
                <i class="fas fa-shield-alt"></i> <?php echo $_SESSION['role'] === 'admin' ? 'Administrator' : 'Penjual'; ?>
            </div>
        </div>
        <div class="sidebar-menu">
            <a href="/NexusFigure/admin/dashboard.php" class="menu-item">
                <span><i class="fa-solid fa-chart-column"></i></span>
                <span>Dashboard</span>
            </a>
            <a href="/NexusFigure/admin/kelola-product.php" class="menu-item">
                <span><i class="fa-solid fa-list-check"></i></span>
                <span>Kelola Produk</span>
            </a>
            <a href="/NexusFigure/admin/kelola-pesanan.php" class="menu-item">
                <span><i class="fas fa-shopping-cart"></i></span>
                <span>Kelola Pesanan</span>
            </a>
            <a href="/NexusFigure/admin/data-pelanggan.php" class="menu-item">
                <span><i class="fas fa-users"></i></span>
                <span>Data Pelanggan</span>
            </a>
            <a href="/NexusFigure/admin/laporan.php" class="menu-item active">
                <span><i class="fa-solid fa-chart-line"></i></span>
                <span>Laporan</span>
            </a>
            <a href="/NexusFigure/pages/marketplace.php" class="menu-item">
                <span><i class="fas fa-store"></i></span>
                <span>Marketplace</span>
            </a>
            <a href="/NexusFigure/pages/profile.php" class="menu-item">
                <span><i class="fas fa-user"></i></span>
                <span>Profil Saya</span>
            </a>
            <a href="/NexusFigure/Account/logout.php" class="menu-item" style="color: #e74c3c;">
                <span><i class="fas fa-sign-out-alt"></i></span>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div>
                <h1><i class="fa-solid fa-chart-line"></i> Laporan Penjualan</h1>
                <p class="welcome-text">
                    <i class="fas fa-hand-wave"></i> Analisis lengkap performa penjualan marketplace
                </p>
            </div>
            <div style="font-size: 14px; color: #6c757d; background: #f8f9fa; padding: 8px 16px; border-radius: 10px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-calendar"></i>
                <?php echo date('d F Y'); ?>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-money-bill-trend-up"></i></div>
                <div class="stat-value">Rp <?php echo number_format($totalPendapatan, 0, ',', '.'); ?></div>
                <div class="stat-label">Total Pendapatan</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-cart-shopping"></i></div>
                <div class="stat-value"><?php echo number_format($totalTransaksi, 0, ',', '.'); ?></div>
                <div class="stat-label">Transaksi Sukses</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-boxes-packing"></i></div>
                <div class="stat-value"><?php echo number_format($produkTerjual, 0, ',', '.'); ?></div>
                <div class="stat-label">Produk Terjual</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
                <div class="stat-value"><?php echo number_format($totalPelanggan, 0, ',', '.'); ?></div>
                <div class="stat-label">Pelanggan Aktif</div>
            </div>
        </div>

        <!-- Main Reports -->
        <div class="reports-section">
            <h2><i class="fa-solid fa-chart-column"></i> Ringkasan Utama</h2>
            <div class="reports-grid">
                <div class="report-card revenue">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-money-bill-wave"></i></div>
                        <div>
                            <div class="report-title">Total Pendapatan</div>
                            <div class="report-description">Dari transaksi sukses</div>
                        </div>
                    </div>
                    <div class="report-value">Rp <?php echo number_format($totalPendapatan, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-up">
                        <i class="fa-solid fa-arrow-trend-up"></i>
                        <?php 
                        $grossSold = $produkTerjual + $produkDikembalikan;
                        $avgRevenue = $grossSold > 0 ? $totalPendapatan / $grossSold : 0;
                        echo 'Rp ' . number_format($avgRevenue, 0, ',', '.') . '/produk';
                        ?>
                    </div>
                </div>

                <div class="report-card transactions">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-receipt"></i></div>
                        <div>
                            <div class="report-title">Transaksi Sukses</div>
                            <div class="report-description">Pesanan berhasil diproses</div>
                        </div>
                    </div>
                    <div class="report-value"><?php echo number_format($totalTransaksi, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-up">
                        <i class="fa-solid fa-chart-line"></i>
                        <?php 
                        $totalAll = $totalTransaksi + $transaksiDibatalkan;
                        $successRate = $totalAll > 0 ? ($totalTransaksi / $totalAll) * 100 : 0;
                        echo number_format($successRate, 1) . '% sukses';
                        ?>
                    </div>
                </div>

                <div class="report-card products">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-box"></i></div>
                        <div>
                            <div class="report-title">Produk Terjual (Net)</div>
                            <div class="report-description">Setelah pengembalian</div>
                        </div>
                    </div>
                    <div class="report-value"><?php echo number_format($produkTerjual, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-up">
                        <i class="fa-solid fa-boxes-stacked"></i>
                        <?php 
                        $grossSold = $produkTerjual + $produkDikembalikan;
                        echo number_format($grossSold, 0, ',', '.') . ' (kotor)';
                        ?>
                    </div>
                </div>

                <div class="report-card cancelled">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-ban"></i></div>
                        <div>
                            <div class="report-title">Transaksi Dibatalkan</div>
                            <div class="report-description">Pesanan yang dibatalkan</div>
                        </div>
                    </div>
                    <div class="report-value"><?php echo number_format($transaksiDibatalkan, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-down">
                        <i class="fa-solid fa-arrow-trend-down"></i>
                        <?php 
                        $totalAll = $totalTransaksi + $transaksiDibatalkan;
                        $cancelRate = $totalAll > 0 ? ($transaksiDibatalkan / $totalAll) * 100 : 0;
                        echo number_format($cancelRate, 1) . '% batal';
                        ?>
                    </div>
                </div>

                <div class="report-card avg">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-calculator"></i></div>
                        <div>
                            <div class="report-title">Rata-rata Pesanan</div>
                            <div class="report-description">Nilai per transaksi</div>
                        </div>
                    </div>
                    <div class="report-value">Rp <?php echo number_format($avgOrderValue, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-up">
                        <i class="fa-solid fa-scale-balanced"></i>
                        <?php 
                        $avgProducts = $totalTransaksi > 0 ? $produkTerjual / $totalTransaksi : 0;
                        echo number_format($avgProducts, 1) . ' produk/transaksi';
                        ?>
                    </div>
                </div>

                <?php if ($totalPelanggan > 0): ?>
                <div class="report-card customers">
                    <div class="report-card-header">
                        <div class="report-icon"><i class="fa-solid fa-user-group"></i></div>
                        <div>
                            <div class="report-title">Pelanggan Aktif</div>
                            <div class="report-description">Sudah bertransaksi</div>
                        </div>
                    </div>
                    <div class="report-value"><?php echo number_format($totalPelanggan, 0, ',', '.'); ?></div>
                    <div class="report-trend trend-up">
                        <i class="fa-solid fa-chart-user"></i>
                        <?php 
                        $avgPerCustomer = $totalPelanggan > 0 ? $totalTransaksi / $totalPelanggan : 0;
                        echo number_format($avgPerCustomer, 1) . ' transaksi/pelanggan';
                        ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Performance Overview -->
        <div class="overview-section">
            <h2><i class="fa-solid fa-chart-pie"></i> Analisis Performa</h2>
            <div class="overview-grid">
                <div class="overview-card performance">
                    <h3><i class="fa-solid fa-trophy"></i> Tingkat Keberhasilan</h3>
                    <div class="overview-stats">
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-check-circle"></i>
                                <span>Transaksi Sukses</span>
                            </div>
                            <div class="overview-value success"><?php echo number_format($totalTransaksi, 0, ',', '.'); ?></div>
                        </div>
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-times-circle"></i>
                                <span>Transaksi Dibatalkan</span>
                            </div>
                            <div class="overview-value danger"><?php echo number_format($transaksiDibatalkan, 0, ',', '.'); ?></div>
                        </div>
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-chart-simple"></i>
                                <span>Total Semua Transaksi</span>
                            </div>
                            <div class="overview-value info"><?php echo number_format($totalTransaksi + $transaksiDibatalkan, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                </div>

                <div class="overview-card ratios">
                    <h3><i class="fa-solid fa-percent"></i> Rasio & Persentase</h3>
                    <div class="overview-stats">
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-arrow-up"></i>
                                <span>Tingkat Sukses</span>
                            </div>
                            <div class="overview-value success">
                                <?php 
                                $totalAll = $totalTransaksi + $transaksiDibatalkan;
                                $successRate = $totalAll > 0 ? ($totalTransaksi / $totalAll) * 100 : 0;
                                echo number_format($successRate, 1) . '%';
                                ?>
                            </div>
                        </div>
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-arrow-down"></i>
                                <span>Rasio Pembatalan</span>
                            </div>
                            <div class="overview-value danger">
                                <?php 
                                $cancelRate = $totalAll > 0 ? ($transaksiDibatalkan / $totalAll) * 100 : 0;
                                echo number_format($cancelRate, 1) . '%';
                                ?>
                            </div>
                        </div>
                        <div class="overview-stat">
                            <div class="overview-label">
                                <i class="fa-solid fa-cart-shopping"></i>
                                <span>Produk/Transaksi</span>
                            </div>
                            <div class="overview-value warning">
                                <?php 
                                $avgPerTransaction = $totalTransaksi > 0 ? $produkTerjual / $totalTransaksi : 0;
                                echo number_format($avgPerTransaction, 1);
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Breakdown Details -->
        <div class="breakdown-section">
            <h2><i class="fa-solid fa-magnifying-glass-chart"></i> Detail Analisis</h2>
            <div class="breakdown-content">
                <div class="breakdown-item">
                    <h3><i class="fa-solid fa-box-open"></i> Perhitungan Produk Terjual</h3>
                    <div class="breakdown-details">
                        <div class="breakdown-detail">
                            <div class="detail-label">Produk dari transaksi sukses:</div>
                            <div class="detail-value success">
                                <?php 
                                $grossSold = $produkTerjual + $produkDikembalikan;
                                echo number_format($grossSold, 0, ',', '.');
                                ?>
                            </div>
                        </div>
                        <div class="breakdown-detail">
                            <div class="detail-label">Produk dikembalikan:</div>
                            <div class="detail-value danger">- <?php echo number_format($produkDikembalikan, 0, ',', '.'); ?></div>
                        </div>
                        <div class="breakdown-detail">
                            <div class="detail-label">Produk terjual bersih:</div>
                            <div class="detail-value primary"><?php echo number_format($produkTerjual, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                </div>

                <div class="breakdown-item">
                    <h3><i class="fa-solid fa-chart-line"></i> Analisis Nilai</h3>
                    <div class="breakdown-details">
                        <div class="breakdown-detail">
                            <div class="detail-label">Nilai rata-rata pesanan:</div>
                            <div class="detail-value success">Rp <?php echo number_format($avgOrderValue, 0, ',', '.'); ?></div>
                        </div>
                        <div class="breakdown-detail">
                            <div class="detail-label">Nilai per produk:</div>
                            <div class="detail-value success">
                                <?php 
                                $valuePerProduct = $produkTerjual > 0 ? $totalPendapatan / $produkTerjual : 0;
                                echo 'Rp ' . number_format($valuePerProduct, 0, ',', '.');
                                ?>
                            </div>
                        </div>
                        <div class="breakdown-detail">
                            <div class="detail-label">Pendapatan per transaksi:</div>
                            <div class="detail-value primary">Rp <?php echo number_format($totalPendapatan, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Export Options -->
        <div class="export-options">
            <h2><i class="fa-solid fa-file-export"></i> Export Laporan</h2>
            <div class="export-buttons">
                <button onclick="printReport()" class="export-btn">
                    <i class="fa-solid fa-print"></i> Cetak Laporan
                </button>
                <button onclick="exportToPDF()" class="export-btn">
                    <i class="fa-solid fa-file-pdf"></i> Export ke PDF
                </button>
                <button onclick="exportToExcel()" class="export-btn">
                    <i class="fa-solid fa-file-excel"></i> Export ke Excel
                </button>
                <button onclick="exportToCSV()" class="export-btn">
                    <i class="fa-solid fa-file-csv"></i> Export ke CSV
                </button>
            </div>
        </div>

        <!-- Debug Link -->
        <div class="debug-link">
            <a href="?debug=1">
                <i class="fa-solid fa-bug"></i> Mode Debug
            </a>
        </div>
    </div>

    <script>
// Print report function - FIXED
function printReport() {
    var printWindow = window.open('', '_blank');
    var today = new Date().toLocaleDateString('id-ID');
    
    // Hitung rates untuk laporan
    var totalAll = <?php echo $totalTransaksi + $transaksiDibatalkan; ?>;
    var successRate = totalAll > 0 ? (<?php echo $totalTransaksi; ?> / totalAll) * 100 : 0;
    var cancelRate = totalAll > 0 ? (<?php echo $transaksiDibatalkan; ?> / totalAll) * 100 : 0;
    
    var htmlContent = '<html>' +
        '<head>' +
        '<title>Laporan Penjualan - <?php echo htmlspecialchars($username); ?></title>' +
        '<style>' +
        'body { font-family: Arial, sans-serif; margin: 20px; }' +
        'h1 { color: #333; text-align: center; margin-bottom: 10px; }' +
        '.date { text-align: center; color: #666; margin-bottom: 30px; }' +
        '.summary { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 30px; }' +
        '.summary-item { flex: 1; min-width: 200px; background: #f5f5f5; padding: 15px; border-radius: 8px; text-align: center; }' +
        '.summary-value { font-size: 24px; font-weight: bold; margin: 10px 0; }' +
        '.summary-label { color: #666; font-size: 14px; }' +
        'table { width: 100%; border-collapse: collapse; margin: 20px 0; }' +
        'th { background: #f5f5f5; padding: 12px; text-align: left; border: 1px solid #ddd; }' +
        'td { padding: 10px; border: 1px solid #ddd; }' +
        '.success { color: #4caf50; }' +
        '.danger { color: #f44336; }' +
        '.warning { color: #ff9800; }' +
        '.info { color: #2196f3; }' +
        '@media print { body { margin: 0; } .summary-item { break-inside: avoid; } }' +
        '</style>' +
        '</head>' +
        '<body>' +
        '<h1>Laporan Penjualan</h1>' +
        '<div class="date">Tanggal: ' + today + '</div>' +
        '<div class="date">Dibuat oleh: <?php echo htmlspecialchars($username); ?></div>' +
        '<div class="summary">' +
        '<div class="summary-item">' +
        '<div class="summary-value">Rp <?php echo number_format($totalPendapatan, 0, ",", "."); ?></div>' +
        '<div class="summary-label">Total Pendapatan</div>' +
        '</div>' +
        '<div class="summary-item">' +
        '<div class="summary-value"><?php echo number_format($totalTransaksi, 0, ",", "."); ?></div>' +
        '<div class="summary-label">Transaksi Sukses</div>' +
        '</div>' +
        '<div class="summary-item">' +
        '<div class="summary-value"><?php echo number_format($produkTerjual, 0, ",", "."); ?></div>' +
        '<div class="summary-label">Produk Terjual</div>' +
        '</div>' +
        '<div class="summary-item">' +
        '<div class="summary-value"><?php echo number_format($totalPelanggan, 0, ",", "."); ?></div>' +
        '<div class="summary-label">Pelanggan Aktif</div>' +
        '</div>' +
        '</div>' +
        '<h2>Detail Performa</h2>' +
        '<table>' +
        '<tr>' +
        '<th>Metrik</th>' +
        '<th>Nilai</th>' +
        '<th>Persentase</th>' +
        '</tr>' +
        '<tr>' +
        '<td>Transaksi Sukses</td>' +
        '<td class="success"><?php echo number_format($totalTransaksi, 0, ",", "."); ?></td>' +
        '<td class="success">' + successRate.toFixed(1) + '%</td>' +
        '</tr>' +
        '<tr>' +
        '<td>Transaksi Dibatalkan</td>' +
        '<td class="danger"><?php echo number_format($transaksiDibatalkan, 0, ",", "."); ?></td>' +
        '<td class="danger">' + cancelRate.toFixed(1) + '%</td>' +
        '</tr>' +
        '<tr>' +
        '<td>Produk Terjual (Net)</td>' +
        '<td class="info"><?php echo number_format($produkTerjual, 0, ",", "."); ?></td>' +
        '<td>-</td>' +
        '</tr>' +
        '<tr>' +
        '<td>Produk Dikembalikan</td>' +
        '<td class="warning"><?php echo number_format($produkDikembalikan, 0, ",", "."); ?></td>' +
        '<td>-</td>' +
        '</tr>' +
        '<tr>' +
        '<td>Rata-rata Pesanan</td>' +
        '<td class="info">Rp <?php echo number_format($avgOrderValue, 0, ",", "."); ?></td>' +
        '<td>-</td>' +
        '</tr>' +
        '</table>' +
        '<script>window.print();<\/script>' +
        '</body>' +
        '</html>';
    
    printWindow.document.write(htmlContent);
    printWindow.document.close();
}

// Export to CSV function - FIXED
function exportToCSV() {
    var totalAll = <?php echo $totalTransaksi + $transaksiDibatalkan; ?>;
    var successRate = totalAll > 0 ? (<?php echo $totalTransaksi; ?> / totalAll) * 100 : 0;
    var cancelRate = totalAll > 0 ? (<?php echo $transaksiDibatalkan; ?> / totalAll) * 100 : 0;
    
    var csv = 'Metrik,Nilai,Persentase,Keterangan\n';
    
    csv += 'Total Pendapatan,Rp <?php echo number_format($totalPendapatan, 0, ",", "."); ?>,,\n';
    csv += 'Transaksi Sukses,<?php echo number_format($totalTransaksi, 0, ",", "."); ?>,' + successRate.toFixed(1) + '%,Pesanan berhasil\n';
    csv += 'Transaksi Dibatalkan,<?php echo number_format($transaksiDibatalkan, 0, ",", "."); ?>,' + cancelRate.toFixed(1) + '%,Pesanan batal\n';
    csv += 'Produk Terjual (Net),<?php echo number_format($produkTerjual, 0, ",", "."); ?>,,Setelah pengembalian\n';
    csv += 'Produk Dikembalikan,<?php echo number_format($produkDikembalikan, 0, ",", "."); ?>,,Dari transaksi batal\n';
    csv += 'Rata-rata Pesanan,Rp <?php echo number_format($avgOrderValue, 0, ",", "."); ?>,,Per transaksi\n';
    csv += 'Pelanggan Aktif,<?php echo number_format($totalPelanggan, 0, ",", "."); ?>,,Sudah bertransaksi\n';
    
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement('a');
    var url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', 'laporan_penjualan_<?php echo date("Y-m-d"); ?>.csv');
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    
    showNotification('Laporan berhasil diexport ke CSV!', 'success');
}

// Placeholder functions for PDF and Excel export
function exportToPDF() {
    showNotification('Fitur export PDF akan segera tersedia!', 'success');
}

function exportToExcel() {
    showNotification('Fitur export Excel akan segera tersedia!', 'success');
}

// Notification system
function showNotification(message, type) {
    type = type || 'success';
    var notification = document.createElement('div');
    notification.className = 'notification';
    notification.style.cssText = 
        'position: fixed;' +
        'top: 20px;' +
        'right: 20px;' +
        'background: ' + (type === 'success' ? '#4caf50' : '#f44336') + ';' +
        'color: white;' +
        'padding: 15px 25px;' +
        'border-radius: 10px;' +
        'box-shadow: 0 5px 15px rgba(0,0,0,0.2);' +
        'z-index: 1000;' +
        'animation: slideIn 0.3s ease;' +
        'display: flex;' +
        'align-items: center;' +
        'gap: 10px;' +
        'font-weight: 600;';
    
    var icon = type === 'success' ? 'check-circle' : 'exclamation-circle';
    notification.innerHTML = '<i class="fas fa-' + icon + '"></i>' + message;
    
    document.body.appendChild(notification);
    
    setTimeout(function() {
        notification.style.animation = 'slideOut 0.3s ease';
        setTimeout(function() {
            if (notification.parentNode) {
                document.body.removeChild(notification);
            }
        }, 300);
    }, 3000);
}

// Add animation to cards on load
document.addEventListener('DOMContentLoaded', function() {
    var cards = document.querySelectorAll('.stat-card, .report-card');
    cards.forEach(function(card, index) {
        card.style.animationDelay = (index * 0.1) + 's';
    });

    // Add CSS animations for notifications
    var style = document.createElement('style');
    style.textContent = 
        '@keyframes slideIn {' +
        'from { transform: translateX(100%); opacity: 0; }' +
        'to { transform: translateX(0); opacity: 1; }' +
        '}' +
        '@keyframes slideOut {' +
        'from { transform: translateX(0); opacity: 1; }' +
        'to { transform: translateX(100%); opacity: 0; }' +
        '}';
    document.head.appendChild(style);
});

// Mobile menu toggle
function toggleSidebar() {
    document.querySelector('.sidebar').classList.toggle('active');
}
</script>
</body>
</html>