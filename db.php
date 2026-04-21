<?php
// db.php
function get_db_connection() {
    $host = 'localhost';  // Ganti dari '127.0.0.1' ke 'localhost'
    $username = 'root';
    $password = '';  // Default XAMPP password kosong
    $database = 'marketplace_db';
    
    // Coba dengan parameter yang berbeda
    $conn = @new mysqli($host, $username, $password, $database);
    
    if ($conn->connect_error) {
        // Coba koneksi tanpa database dulu, lalu pilih database
        $conn = @new mysqli($host, $username, $password);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        
        // Pilih database
        if (!$conn->select_db($database)) {
            // Database tidak ada, coba buat
            $sql = "CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci";
            if ($conn->query($sql) === TRUE) {
                $conn->select_db($database);
            } else {
                die("Failed to create database: " . $conn->error);
            }
        }
    }
    
    // Set charset
    $conn->set_charset("utf8mb4");
    
    return $conn;
}
?>