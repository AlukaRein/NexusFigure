# 🔧 Critical Fixes Guide

## 🚨 Critical Bug Fixes - Implementation Guide

Panduan untuk memperbaiki bug critical yang ditemukan.

---

## Fix #1: SQL Injection di purchase-history.php

### Current Code (VULNERABLE):
```php
// Line 26
$conn->query("UPDATE customer_notifications SET is_read = 1 WHERE id = $notifId AND user_id = $userId");

// Line 42
$conn->query("UPDATE customer_notifications SET is_read = 1 WHERE user_id = $userId");
```

### Fixed Code:
```php
// Line 26 - Fix
$stmt = $conn->prepare("UPDATE customer_notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $notifId, $userId);
$stmt->execute();
$stmt->close();

// Line 42 - Fix
$stmt = $conn->prepare("UPDATE customer_notifications SET is_read = 1 WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->close();
```

---

## Fix #2: CSRF Protection

### Create CSRF Helper File

**File:** `inc/csrf_helper.php`
```php
<?php
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function getCSRFField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCSRFToken()) . '">';
}
?>
```

### Usage in Forms:
```php
// Include helper
require_once 'inc/csrf_helper.php';

// In form
<form method="POST">
    <?php echo getCSRFField(); ?>
    <!-- other fields -->
</form>

// Validate on submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        die('CSRF validation failed');
    }
    // Process form
}
```

---

## Fix #3: Input Validation

### Create Validation Helper

**File:** `inc/validation_helper.php`
```php
<?php
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validatePhone($phone) {
    return preg_match('/^[0-9]{10,15}$/', $phone);
}

function sanitizeString($string, $minLength = 1, $maxLength = 255) {
    $string = trim($string);
    $string = htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
    
    if (strlen($string) < $minLength || strlen($string) > $maxLength) {
        return false;
    }
    
    return $string;
}

function validateInteger($value, $min = 0, $max = PHP_INT_MAX) {
    $value = filter_var($value, FILTER_VALIDATE_INT);
    
    if ($value === false || $value < $min || $value > $max) {
        return false;
    }
    
    return $value;
}

function validatePrice($price) {
    $price = filter_var($price, FILTER_VALIDATE_FLOAT);
    return ($price !== false && $price >= 0) ? $price : false;
}
?>
```

### Usage:
```php
require_once 'inc/validation_helper.php';

// Validate email
$email = $_POST['email'] ?? '';
if (!validateEmail($email)) {
    $errors[] = 'Email tidak valid';
}

// Validate and sanitize name
$name = sanitizeString($_POST['name'] ?? '', 3, 100);
if ($name === false) {
    $errors[] = 'Nama harus 3-100 karakter';
}

// Validate integer
$quantity = validateInteger($_POST['quantity'] ?? 0, 1, 100);
if ($quantity === false) {
    $errors[] = 'Jumlah tidak valid';
}
```

---

## Fix #4: Session Security

### Create Session Helper

**File:** `inc/session_helper.php`
```php
<?php
function initSecureSession() {
    // Set secure session parameters
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', 1); // Only if using HTTPS
    
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Regenerate session ID periodically
    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
    } else if (time() - $_SESSION['created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['created'] = time();
    }
    
    // Check for session hijacking
    if (!isset($_SESSION['user_agent'])) {
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    } else if ($_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        session_destroy();
        die('Session hijacking detected');
    }
}

function regenerateSessionOnLogin() {
    session_regenerate_id(true);
    $_SESSION['created'] = time();
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
}
?>
```

### Usage:
```php
// At the start of every page
require_once 'inc/session_helper.php';
initSecureSession();

// After successful login
regenerateSessionOnLogin();
```

---

## Fix #5: File Upload Security

### Create Upload Helper

**File:** `inc/upload_helper.php`
```php
<?php
function validateImageUpload($file, $maxSize = 5242880) { // 5MB default
    $errors = [];
    
    // Check if file was uploaded
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        $errors[] = 'File tidak valid';
        return ['success' => false, 'errors' => $errors];
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        $errors[] = 'Ukuran file terlalu besar (max 5MB)';
    }
    
    // Check file type
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, $allowedTypes)) {
        $errors[] = 'Tipe file tidak diizinkan';
    }
    
    // Check image dimensions
    $imageInfo = getimagesize($file['tmp_name']);
    if ($imageInfo === false) {
        $errors[] = 'File bukan gambar valid';
    }
    
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    // Generate safe filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $safeFilename = bin2hex(random_bytes(16)) . '.' . $extension;
    
    return [
        'success' => true,
        'filename' => $safeFilename,
        'mime_type' => $mimeType,
        'size' => $file['size']
    ];
}

function moveUploadedImage($file, $destination) {
    $validation = validateImageUpload($file);
    
    if (!$validation['success']) {
        return $validation;
    }
    
    $targetPath = $destination . '/' . $validation['filename'];
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return [
            'success' => true,
            'path' => $targetPath,
            'filename' => $validation['filename']
        ];
    }
    
    return ['success' => false, 'errors' => ['Gagal upload file']];
}
?>
```

---

## Fix #6: Error Logging

### Create Error Logger

**File:** `inc/error_logger.php`
```php
<?php
function logError($message, $level = 'ERROR', $context = []) {
    $logFile = __DIR__ . '/../logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? json_encode($context) : '';
    
    $logMessage = "[$timestamp] [$level] $message $contextStr" . PHP_EOL;
    
    error_log($logMessage, 3, $logFile);
}

function logSecurityEvent($event, $details = []) {
    $logFile = __DIR__ . '/../logs/security.log';
    $timestamp = date('Y-m-d H:i:s');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    $logData = [
        'timestamp' => $timestamp,
        'event' => $event,
        'ip' => $ip,
        'user_agent' => $userAgent,
        'details' => $details
    ];
    
    $logMessage = json_encode($logData) . PHP_EOL;
    error_log($logMessage, 3, $logFile);
}
?>
```

### Usage:
```php
require_once 'inc/error_logger.php';

// Log error
try {
    // Some operation
} catch (Exception $e) {
    logError('Database error: ' . $e->getMessage(), 'ERROR', [
        'file' => __FILE__,
        'line' => __LINE__
    ]);
}

// Log security event
if ($loginFailed) {
    logSecurityEvent('failed_login', [
        'username' => $username,
        'attempts' => $attempts
    ]);
}
```

---

## Implementation Checklist

### Phase 1: Critical Security Fixes
- [ ] Fix SQL injection in purchase-history.php
- [ ] Implement CSRF protection
- [ ] Add input validation
- [ ] Secure session management
- [ ] Validate file uploads

### Phase 2: Error Handling
- [ ] Implement error logging
- [ ] Add try-catch blocks
- [ ] Improve error messages
- [ ] Add security logging

### Phase 3: Testing
- [ ] Test all fixes
- [ ] Security audit
- [ ] Performance testing
- [ ] User acceptance testing

---

## Testing Commands

```bash
# Test SQL injection fix
php tests/test_sql_injection.php

# Test CSRF protection
php tests/test_csrf.php

# Test input validation
php tests/test_validation.php

# Test file upload
php tests/test_upload.php
```

---

**Created:** 17 Desember 2025
**Priority:** CRITICAL
**Deadline:** 24 Desember 2025
