# 🧪 Comprehensive Test Plan - Nexus Figura Shop

## 📋 Overview

Dokumen ini berisi rencana testing lengkap untuk semua fitur website Nexus Figura Shop sebagai professional tester.

---

## 🎯 Test Categories

### 1. Authentication & Authorization Tests
### 2. Product Management Tests
### 3. Order Management Tests
### 4. Payment Integration Tests
### 5. Cart & Wishlist Tests
### 6. Rating & Review Tests
### 7. Admin Features Tests
### 8. API Endpoints Tests
### 9. Database Integrity Tests
### 10. Security & Validation Tests

---

## 📁 File Structure

```
tests/
├── master_test_suite.php          # Main test runner
├── auth_tests.php                 # Authentication tests
├── product_tests.php              # Product management tests
├── order_tests.php                # Order management tests
├── payment_tests.php              # Payment integration tests
├── cart_wishlist_tests.php        # Cart & wishlist tests
├── rating_tests.php               # Rating & review tests
├── admin_tests.php                # Admin features tests
├── api_tests.php                  # API endpoint tests
├── database_tests.php             # Database integrity tests
└── security_tests.php             # Security & validation tests
```

---

## 🔍 Detailed Test Cases

### 1. Authentication & Authorization Tests

#### 1.1 Login Tests
- [ ] Test login dengan credentials valid
- [ ] Test login dengan credentials invalid
- [ ] Test login dengan email tidak terdaftar
- [ ] Test login dengan password salah
- [ ] Test login rate limiting (brute force protection)
- [ ] Test session management
- [ ] Test remember me functionality
- [ ] Test redirect after login

#### 1.2 Register Tests
- [ ] Test register dengan data valid
- [ ] Test register dengan email duplicate
- [ ] Test register dengan username duplicate
- [ ] Test email verification flow
- [ ] Test password strength validation
- [ ] Test required fields validation
- [ ] Test email format validation

#### 1.3 Password Reset Tests
- [ ] Test forgot password flow
- [ ] Test reset code generation
- [ ] Test reset code expiration
- [ ] Test reset code validation
- [ ] Test password update
- [ ] Test email notification

#### 1.4 Authorization Tests
- [ ] Test role-based access (admin, penjual, buyer)
- [ ] Test protected pages access
- [ ] Test admin panel access
- [ ] Test API authorization

---

### 2. Product Management Tests

#### 2.1 Product Display Tests
- [ ] Test product listing di marketplace
- [ ] Test product detail page
- [ ] Test product images loading
- [ ] Test product search functionality
- [ ] Test product filter by category
- [ ] Test product sorting
- [ ] Test pagination
- [ ] Test out of stock products

#### 2.2 Product CRUD Tests (Admin)
- [ ] Test create new product
- [ ] Test update product
- [ ] Test delete product
- [ ] Test product image upload
- [ ] Test product validation
- [ ] Test stock management
- [ ] Test price validation

#### 2.3 Category Management Tests
- [ ] Test category listing
- [ ] Test create category
- [ ] Test update category
- [ ] Test delete category
- [ ] Test category ordering
- [ ] Test products per category

---

### 3. Order Management Tests

#### 3.1 Order Creation Tests
- [ ] Test create order from cart
- [ ] Test create order direct buy
- [ ] Test order number generation
- [ ] Test order validation
- [ ] Test stock deduction
- [ ] Test order total calculation
- [ ] Test shipping cost calculation

#### 3.2 Order Status Tests
- [ ] Test order status: pending
- [ ] Test order status: processing
- [ ] Test order status: shipped
- [ ] Test order status: delivered
- [ ] Test order status: cancelled
- [ ] Test order status transitions
- [ ] Test order status notifications

#### 3.3 Order Cancellation Tests
- [ ] Test cancel order (customer)
- [ ] Test cancel request flow
- [ ] Test cancel approval (admin)
- [ ] Test cancel rejection (admin)
- [ ] Test stock return on cancel
- [ ] Test refund process

#### 3.4 Track Order Tests
- [ ] Test track order page
- [ ] Test order timeline display
- [ ] Test order details display
- [ ] Test product list in order
- [ ] Test total price display

---

### 4. Payment Integration Tests

#### 4.1 Midtrans Integration Tests
- [ ] Test Midtrans configuration
- [ ] Test snap token generation
- [ ] Test payment page redirect
- [ ] Test payment success callback
- [ ] Test payment failure callback
- [ ] Test payment pending callback
- [ ] Test webhook handling

#### 4.2 Payment Status Tests
- [ ] Test payment status: pending
- [ ] Test payment status: paid
- [ ] Test payment status: expired
- [ ] Test payment status: cancelled
- [ ] Test payment status sync with order

#### 4.3 E-Wallet Tests
- [ ] Test e-wallet balance
- [ ] Test e-wallet top-up
- [ ] Test e-wallet payment
- [ ] Test e-wallet refund
- [ ] Test e-wallet transaction history

---

### 5. Cart & Wishlist Tests

#### 5.1 Cart Tests
- [ ] Test add to cart
- [ ] Test update cart quantity
- [ ] Test remove from cart
- [ ] Test cart total calculation
- [ ] Test cart persistence
- [ ] Test cart validation (stock)
- [ ] Test empty cart
- [ ] Test cart for guest users

#### 5.2 Wishlist Tests
- [ ] Test add to wishlist
- [ ] Test remove from wishlist
- [ ] Test wishlist display
- [ ] Test move from wishlist to cart
- [ ] Test wishlist persistence

---

### 6. Rating & Review Tests

#### 6.1 Rating Submission Tests
- [ ] Test submit rating (1-5 stars)
- [ ] Test submit review text
- [ ] Test rating validation
- [ ] Test duplicate rating prevention
- [ ] Test rating only for completed orders
- [ ] Test rating display in product page

#### 6.2 Rating Display Tests
- [ ] Test rating summary calculation
- [ ] Test rating distribution
- [ ] Test review list display
- [ ] Test rating in admin panel
- [ ] Test rating in order history

---

### 7. Admin Features Tests

#### 7.1 Dashboard Tests
- [ ] Test dashboard statistics
- [ ] Test sales chart
- [ ] Test recent orders
- [ ] Test low stock alerts
- [ ] Test revenue calculation

#### 7.2 Customer Management Tests
- [ ] Test customer list
- [ ] Test customer detail
- [ ] Test customer edit
- [ ] Test customer delete
- [ ] Test customer search
- [ ] Test customer filter

#### 7.3 Order Management Tests (Admin)
- [ ] Test order list
- [ ] Test order detail
- [ ] Test order status update
- [ ] Test order search
- [ ] Test order filter
- [ ] Test order export

#### 7.4 Report Tests
- [ ] Test sales report
- [ ] Test product report
- [ ] Test customer report
- [ ] Test revenue report
- [ ] Test export to PDF/Excel

---

### 8. API Endpoints Tests

#### 8.1 Product API Tests
- [ ] Test GET /API/get_products.php
- [ ] Test GET /API/get_product_ratings.php
- [ ] Test response format
- [ ] Test error handling

#### 8.2 Order API Tests
- [ ] Test POST /API/create_order.php
- [ ] Test GET /API/get_order_status.php
- [ ] Test POST /API/cancel_order.php
- [ ] Test response format
- [ ] Test error handling

#### 8.3 Cart API Tests
- [ ] Test POST /API/add_to_cart.php
- [ ] Test POST /API/removecart.php
- [ ] Test response format
- [ ] Test error handling

#### 8.4 Rating API Tests
- [ ] Test POST /API/add_rating.php
- [ ] Test GET /API/get_product_ratings.php
- [ ] Test response format
- [ ] Test error handling

#### 8.5 Payment API Tests
- [ ] Test POST /API/check_payment_status.php
- [ ] Test POST /API/midtrans_webhook.php
- [ ] Test response format
- [ ] Test error handling

---

### 9. Database Integrity Tests

#### 9.1 Table Structure Tests
- [ ] Test all required tables exist
- [ ] Test table columns
- [ ] Test foreign keys
- [ ] Test indexes
- [ ] Test constraints

#### 9.2 Data Consistency Tests
- [ ] Test order-order_items relationship
- [ ] Test product-category relationship
- [ ] Test order-payment relationship
- [ ] Test rating-order relationship
- [ ] Test orphaned records

#### 9.3 Transaction Tests
- [ ] Test order creation transaction
- [ ] Test payment transaction
- [ ] Test stock update transaction
- [ ] Test rollback on error

---

### 10. Security & Validation Tests

#### 10.1 SQL Injection Tests
- [ ] Test login form
- [ ] Test search form
- [ ] Test product filter
- [ ] Test order creation
- [ ] Test all user inputs

#### 10.2 XSS Tests
- [ ] Test product name display
- [ ] Test review display
- [ ] Test user profile display
- [ ] Test all user-generated content

#### 10.3 CSRF Tests
- [ ] Test form submissions
- [ ] Test CSRF token validation
- [ ] Test session hijacking prevention

#### 10.4 File Upload Tests
- [ ] Test image upload validation
- [ ] Test file type validation
- [ ] Test file size validation
- [ ] Test malicious file upload prevention

#### 10.5 Input Validation Tests
- [ ] Test email validation
- [ ] Test phone validation
- [ ] Test price validation
- [ ] Test quantity validation
- [ ] Test required fields

---

## 🚀 Test Execution Plan

### Phase 1: Critical Features (Priority: HIGH)
1. Authentication & Authorization
2. Order Management
3. Payment Integration

### Phase 2: Core Features (Priority: MEDIUM)
4. Product Management
5. Cart & Wishlist
6. Rating & Review

### Phase 3: Admin Features (Priority: MEDIUM)
7. Admin Dashboard
8. Customer Management
9. Reports

### Phase 4: Technical Tests (Priority: HIGH)
10. API Endpoints
11. Database Integrity
12. Security & Validation

---

## 📊 Test Metrics

### Success Criteria
- **Pass Rate:** ≥ 95%
- **Critical Bugs:** 0
- **High Priority Bugs:** ≤ 2
- **Medium Priority Bugs:** ≤ 5
- **Low Priority Bugs:** ≤ 10

### Bug Severity Levels
- **Critical:** System crash, data loss, security breach
- **High:** Major feature broken, no workaround
- **Medium:** Feature partially broken, workaround exists
- **Low:** Minor issue, cosmetic problem

---

## 📝 Test Report Template

```
Test ID: [TEST-XXX]
Test Name: [Test Name]
Category: [Category]
Priority: [Critical/High/Medium/Low]
Status: [Pass/Fail/Warning]
Description: [Test description]
Steps: [Test steps]
Expected Result: [Expected result]
Actual Result: [Actual result]
Bug ID: [BUG-XXX] (if failed)
Screenshot: [Link to screenshot]
Notes: [Additional notes]
```

---

## 🔧 Tools & Environment

### Testing Tools
- PHP Unit Testing
- Manual Testing
- Browser DevTools
- Postman (API Testing)
- MySQL Workbench (Database Testing)

### Test Environment
- PHP Version: 8.x
- MySQL Version: 8.x
- Web Server: Apache/Nginx
- Browser: Chrome, Firefox, Safari

---

## 📅 Timeline

- **Week 1:** Phase 1 - Critical Features
- **Week 2:** Phase 2 - Core Features
- **Week 3:** Phase 3 - Admin Features
- **Week 4:** Phase 4 - Technical Tests
- **Week 5:** Bug Fixing & Retesting
- **Week 6:** Final Report & Sign-off

---

**Created:** 17 Desember 2025
**Tester:** Professional QA Team
**Status:** In Progress
