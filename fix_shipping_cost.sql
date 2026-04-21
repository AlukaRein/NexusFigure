-- ============================================
-- Script SQL untuk Memperbaiki Shipping Cost
-- File: fix_shipping_cost.sql
-- Tanggal: 17 Desember 2024
-- ============================================

-- 1. CEK ORDERS YANG SHIPPING_COST = 0
SELECT 
    order_number,
    payment_status,
    order_status,
    total_price,
    shipping_cost,
    created_at
FROM orders
WHERE shipping_cost = 0
ORDER BY created_at DESC;

-- 2. UPDATE SHIPPING_COST UNTUK ORDERS YANG BELUM ADA
-- Asumsi: Ongkos kirim standar adalah Rp 8.000
-- HATI-HATI: Uncomment hanya jika yakin!

-- UPDATE orders 
-- SET shipping_cost = 8000
-- WHERE shipping_cost = 0 
--   AND total_price > 0;

-- 3. CEK PAYMENT_STATUS YANG MASIH 'success'
SELECT 
    order_number,
    payment_status,
    order_status,
    created_at
FROM orders
WHERE payment_status = 'success';

-- 4. UPDATE PAYMENT_STATUS DARI 'success' KE 'paid'
UPDATE orders 
SET payment_status = 'paid'
WHERE payment_status = 'success';

-- 5. VERIFIKASI SETELAH UPDATE
SELECT 
    order_number,
    payment_status,
    order_status,
    total_price,
    shipping_cost,
    created_at
FROM orders
ORDER BY created_at DESC
LIMIT 10;

-- 6. CEK STRUKTUR KOLOM ORDERS
SHOW COLUMNS FROM orders LIKE '%status%';
SHOW COLUMNS FROM orders LIKE '%shipping%';

-- ============================================
-- CATATAN:
-- ============================================
-- 1. payment_status yang benar: paid, waiting_payment, expired, cancelled
-- 2. BUKAN 'success' (ini sudah diubah ke 'paid')
-- 3. shipping_cost harus diisi saat checkout
-- 4. Jika shipping_cost = 0, berarti ada bug di process_order.php
-- ============================================
