<?php
// Simple DB helper utilities for schema checks and common column discovery
function table_exists($conn, $table) {
    $t = $conn->real_escape_string($table);
    $q = "SELECT COUNT(*) as c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='" . $t . "'";
    $r = $conn->query($q);
    if ($r) {
        $row = $r->fetch_assoc();
        return (int)$row['c'] > 0;
    }
    return false;
}

function column_exists($conn, $table, $column) {
    $t = $conn->real_escape_string($table);
    $c = $conn->real_escape_string($column);
    $q = "SELECT COUNT(*) as c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='" . $t . "' AND COLUMN_NAME='" . $c . "'";
    $r = $conn->query($q);
    if ($r) {
        $row = $r->fetch_assoc();
        return (int)$row['c'] > 0;
    }
    return false;
}

function find_status_column($conn, $table) {
    $candidates = ['status_pembayaran', 'status', 'payment_status', 'status_order', 'order_status'];
    foreach ($candidates as $c) {
        if (column_exists($conn, $table, $c)) return $c;
    }
    return false;
}

function find_date_column($conn, $table) {
    $candidates = ['tanggal_transaksi', 'order_date', 'created_at', 'tanggal', 'date_created', 'order_created_at', 'tanggal_pesanan'];
    foreach ($candidates as $c) {
        if (column_exists($conn, $table, $c)) return $c;
    }
    return false;
}

function find_total_column($conn, $table) {
    $candidates = ['total_harga', 'total_price', 'total_amount', 'total'];
    foreach ($candidates as $c) {
        if (column_exists($conn, $table, $c)) return $c;
    }
    return false;
}

function find_user_id_column($conn, $table) {
    $candidates = ['id_account','account_id','user_id','id_user','id'];
    foreach ($candidates as $c) {
        if (column_exists($conn, $table, $c)) return $c;
    }
    return false;
}

function find_quantity_column($conn, $table) {
    $candidates = ['jumlah','quantity','qty','jumlah_barang','qty_item','jumlah_produk','jumlah_terjual'];
    foreach ($candidates as $c) {
        if (column_exists($conn, $table, $c)) return $c;
    }
    return false;
}
