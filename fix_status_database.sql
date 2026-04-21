-- ============================================
-- Script SQL untuk Verifikasi dan Perbaikan Status Pesanan
-- File: fix_status_database.sql
-- Tanggal: 17 Desember 2024
-- ============================================

-- 1. CEK STRUKTUR TABEL ORDERS
-- Pastikan kolom payment_status dan order_status ada
SHOW COLUMNS FROM orders LIKE '%status%';

-- 2. CEK DATA ORDERS YANG ADA
-- Lihat semua kombinasi status yang ada di database
SELECT 
    payment_status,
    order_status,
    COUNT(*) as jumlah
FROM orders
GROUP BY payment_status, order_status
ORDER BY jumlah DESC;

-- 3. CEK ORDERS YANG MUNGKIN BERMASALAH
-- Orders yang sudah dibayar tapi order_status masih pending
SELECT 
    id_order,
    order_number,
    payment_status,
    order_status,
    created_at,
    TIMESTAMPDIFF(HOUR, created_at, NOW()) as hours_since_created
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status = 'pending'
ORDER BY created_at DESC;

-- 4. PERBAIKAN OTOMATIS (OPSIONAL)
-- Jika ada orders yang sudah dibayar lebih dari 1 jam tapi masih pending,
-- ubah menjadi 'processing' agar bisa dilacak

-- HATI-HATI: Uncomment baris di bawah hanya jika Anda yakin ingin mengubah data!
-- UPDATE orders 
-- SET order_status = 'processing',
--     updated_at = NOW()
-- WHERE payment_status IN ('paid', 'settlement', 'capture')
--   AND order_status = 'pending'
--   AND TIMESTAMPDIFF(HOUR, created_at, NOW()) >= 1;

-- 5. VERIFIKASI SETELAH PERBAIKAN
-- Cek apakah masih ada orders yang bermasalah
SELECT 
    order_number,
    payment_status,
    order_status,
    CASE 
        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')
             AND order_status IN ('processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai')
        THEN '✅ Bisa Dilacak'
        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')
             AND order_status = 'pending'
        THEN '⚠️ Sudah Bayar tapi Belum Diproses'
        WHEN payment_status IN ('waiting_payment')
        THEN '⏳ Menunggu Pembayaran'
        WHEN payment_status IN ('expired')
        THEN '❌ Kadaluarsa'
        WHEN payment_status IN ('cancelled')
        THEN '❌ Dibatalkan'
        ELSE '❓ Status Tidak Dikenal'
    END as status_tracking,
    created_at
FROM orders
ORDER BY created_at DESC
LIMIT 20;

-- 6. STATISTIK STATUS
-- Lihat distribusi status untuk analisis
SELECT 
    CASE 
        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')
             AND order_status IN ('processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai')
        THEN 'Bisa Dilacak'
        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')
             AND order_status = 'pending'
        THEN 'Sudah Bayar - Belum Diproses'
        WHEN payment_status IN ('waiting_payment')
        THEN 'Menunggu Pembayaran'
        WHEN payment_status IN ('expired')
        THEN 'Kadaluarsa'
        WHEN payment_status IN ('cancelled')
        THEN 'Dibatalkan'
        ELSE 'Lainnya'
    END as kategori_status,
    COUNT(*) as jumlah,
    ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM orders), 2) as persentase
FROM orders
GROUP BY kategori_status
ORDER BY jumlah DESC;

-- 7. CEK ORDERS TERBARU (10 TERAKHIR)
-- Untuk debugging dan verifikasi
SELECT 
    id_order,
    order_number,
    full_name,
    payment_status,
    order_status,
    total_price,
    created_at,
    CASE 
        WHEN payment_status IN ('paid', 'settlement', 'capture', 'completed')
             AND order_status IN ('processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai')
        THEN 'YES'
        ELSE 'NO'
    END as can_track
FROM orders
ORDER BY created_at DESC
LIMIT 10;

-- 8. CEK APAKAH ADA KOLOM 'status_pesanan' (YANG SALAH)
-- Kolom ini TIDAK SEHARUSNYA ADA
SELECT COUNT(*) as kolom_status_pesanan_exists
FROM information_schema.COLUMNS 
WHERE TABLE_SCHEMA = 'marketplace_db' 
  AND TABLE_NAME = 'orders' 
  AND COLUMN_NAME = 'status_pesanan';

-- Jika hasil query di atas adalah 1, berarti ada kolom yang salah
-- Kolom yang benar adalah: payment_status dan order_status

-- ============================================
-- CATATAN PENTING:
-- ============================================
-- 1. Jangan jalankan UPDATE tanpa backup database terlebih dahulu
-- 2. Verifikasi hasil query SELECT sebelum menjalankan UPDATE
-- 3. Kolom yang benar: payment_status dan order_status (BUKAN status_pesanan)
-- 4. Tombol "Lacak Pesanan" hanya muncul jika:
--    - payment_status IN ('paid', 'settlement', 'capture', 'completed')
--    - DAN order_status IN ('processing', 'diproses', 'shipped', 'dikirim', 'delivered', 'completed', 'selesai')
-- ============================================
