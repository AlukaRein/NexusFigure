# Fitur Rating & Status Pesanan - Nexus Figura Shop

## Overview
Fitur ini menambahkan kemampuan untuk memberikan rating produk dan melihat status pesanan secara detail tanpa mengganti atau menghilangkan kode yang sudah ada.

## Fitur yang Ditambahkan

### 1. Rating Produk

#### A. Database
- **Tabel baru**: `ratings`
  - `id_rating` (Primary Key)
  - `id_account` (Foreign Key ke account)
  - `id_produk` (Foreign Key ke produk)
  - `id_order` (Foreign Key ke orders)
  - `rating` (1-5 bintang)
  - `review` (Text, opsional)
  - `created_at`, `updated_at`
  - Unique constraint: satu rating per produk per order per user

#### B. API Endpoints
- **`/API/add_rating.php`**: Menambahkan rating baru
  - Method: POST
  - Parameters: order_id, product_id, rating (1-5), review (opsional)
  - Validasi: user harus login, order harus selesai (delivered), belum pernah rating produk tersebut

- **`/API/get_product_ratings.php`**: Mengambil rating produk
  - Method: GET
  - Parameters: product_id
  - Response: statistik rating, distribusi bintang, daftar review

#### C. Fitur di Purchase History
- Tombol "Rating" muncul untuk produk di pesanan yang sudah selesai
- Modal rating dengan bintang interaktif dan textarea untuk review
- Tampilan rating yang sudah diberikan (read-only)
- Rating ditampilkan per produk dalam setiap pesanan

### 2. Status Pesanan Detail

#### A. Halaman Status Pesanan (`/pages/order-status.php`)
- Timeline visual status pesanan (Menunggu → Diproses → Dikirim → Selesai)
- Detail lengkap pesanan (produk, harga, alamat, dll)
- Progress bar berdasarkan status
- Informasi pembayaran dan pengiriman
- Tombol aksi sesuai status (bayar, batal, rating, pesan lagi)

#### B. API Status Pesanan (`/API/get_order_status.php`)
- Mengambil detail lengkap pesanan berdasarkan ID
- Informasi produk dalam pesanan
- Status pembayaran dan pengiriman
- Riwayat perubahan status
- Validasi kepemilikan pesanan

#### C. Integrasi di Purchase History
- Tombol "Lihat Status" di setiap pesanan
- Link langsung ke halaman detail status
- Konsisten di semua kategori pesanan (aktif, expired, cancelled)

### 3. Rating Component untuk Marketplace

#### A. JavaScript Component (`/Javascript/rating-component.js`)
- Class `ProductRating` untuk menampilkan rating lengkap
- Function `renderSimpleRating()` untuk rating sederhana di product card
- Auto-styling dengan CSS yang responsive
- Async loading rating data

#### B. Fitur Rating Component
- Tampilan rata-rata rating dengan bintang
- Distribusi rating (bar chart 1-5 bintang)
- Daftar review pelanggan dengan nama dan tanggal
- Responsive design untuk mobile

### 4. Admin Reviews Management

#### A. Halaman Admin Reviews (`/admin/reviews.php`)
- Statistik rating (total, rata-rata, 5 bintang, review minggu ini)
- Daftar semua review dengan filter berdasarkan rating
- Informasi produk, pelanggan, dan order number
- Tampilan rating dengan bintang visual

#### B. Fitur Admin
- Filter review berdasarkan jumlah bintang
- Pencarian dan sorting review
- Detail lengkap setiap review
- Statistik dashboard rating

## Implementasi Teknis

### 1. Tidak Mengganti Kode Existing
- Semua fitur ditambahkan sebagai file baru atau modifikasi minimal
- Database schema ditambahkan dengan `CREATE TABLE IF NOT EXISTS`
- CSS dan JavaScript ditambahkan tanpa mengganti yang ada
- API endpoints baru tanpa mengubah yang lama

### 2. Keamanan
- Validasi user login untuk semua operasi rating
- Validasi kepemilikan pesanan
- Sanitasi input untuk mencegah XSS
- Prepared statements untuk mencegah SQL injection
- Rate limiting per user per produk per order

### 3. User Experience
- Modal interaktif untuk rating dengan bintang klik
- Loading states dan error handling
- Responsive design untuk mobile
- Feedback visual untuk aksi user
- Konsistensi dengan design existing

### 4. Performance
- Lazy loading rating data
- Caching rating statistics
- Optimized database queries dengan proper indexing
- Minimal JavaScript footprint

## Cara Penggunaan

### 1. Memberikan Rating (Customer)
1. Buka "Riwayat Pembelian"
2. Cari pesanan yang sudah selesai (status "Selesai")
3. Klik tombol "Rating" pada produk yang ingin dirating
4. Pilih jumlah bintang (1-5)
5. Tulis review (opsional)
6. Klik "Kirim Rating"

### 2. Melihat Status Pesanan (Customer)
1. Buka "Riwayat Pembelian"
2. Klik tombol "Lihat Status" pada pesanan yang diinginkan
3. Lihat timeline dan detail lengkap pesanan
4. Gunakan tombol aksi sesuai status (bayar, rating, dll)

### 3. Mengelola Reviews (Admin)
1. Login sebagai admin
2. Buka menu "Reviews & Rating"
3. Lihat statistik dan daftar semua review
4. Filter berdasarkan jumlah bintang
5. Monitor feedback pelanggan

### 4. Menampilkan Rating di Marketplace
```javascript
// Untuk rating lengkap
const rating = new ProductRating(productId, 'rating-container');

// Untuk rating sederhana di product card
document.getElementById('simple-rating').innerHTML = 
    renderSimpleRating(avgRating, totalReviews);
```

## File yang Ditambahkan/Dimodifikasi

### File Baru:
- `/API/add_rating.php` - API untuk menambah rating
- `/API/get_order_status.php` - API untuk status pesanan
- `/API/get_product_ratings.php` - API untuk rating produk
- `/pages/order-status.php` - Halaman detail status pesanan
- `/Javascript/rating-component.js` - Component rating untuk marketplace

### File yang Dimodifikasi:
- `/pages/purchase-history.php` - Tambah fitur rating dan tombol lihat status
- `/admin/reviews.php` - Perbaikan query dan error handling

### Database:
- Tabel `ratings` (dibuat otomatis jika belum ada)

## Kompatibilitas
- Compatible dengan semua browser modern
- Responsive untuk mobile dan desktop
- Tidak mempengaruhi fitur existing
- Backward compatible dengan data lama

## Testing
- Test rating untuk pesanan yang sudah selesai
- Test validasi (tidak bisa rating pesanan belum selesai)
- Test tampilan rating di berbagai device
- Test admin panel untuk melihat semua rating
- Test API endpoints dengan berbagai skenario

## Future Enhancements
- Notifikasi email untuk review baru
- Rating reply dari admin/penjual
- Rating photos/images
- Rating analytics dan insights
- Integration dengan sistem rekomendasi produk