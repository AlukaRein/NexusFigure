-- ============================================
-- Query Verifikasi Perbaikan Status Pesanan
-- File: verify_status_fix.sql
-- Tanggal: 17 Desember 2024
-- ============================================

-- 1. CEK ORDERS TERBARU (10 TERAKHIR)
-- Pastikan setelah bayar, order_status tetap 'pending' bukan 'completed'
SELECT 
    id_order,
    order_number,
    full_name,
    payment_status,
    order_status,
    total_price,
    created_at,
    updated_at,
    CASE 
        WHEN payment_status = 'paid' AND order_status = 'pending' 
        THEN '✅ BENAR: Sudah bayar, menunggu admin proses'
        
        WHEN payment_status = 'paid' AND order_status = 'completed' 
        THEN '❌ SALAH: Langsung completed tanpa proses admin'
        
        WHEN payment_status = 'paid' AND order_status IN ('processing', 'shipped', 'delivered')
        THEN '✅ BENAR: Sudah diproses admin'
        
        WHEN payment_status = 'waiting_payment' AND order_status = 'pending'
        THEN '⏳ Menunggu pembayaran'
        
        ELSE '❓ Status tidak dikenal'
    END as status_check
FROM orders
ORDER BY created_at DESC
LIMIT 10;

-- 2. CEK ORDERS YANG BERMASALAH
-- Orders yang payment_status = paid tapi order_status = completed
-- (Seharusnya tidak ada jika sudah diperbaiki)
SELECT 
    id_order,
    order_number,
    full_name,
    payment_status,
    order_status,
    created_at,
    updated_at,
    TIMESTAMPDIFF(MINUTE, created_at, updated_at) as minutes_to_complete
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status = 'completed'
  AND TIMESTAMPDIFF(MINUTE, created_at, updated_at) < 5
ORDER BY created_at DESC;

-- Jika query di atas mengembalikan hasil, berarti masih ada bug!
-- Order tidak mungkin langsung completed dalam < 5 menit setelah dibuat

-- 3. STATISTIK STATUS PESANAN
SELECT 
    payment_status,
    order_status,
    COUNT(*) as jumlah,
    ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM orders), 2) as persentase
FROM orders
GROUP BY payment_status, order_status
ORDER BY jumlah DESC;

-- 4. CEK ORDERS YANG SUDAH DIBAYAR TAPI MASIH PENDING
-- Ini adalah kondisi yang BENAR setelah perbaikan
SELECT 
    id_order,
    order_number,
    full_name,
    payment_status,
    order_status,
    created_at,
    TIMESTAMPDIFF(HOUR, created_at, NOW()) as hours_since_created,
    '✅ Status BENAR: Menunggu admin proses' as note
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status = 'pending'
ORDER BY created_at DESC;

-- 5. CEK ORDERS YANG SUDAH DIPROSES ADMIN
-- order_status = processing/shipped/delivered/completed
SELECT 
    id_order,
    order_number,
    full_name,
    payment_status,
    order_status,
    created_at,
    updated_at,
    TIMESTAMPDIFF(MINUTE, created_at, updated_at) as processing_time_minutes,
    CASE 
        WHEN order_status = 'processing' THEN '📦 Sedang Dikemas'
        WHEN order_status = 'shipped' THEN '🚚 Sedang Dikirim'
        WHEN order_status = 'delivered' THEN '✅ Sudah Sampai'
        WHEN order_status = 'completed' THEN '🎉 Selesai'
        ELSE order_status
    END as status_display
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status IN ('processing', 'shipped', 'delivered', 'completed')
ORDER BY created_at DESC;

-- 6. VERIFIKASI TOMBOL "LACAK PESANAN"
-- Tombol hanya muncul jika payment_status = paid DAN order_status bukan pending
SELECT 
    id_order,
    order_number,
    payment_status,
    order_status,
    CASE 
        WHEN payment_status IN ('paid', 'settlement', 'capture')
             AND order_status IN ('processing', 'shipped', 'delivered', 'completed')
        THEN '✅ Tombol "Lacak Pesanan" MUNCUL'
        
        WHEN payment_status IN ('paid', 'settlement', 'capture')
             AND order_status = 'pending'
        THEN '⏳ Tombol "Lacak Pesanan" BELUM MUNCUL (menunggu admin)'
        
        WHEN payment_status = 'waiting_payment'
        THEN '💳 Tombol "Bayar Sekarang" MUNCUL'
        
        ELSE '❌ Tidak ada tombol'
    END as button_status,
    created_at
FROM orders
ORDER BY created_at DESC
LIMIT 20;

-- 7. CEK PERUBAHAN STATUS (AUDIT TRAIL)
-- Jika ada kolom history atau log, cek di sini
-- Untuk sementara, kita bisa lihat dari created_at vs updated_at
SELECT 
    id_order,
    order_number,
    payment_status,
    order_status,
    created_at,
    updated_at,
    TIMESTAMPDIFF(SECOND, created_at, updated_at) as seconds_diff,
    CASE 
        WHEN TIMESTAMPDIFF(SECOND, created_at, updated_at) < 10 
             AND order_status = 'completed'
        THEN '❌ SUSPICIOUS: Langsung completed dalam < 10 detik'
        
        WHEN TIMESTAMPDIFF(SECOND, created_at, updated_at) < 10 
             AND payment_status = 'paid' AND order_status = 'pending'
        THEN '✅ NORMAL: Pembayaran berhasil, menunggu proses'
        
        WHEN TIMESTAMPDIFF(MINUTE, created_at, updated_at) > 10
             AND order_status IN ('processing', 'shipped', 'delivered', 'completed')
        THEN '✅ NORMAL: Diproses admin setelah beberapa waktu'
        
        ELSE 'OK'
    END as audit_check
FROM orders
WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
ORDER BY created_at DESC;

-- 8. PERBAIKAN MANUAL (JIKA DIPERLUKAN)
-- Jika masih ada orders yang salah (completed padahal baru bayar),
-- ubah kembali ke pending agar admin bisa proses

-- HATI-HATI: Uncomment hanya jika yakin!
-- UPDATE orders 
-- SET order_status = 'pending',
--     updated_at = NOW()
-- WHERE payment_status IN ('paid', 'settlement', 'capture')
--   AND order_status = 'completed'
--   AND TIMESTAMPDIFF(MINUTE, created_at, updated_at) < 5;

-- 9. CEK ORDERS HARI INI
SELECT 
    DATE_FORMAT(created_at, '%H:%i') as waktu,
    order_number,
    payment_status,
    order_status,
    CASE 
        WHEN payment_status = 'paid' AND order_status = 'pending' 
        THEN '✅ BENAR'
        WHEN payment_status = 'paid' AND order_status = 'completed' 
        THEN '❌ BUG MASIH ADA'
        ELSE 'OK'
    END as check_status
FROM orders
WHERE DATE(created_at) = CURDATE()
ORDER BY created_at DESC;

-- 10. SUMMARY REPORT
SELECT 
    '=== SUMMARY REPORT ===' as report_section,
    '' as detail
UNION ALL
SELECT 
    'Total Orders', 
    CAST(COUNT(*) AS CHAR)
FROM orders
UNION ALL
SELECT 
    'Orders Menunggu Pembayaran',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE payment_status = 'waiting_payment'
UNION ALL
SELECT 
    'Orders Sudah Bayar (Pending)',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status = 'pending'
UNION ALL
SELECT 
    'Orders Sedang Diproses',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE order_status = 'processing'
UNION ALL
SELECT 
    'Orders Sedang Dikirim',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE order_status = 'shipped'
UNION ALL
SELECT 
    'Orders Selesai',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE order_status = 'completed'
UNION ALL
SELECT 
    '❌ BUG: Orders Langsung Completed',
    CAST(COUNT(*) AS CHAR)
FROM orders
WHERE payment_status IN ('paid', 'settlement', 'capture')
  AND order_status = 'completed'
  AND TIMESTAMPDIFF(MINUTE, created_at, updated_at) < 5;

-- ============================================
-- CATATAN:
-- ============================================
-- 1. Setelah perbaikan, seharusnya tidak ada orders yang langsung completed
-- 2. Orders yang sudah bayar akan memiliki:
--    - payment_status: paid
--    - order_status: pending (menunggu admin)
-- 3. Admin harus manual update order_status ke processing/shipped/delivered/completed
-- 4. Tombol "Lacak Pesanan" hanya muncul jika order_status bukan pending
-- ============================================
