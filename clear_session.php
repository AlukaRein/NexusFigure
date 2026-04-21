<?php
/**
 * CLEAR SESSION & CACHE
 * Untuk mengatasi masalah cache dan session
 */

session_start();

// Clear all session data
$_SESSION = array();

// Destroy session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Destroy session
session_destroy();

// Start new session
session_start();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Clear Session & Cache</title>
    <style>
        body {
            font-family: Arial;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 50px;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .container {
            background: white;
            padding: 50px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            text-align: center;
            max-width: 600px;
        }
        h1 { color: #28a745; margin-bottom: 20px; }
        .icon { font-size: 80px; margin-bottom: 20px; }
        .btn {
            padding: 15px 30px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 10px;
            display: inline-block;
            margin: 10px;
            font-weight: bold;
            transition: all 0.3s;
        }
        .btn:hover { background: #5568d3; transform: translateY(-2px); }
        .instructions {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
            text-align: left;
        }
        .instructions h3 { color: #2c3e50; margin-bottom: 15px; }
        .instructions ol { line-height: 2; }
        .alert {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
            border: 2px solid #28a745;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="icon">✅</div>
        <h1>Session & Cache Berhasil Di-clear!</h1>
        
        <div class="alert">
            <strong>✅ Session PHP telah dihapus</strong><br>
            Semua data session lama sudah dibersihkan
        </div>
        
        <div class="instructions">
            <h3>Langkah Selanjutnya:</h3>
            <ol>
                <li><strong>Clear Browser Cache:</strong>
                    <ul>
                        <li>Windows: Tekan <code>Ctrl + Shift + Delete</code></li>
                        <li>Atau tekan <code>Ctrl + F5</code> untuk hard refresh</li>
                    </ul>
                </li>
                <li><strong>Login Kembali</strong> (jika diperlukan)</li>
                <li><strong>Buka Kelola Pesanan</strong> dan verifikasi</li>
            </ol>
        </div>
        
        <div style="margin-top: 30px;">
            <a href="Account/login.php" class="btn">🔐 Login</a>
            <a href="admin/kelola-pesanan.php" class="btn">📦 Kelola Pesanan</a>
            <a href="debug_order_status.php" class="btn">🔍 Debug Tool</a>
        </div>
        
        <div style="margin-top: 30px; color: #6c757d;">
            <p><strong>Tips:</strong> Jika masih terlihat sama, gunakan mode Incognito/Private browser</p>
        </div>
    </div>
</body>
</html>
