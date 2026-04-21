<?php
session_start();
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$username = $_SESSION['username'];
$userEmail = $_SESSION['user_email'];
$userId = $_SESSION['user_id'];

// Load user settings from database
include '../db.php';
$conn = get_db_connection();

$settings = [
    'notification_email' => 1,
    'notification_promo' => 1,
    'notification_order' => 1,
    'notification_stock' => 0,
    'theme' => 'light',
    'language' => 'id'
];

if ($conn) {
    $stmt = $conn->prepare("SELECT setting_type, value FROM user_settings WHERE id_account = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_type']] = $row['value'];
    }
    
    $stmt->close();
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - Nexus Figura Shop</title>
    <link rel="stylesheet" href="/NexusFigure/Theme/theme.css">
    <style>
        /* Settings Page Styles */
        body {
            font-family: "Poppins", -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            margin: 0;
            padding: 0;
            background: linear-gradient(135deg, var(--bg-gradient-start), var(--bg-gradient-end));
            min-height: 100vh;
            color: var(--text-primary);
            transition: all 0.4s ease;
        }

        .container {
            max-width: 900px;
            margin: 40px auto;
            padding: 20px;
        }

        /* Header */
        .header {
            background: var(--bg-surface);
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-md);
            backdrop-filter: blur(10px);
        }

        .header h1 {
            margin: 12px 0;
            color: var(--text-primary);
            font-size: 28px;
            font-weight: 600;
        }

        .header p {
            color: var(--text-secondary);
            margin: 0;
        }

        .back-link {
            text-decoration: none;
            color: var(--primary);
            font-weight: 500;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .back-link:hover {
            transform: translateX(-5px);
            color: var(--primary-dark);
        }

        /* Settings Container */
        .settings-container {
            background: var(--bg-surface);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: var(--shadow-md);
        }

        .setting-section {
            padding: 28px;
            border-bottom: 1px solid var(--border-color);
        }

        .setting-section:last-child {
            border-bottom: none;
        }

        .section-title {
            font-weight: 600;
            font-size: 18px;
            color: var(--text-primary);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-description {
            font-size: 14px;
            color: var(--text-secondary);
            margin-bottom: 20px;
            line-height: 1.5;
        }

        /* Setting Items */
        .setting-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 0;
            border-bottom: 1px solid var(--border-color);
        }

        .setting-item:last-child {
            border-bottom: none;
        }

        .setting-info {
            flex: 1;
            padding-right: 20px;
        }

        .setting-label {
            font-weight: 500;
            color: var(--text-primary);
            margin-bottom: 4px;
            font-size: 15px;
        }

        .setting-sublabel {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.4;
        }

        /* Toggle Switch */
        .toggle-switch {
            width: 52px;
            height: 28px;
            background: var(--toggle-bg);
            border-radius: 14px;
            position: relative;
            cursor: pointer;
            transition: background 0.3s ease;
            flex-shrink: 0;
        }

        .toggle-switch::before {
            content: "";
            width: 24px;
            height: 24px;
            background: #ffffff;
            border-radius: 50%;
            position: absolute;
            top: 2px;
            left: 2px;
            transition: left 0.3s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }

        .toggle-switch.active {
            background: var(--success);
        }

        .toggle-switch.active::before {
            left: 26px;
        }

        .toggle-switch:hover {
            opacity: 0.9;
        }

        /* Select Input */
        .select-input {
            padding: 10px 36px 10px 14px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            background: var(--item-bg);
            color: var(--text-primary);
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 16px;
        }

        .select-input:hover {
            border-color: var(--primary);
        }

        .select-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(187, 119, 60, 0.1);
        }

        /* Buttons */
        .btn-action {
            padding: 10px 18px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .btn-action:active {
            transform: translateY(0);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
        }

        .btn-secondary {
            background: var(--warning);
            color: #333;
        }

        body.dark .btn-secondary {
            color: #fff;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        /* Danger Zone */
        .danger-zone {
            background: var(--danger-bg);
            border: 2px dashed var(--danger-border);
            border-radius: 12px;
            padding: 20px;
            margin-top: 16px;
        }

        .danger-zone h3 {
            color: var(--danger);
            margin: 0 0 10px 0;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .danger-zone p {
            color: var(--text-secondary);
            margin-bottom: 16px;
            font-size: 14px;
            line-height: 1.5;
        }

        /* Notification Toast */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 16px 24px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 99999;
            animation: slideIn 0.3s ease;
            max-width: 350px;
            font-weight: 600;
            font-size: 14px;
        }

        .toast.success {
            background: linear-gradient(135deg, #4caf50, #81c784);
            color: white;
        }

        .toast.error {
            background: linear-gradient(135deg, #f44336, #e57373);
            color: white;
        }

        .toast.info {
            background: linear-gradient(135deg, #2196f3, #64b5f6);
            color: white;
        }

        @keyframes slideIn {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes slideOut {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(400px);
                opacity: 0;
            }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                margin: 20px auto;
                padding: 10px;
            }

            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 24px;
            }

            .setting-section {
                padding: 20px;
            }

            .setting-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
                padding: 16px 0;
            }

            .setting-info {
                padding-right: 0;
            }

            .btn-action {
                width: 100%;
                justify-content: center;
            }

            .toggle-switch {
                align-self: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="/NexusFigure/index.php" class="back-link">← Kembali ke Home</a>
            <h1>⚙️ Pengaturan</h1>
            <p>Halo, <?php echo htmlspecialchars($username); ?>! Kelola preferensi dan pengaturan akun Anda.</p>
        </div>

        <div class="settings-container">

            

                
                

            <!-- Display Settings -->
            <div class="setting-section">
                <div class="section-title">🎨 Tampilan</div>
                <div class="section-description">Sesuaikan tampilan aplikasi sesuai preferensi Anda</div>

                <div class="setting-item">
                    <div class="setting-info">
                        <div class="setting-label">Tema</div>
                        <div class="setting-sublabel">Pilih tema tampilan aplikasi</div>
                    </div>
                    <select class="select-input" id="themeSelect" onchange="changeTheme(this.value)">
                        <option value="light" <?php echo $settings['theme'] === 'light' ? 'selected' : ''; ?>>☀️ Terang</option>
                        <option value="dark" <?php echo $settings['theme'] === 'dark' ? 'selected' : ''; ?>>🌙 Gelap</option>
                    </select>
                </div>

                <div class="setting-item">
                    <div class="setting-info">
                        <div class="setting-label">Bahasa</div>
                        <div class="setting-sublabel">Pilih bahasa aplikasi</div>
                    </div>
                    <select class="select-input" id="languageSelect" onchange="changeLanguage(this.value)">
                        <option value="id" <?php echo $settings['language'] === 'id' ? 'selected' : ''; ?>>🇮🇩 Indonesia</option>
                        <option value="en" <?php echo $settings['language'] === 'en' ? 'selected' : ''; ?>>🇬🇧 English</option>
                    </select>
                </div>
            </div>

          

                <div class="setting-item">
                    <div class="setting-info">
                        <div class="setting-label">Hapus Riwayat Pencarian</div>
                        <div class="setting-sublabel">Bersihkan riwayat pencarian produk</div>
                    </div>
                    <button class="btn-action btn-secondary" onclick="clearSearchHistory()">🗑️ Hapus</button>
                </div>

                

            

    <script src="/NexusFigure/Theme/theme.js"></script>
    <script>
        // Toggle Setting
        async function toggleSetting(element, settingType) {
            element.classList.toggle('active');
            const isActive = element.classList.contains('active');
            
            try {
                const response = await fetch('../API/save_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        setting_type: settingType,
                        value: isActive ? '1' : '0'
                    })
                });
                
                const data = await response.json();
                if (data.success) {
                    showToast(isActive ? '✅ Notifikasi diaktifkan' : '❌ Notifikasi dinonaktifkan', 'success');
                } else {
                    element.classList.toggle('active');
                    showToast('❌ Gagal menyimpan pengaturan', 'error');
                }
            } catch (error) {
                element.classList.toggle('active');
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Change Theme
        async function changeTheme(theme) {
            if (theme === 'dark') {
                document.body.classList.add('dark');
            } else {
                document.body.classList.remove('dark');
            }
            
            localStorage.setItem('theme', theme);
            
            try {
                const response = await fetch('../API/save_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        setting_type: 'theme',
                        value: theme
                    })
                });
                
                const data = await response.json();
                if (data.success) {
                    showToast(`🎨 Tema diubah ke ${theme === 'dark' ? 'Gelap' : 'Terang'}`, 'success');
                }
            } catch (error) {
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Change Language
        async function changeLanguage(language) {
            try {
                const response = await fetch('../API/save_settings.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        setting_type: 'language',
                        value: language
                    })
                });
                
                const data = await response.json();
                if (data.success) {
                    showToast(`🌐 Bahasa diubah ke ${language === 'id' ? 'Indonesia' : 'English'}`, 'success');
                }
            } catch (error) {
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Clear Search History
        async function clearSearchHistory() {
            if (!confirm('🗑️ Hapus semua riwayat pencarian?')) return;
            
            try {
                const response = await fetch('../API/clear_data.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ type: 'search_history' })
                });
                
                const data = await response.json();
                showToast(data.success ? '✅ ' + data.message : '❌ ' + data.message, data.success ? 'success' : 'error');
            } catch (error) {
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Clear Cache
        async function clearCache() {
            if (!confirm('🧹 Bersihkan cache & data lokal?')) return;
            
            localStorage.removeItem('cart_temp');
            localStorage.removeItem('search_history');
            
            try {
                const response = await fetch('../API/clear_data.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ type: 'cache' })
                });
                
                const data = await response.json();
                showToast(data.success ? '✅ Cache berhasil dibersihkan' : '❌ ' + data.message, data.success ? 'success' : 'error');
            } catch (error) {
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Delete Account
        async function deleteAccount() {
            const confirmation = prompt('🚨 PERINGATAN: Tindakan ini TIDAK DAPAT DIBATALKAN!\n\nKetik "HAPUS AKUN" untuk konfirmasi:');
            
            if (confirmation !== 'HAPUS AKUN') {
                if (confirmation !== null) {
                    alert('Konfirmasi tidak sesuai. Akun tidak dihapus.');
                }
                return;
            }
            
            const doubleConfirm = confirm('Apakah Anda BENAR-BENAR yakin?\n\nSemua data Anda akan DIHAPUS PERMANEN!');
            
            if (!doubleConfirm) return;
            
            try {
                const response = await fetch('../API/clear_data.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ 
                        type: 'delete_account',
                        confirmation: 'HAPUS AKUN'
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('✅ Akun Anda telah dihapus.');
                    window.location.href = '/NexusFigure/Account/logout.php';
                } else {
                    showToast('❌ ' + data.message, 'error');
                }
            } catch (error) {
                showToast('❌ Terjadi kesalahan', 'error');
            }
        }

        // Show Toast Notification
        function showToast(message, type = 'info') {
            const existing = document.querySelectorAll('.toast');
            existing.forEach(t => t.remove());
            
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.textContent = message;
            
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Initialize theme on page load
        document.addEventListener('DOMContentLoaded', function() {
            const savedTheme = localStorage.getItem('theme') || '<?php echo $settings['theme']; ?>';
            if (savedTheme === 'dark') {
                document.body.classList.add('dark');
            }
        });
    </script>
</body>
</html>