# 🔍 Panduan Debug Order Status

**File:** `debug_order_status.php`  
**Tanggal:** 17 Desember 2025  
**Tujuan:** Menganalisis dan memperbaiki masalah status order

---

## 📋 Cara Menggunakan

### 1. Akses Debug Tool

Buka di browser:
```
http://localhost/NexusFigure/debug_order_status.php
```

### 2. Fitur yang Tersedia

#### A. Overview Statistik
- Total semua order
- Order waiting payment (belum dibayar)
- Order paid (sudah dibayar)
- Order dengan status pending
- Order completed

#### B. Deteksi Masalah Otomatis
Tool akan otomatis mendeteksi:
- ✅ Order paid tapi status pending (NORMAL)
- ⚠️ Order belum dibayar (waiting_payment)
- ❌ Inkonsistensi status (BUG)

#### C. Detail Semua Order
Menampilkan 20 order terbaru dengan:
- Order number
- Customer info
- Payment status
- Order status
- Total harga
- Tanggal dibuat

#### D. Query Kelola Pesanan
Menampilkan query yang digunakan di kelola-pesanan dan hasilnya

#### E. Alur Status yang Benar
Penjelasan lengkap alur status order dari checkout sampai selesai

#### F. Tools Perbaikan
- Perbaiki inkonsistensi status
- Simulasi pembayaran (untuk testing)

---

## 🎯 Memahami Status Order

### Status yang NORMAL:

#### 1. Order Baru (Belum Dibayar)
```
payment_status: 'waiting_payment'
order_status: 'pending'
```
**Status:** ❌ TIDAK muncul di kelola-pesanan  
**Action:** Tunggu customer bayar

#### 2. Order Sudah Dibayar (Baru Masuk)
```
payment_status: 'paid'
order_status: 'pending'
```
**Status:** ✅ MUNCUL di kelola-pesanan  
**Action:** Admin perlu proses order ini

#### 3. Order Sedang Diproses
```
payment_status: 'paid'
order_status: 'processing'
```
**Status:** ✅ MUNCUL di kelola-pesanan  
**Action:** Admin sedang mengemas

#### 4. Order Sudah Dikirim
```
payment_status: 'paid'
order_status: 'shipped'
```
**Status:** ✅ MUNCUL di kelola-pesanan  
**Action:** Dalam pengiriman

#### 5. Order Selesai
```
payment_status: 'paid'
order_status: 'delivered'
```
**Status:** ✅ MUNCUL di kelola-pesanan  
**Action:** Order selesai

---

### Status yang TIDAK NORMAL (BUG):

#### ❌ Order Completed tapi Belum Dibayar
```
payment_status: 'waiting_payment'
order_status: 'completed'
```
**Status:** BUG! Ini tidak boleh terjadi  
**Action:** Gunakan tool "Perbaiki Inkonsistensi"

---

## 🔧 Menggunakan Tools Perbaikan

### 1. Perbaiki Inkonsistensi Status

Jika ada order dengan status completed/delivered tapi payment_status bukan 'paid':

1. Scroll ke bagian "Tools Perbaikan"
2. Klik tombol "Perbaiki Inkonsistensi"
3. Konfirmasi action
4. Tool akan otomatis mengupdate payment_status menjadi 'paid'

**Query yang Dijalankan:**
```sql
UPDATE orders 
SET payment_status = 'paid' 
WHERE order_status IN ('completed', 'delivered') 
AND payment_status != 'paid'
```

### 2. Simulasi Pembayaran (Testing)

Untuk testing, Anda bisa mensimulasikan pembayaran:

1. Scroll ke bagian "Simulasi Pembayaran"
2. Pilih order yang ingin disimulasikan
3. Klik tombol "Simulasi Bayar"
4. Order akan berubah menjadi:
   - payment_status: 'paid'
   - order_status: 'pending'
5. Order akan muncul di kelola-pesanan

**Query yang Dijalankan:**
```sql
UPDATE orders 
SET payment_status = 'paid', 
    order_status = 'pending',
    updated_at = NOW() 
WHERE id_order = ?
```

---

## 📊 Interpretasi Hasil

### Statistik Normal:

```
Total Orders: 10
Waiting Payment: 3  ← Order belum dibayar (normal)
Paid: 7             ← Order sudah dibayar
Status Pending: 2   ← Order baru masuk, belum diproses (normal)
Completed: 5        ← Order selesai
```

### Statistik Bermasalah:

```
Total Orders: 10
Waiting Payment: 0
Paid: 5
Status Pending: 0
Completed: 5

⚠️ Masalah: Ada 5 order completed tapi hanya 5 paid
→ Kemungkinan ada inkonsistensi
```

---

## 🎯 Troubleshooting

### Masalah 1: Order Tidak Muncul di Kelola Pesanan

**Gejala:** Order sudah dibayar tapi tidak muncul di kelola-pesanan

**Penyebab:**
- payment_status masih 'waiting_payment'
- Midtrans webhook belum dipanggil

**Solusi:**
1. Cek di debug tool bagian "Detail Semua Order"
2. Lihat payment_status order tersebut
3. Jika masih 'waiting_payment', gunakan "Simulasi Pembayaran"
4. Atau tunggu Midtrans webhook dipanggil

### Masalah 2: Order Muncul dengan Status Pending

**Gejala:** Order muncul di kelola-pesanan dengan status "Pending"

**Penyebab:** Ini NORMAL! Order baru masuk dan belum diproses admin

**Solusi:**
1. Buka kelola-pesanan
2. Ubah status order dari "Pending" ke "Processing"
3. Lanjutkan ke "Shipped" dan "Delivered"

### Masalah 3: Inkonsistensi Status

**Gejala:** Order completed tapi payment_status bukan 'paid'

**Penyebab:** Bug atau update manual yang salah

**Solusi:**
1. Gunakan tool "Perbaiki Inkonsistensi"
2. Tool akan otomatis memperbaiki semua order yang bermasalah

---

## 📝 Catatan Penting

### DO's ✅
- Gunakan debug tool untuk monitoring status order
- Gunakan "Simulasi Pembayaran" untuk testing
- Perbaiki inkonsistensi jika ditemukan
- Biarkan order dengan status 'paid' + 'pending' (ini normal)

### DON'Ts ❌
- Jangan ubah payment_status secara manual di database
- Jangan ubah order_status langsung ke 'completed' tanpa melalui 'processing'
- Jangan hapus order yang sudah dibayar
- Jangan panik jika ada order 'paid' + 'pending' (ini normal!)

---

## 🔗 File Terkait

1. **admin/kelola-pesanan.php** - Halaman kelola pesanan
2. **API/midtrans_webhook.php** - Handler pembayaran Midtrans
3. **API/create_order.php** - Pembuatan order baru
4. **PERBAIKAN_KELOLA_PESANAN.md** - Dokumentasi perbaikan

---

## 🎉 Kesimpulan

Debug tool ini membantu Anda:
- ✅ Memahami status order dengan jelas
- ✅ Mendeteksi masalah secara otomatis
- ✅ Memperbaiki inkonsistensi dengan mudah
- ✅ Testing pembayaran tanpa Midtrans
- ✅ Monitoring order secara real-time

**Gunakan tool ini secara berkala untuk memastikan semua order dalam kondisi normal!**

---

**Created:** 17 Desember 2025  
**Version:** 1.0  
**Status:** ✅ Ready to Use
