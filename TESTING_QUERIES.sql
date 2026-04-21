-- ========================================
-- TESTING & DEBUGGING QUERIES
-- For Order Items Display Issue Fix
-- ========================================

-- 1. Check if order_items table exists and see its structure
-- ========================================
SHOW TABLES LIKE 'order_items';
DESCRIBE order_items;
SHOW COLUMNS FROM order_items;

-- 2. Check the foreign key column name
-- ========================================
-- Check if it's 'id_order' or 'order_id' or something else
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'order_items' 
AND (COLUMN_NAME LIKE '%order%' OR COLUMN_NAME LIKE '%id%');

-- 3. Verify orders table structure
-- ========================================
DESCRIBE orders;
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'orders';

-- 4. Check if there are actually items in order_items
-- ========================================
SELECT COUNT(*) as total_items FROM order_items;
SELECT * FROM order_items LIMIT 10;

-- 5. Test the JOIN query (what order_success.php does)
-- ========================================
-- Try with id_order FK
SELECT 
    oi.*,
    p.nama_produk as product_name,
    p.gambar,
    p.harga as harga_produk,
    p.deskripsi
FROM order_items oi
LEFT JOIN produk p ON oi.id_produk = p.id_produk
WHERE oi.id_order = 1  -- Replace 1 with actual order ID
LIMIT 10;

-- If above returns nothing, try with order_id FK
SELECT 
    oi.*,
    p.nama_produk as product_name,
    p.gambar,
    p.harga as harga_produk,
    p.deskripsi
FROM order_items oi
LEFT JOIN produk p ON oi.id_produk = p.id_produk
WHERE oi.order_id = 1  -- Replace 1 with actual order ID
LIMIT 10;

-- 6. Check a specific order with all its details
-- ========================================
-- First, find an order
SELECT id_order, order_number, total_price, id_produk FROM orders ORDER BY id_order DESC LIMIT 5;

-- Then check if it has items in order_items
SELECT oi.* FROM order_items oi WHERE oi.id_order = 123;  -- Replace 123 with order ID

-- 7. Check if product images exist
-- ========================================
SELECT id_produk, nama_produk, gambar FROM produk WHERE id_produk IN (
    SELECT id_produk FROM order_items LIMIT 10
);

-- 8. Full order with items for testing (replace 1 with actual order ID)
-- ========================================
SELECT 
    o.id_order,
    o.order_number,
    o.total_price,
    COUNT(oi.id_order) as item_count,
    GROUP_CONCAT(p.nama_produk SEPARATOR ', ') as product_names
FROM orders o
LEFT JOIN order_items oi ON o.id_order = oi.id_order
LEFT JOIN produk p ON oi.id_produk = p.id_produk
WHERE o.id_order = 1  -- Replace 1 with actual order ID
GROUP BY o.id_order;

-- 9. Check for orders with items (for testing)
-- ========================================
SELECT 
    o.id_order,
    o.order_number,
    COUNT(oi.id_order) as total_items
FROM orders o
LEFT JOIN order_items oi ON o.id_order = oi.id_order
WHERE o.order_status NOT IN ('cancelled', 'dibatalkan')
GROUP BY o.id_order
HAVING total_items > 0
ORDER BY o.id_order DESC
LIMIT 5;

-- 10. Debug: Check if both FK column names exist
-- ========================================
-- This will show which FK columns exist
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'order_items' 
AND TABLE_SCHEMA = DATABASE();

-- 11. Verify product table structure for images
-- ========================================
SELECT id_produk, nama_produk, gambar FROM produk LIMIT 5;

-- 12. Sample data for testing - get a complete order with all items
-- ========================================
SELECT 
    o.*,
    oi.id_cart as id_order_item,
    oi.id_produk,
    oi.quantity,
    oi.price,
    oi.subtotal,
    p.nama_produk,
    p.gambar,
    p.harga as product_price
FROM orders o
LEFT JOIN order_items oi ON o.id_order = oi.id_order
LEFT JOIN produk p ON oi.id_produk = p.id_produk
WHERE o.id_order = (SELECT id_order FROM orders ORDER BY id_order DESC LIMIT 1)
ORDER BY oi.id_produk;

-- ========================================
-- COLUMN NAME DISCOVERY SCRIPT
-- Run this to find exact column names
-- ========================================
SELECT 
    'order_items' as table_name,
    COLUMN_NAME,
    COLUMN_TYPE,
    IS_NULLABLE,
    COLUMN_KEY
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'order_items' 
AND TABLE_SCHEMA = DATABASE()
ORDER BY ORDINAL_POSITION;

SELECT 
    'orders' as table_name,
    COLUMN_NAME,
    COLUMN_TYPE,
    IS_NULLABLE,
    COLUMN_KEY
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_NAME = 'orders' 
AND TABLE_SCHEMA = DATABASE()
ORDER BY ORDINAL_POSITION;
