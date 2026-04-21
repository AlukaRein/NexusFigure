# 📊 Data Flow Diagram - Nexus Figure Shop

## System Overview
E-commerce platform untuk penjualan action figure dengan fitur lengkap: autentikasi, katalog produk, pemesanan, pembayaran, tracking, dan dashboard admin.

---

## 🔐 1. Authentication & Profile Management

### Entities
- **Customer** (Pembeli)
- **Admin/Seller** (Penjual)
- **Database** (account table)

### Data Flow

```
┌─────────────┐
│  Customer   │
└──────┬──────┘
       │
       │ 1.1 Register (username, email, password, full_name)
       ▼
┌──────────────────┐
│  Account/        │
│  register.php    │
└────────┬─────────┘
         │
         │ 1.2 Validate & Hash Password
         ▼
    ┌─────────┐
    │Database │ ◄─── INSERT INTO account
    │(account)│
    └─────────┘
         │
         │ 1.3 Return Success/Error
         ▼
┌──────────────────┐
│  Account/        │
│  login.php       │
└────────┬─────────┘
         │
         │ 1.4 Login (username, password)
         ▼
    ┌─────────┐
    │Database │ ◄─── SELECT FROM account WHERE username
    │(account)│
    └─────────┘
         │
         │ 1.5 Verify Password & Create Session
         ▼
┌──────────────────┐
│  $_SESSION       │
│  - user_id       │
│  - username      │
│  - role          │
│  - is_logged_in  │
└──────────────────┘
         │
         │ 1.6 Redirect based on role
         ▼
┌──────────────────┐     ┌──────────────────┐
│  Customer        │     │  Admin           │
│  Dashboard       │     │  Dashboard       │
└──────────────────┘     └──────────────────┘
```

### Key Files
- `Account/register.php` - Registrasi user baru
- `Account/login.php` - Login & autentikasi
- `Account/profile.php` - Edit profile
- `Account/logout.php` - Logout & destroy session

### Data Stored
```sql
account (
    id_account, username, password_hash, email, 
    full_name, role, created_at
)
```

---

## 🛍️ 2. Product Catalog Management

### Entities
- **Customer** (Browser)
- **Admin** (Manager)
- **Database** (produk, kategori)

### Data Flow

```
┌─────────────┐
│   Admin     │
└──────┬──────┘
       │
       │ 2.1 Add/Edit Product (nama, harga, stok, kategori, gambar)
       ▼
┌──────────────────────┐
│  admin/              │
│  kelola-product.php  │
└──────────┬───────────┘
           │
           │ 2.2 Upload Image & Validate
           ▼
      ┌─────────┐
      │Database │ ◄─── INSERT/UPDATE produk
      │(produk) │
      └────┬────┘
           │
           │ 2.3 Link to Category
           ▼
      ┌──────────┐
      │Database  │ ◄─── UPDATE kategori
      │(kategori)│
      └──────────┘

┌─────────────┐
│  Customer   │
└──────┬──────┘
       │
       │ 2.4 Browse Products
       ▼
┌──────────────────────┐
│  pages/              │
│  marketplace.php     │
└──────────┬───────────┘
           │
           │ 2.5 Query Products with Filters
           ▼
      ┌─────────┐
      │Database │ ◄─── SELECT FROM produk 
      │(produk) │      JOIN kategori
      └────┬────┘      WHERE kategori, price, search
           │
           │ 2.6 Return Product List
           ▼
┌──────────────────────┐
│  Display Products    │
│  - Grid View         │
│  - Filters           │
│  - Search            │
│  - Pagination        │
└──────────────────────┘
       │
       │ 2.7 View Product Detail
       ▼
┌──────────────────────┐
│  pages/              │
│  product.php?id=X    │
└──────────┬───────────┘
           │
           │ 2.8 Get Product Details + Reviews
           ▼
      ┌─────────┐
      │Database │ ◄─── SELECT FROM produk
      │(produk, │      JOIN ratings
      │ ratings)│
      └────┬────┘
           │
           │ 2.9 Display Details + Add to Cart
           ▼
┌──────────────────────┐
│  Product Detail      │
│  - Images            │
│  - Price & Stock     │
│  - Description       │
│  - Reviews           │
│  - Add to Cart       │
└──────────────────────┘
```

### Key Files
- `admin/kelola-product.php` - CRUD produk
- `admin/kelola-kategori.php` - Manage kategori
- `pages/marketplace.php` - Katalog produk
- `pages/product.php` - Detail produk
- `pages/cart.php` - Keranjang belanja

### Data Stored
```sql
produk (
    id_produk, nama_produk, harga, stok, 
    gambar, deskripsi, id_kategori, created_at
)

kategori (
    id_kategori, nama_kategori, urutan, 
    is_active, created_at
)

cart (
    id_cart, id_account, id_produk, 
    quantity, created_at
)
```

---

## 📦 3. Order Processing System

### Entities
- **Customer** (Buyer)
- **System** (Processor)
- **Database** (orders, order_items)

### Data Flow

```
┌─────────────┐
│  Customer   │
└──────┬──────┘
       │
       │ 3.1 Checkout (cart items / direct buy)
       ▼
┌──────────────────────┐
│  pages/              │
│  checkout.php        │
└──────────┬───────────┘
           │
           │ 3.2 Fill Shipping Info
           │     (name, address, phone, payment_method)
           ▼
┌──────────────────────┐
│  API/                │
│  process_order.php   │
└──────────┬───────────┘
           │
           │ 3.3 Validate Stock
           ▼
      ┌─────────┐
      │Database │ ◄─── SELECT stok FROM produk
      │(produk) │
      └────┬────┘
           │
           │ 3.4 Stock Available?
           ▼
      ┌─────────┐
      │  YES    │
      └────┬────┘
           │
           │ 3.5 Create Order
           ▼
      ┌─────────┐
      │Database │ ◄─── BEGIN TRANSACTION
      │(orders) │      INSERT INTO orders
      └────┬────┘      (order_number, total_price, 
           │            shipping_cost, payment_status='waiting_payment',
           │            order_status='pending')
           │
           │ 3.6 Create Order Items
           ▼
      ┌──────────────┐
      │Database      │ ◄─── INSERT INTO order_items
      │(order_items) │      (id_order, id_produk, quantity, price)
      └──────┬───────┘
             │
             │ 3.7 Reduce Stock
             ▼
      ┌─────────┐
      │Database │ ◄─── UPDATE produk 
      │(produk) │      SET stok = stok - quantity
      └────┬────┘
           │
           │ 3.8 Clear Cart
           ▼
      ┌─────────┐
      │Database │ ◄─── DELETE FROM cart
      │(cart)   │      WHERE id_account = user_id
      └────┬────┘
           │
           │ 3.9 COMMIT TRANSACTION
           ▼
┌──────────────────────┐
│  Return Order Info   │
│  - order_id          │
│  - order_number      │
│  - snap_token        │
└──────────┬───────────┘
           │
           │ 3.10 Redirect to Payment
           ▼
┌──────────────────────┐
│  Payment Gateway     │
│