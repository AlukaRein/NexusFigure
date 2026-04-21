// Settings Page Functions - Enhanced Version

// --- Toggle switch notifikasi ---
function toggleSwitch(el) {
    el.classList.toggle("active");
    
    const settingItem = el.closest('.setting-item');
    const settingLabel = settingItem.querySelector('.setting-label').textContent;
    
    let settingType = '';
    if (settingLabel.includes('Email')) settingType = 'notification_email';
    else if (settingLabel.includes('Promo')) settingType = 'notification_promo';
    else if (settingLabel.includes('Pesanan')) settingType = 'notification_order';
    else if (settingLabel.includes('Stok')) settingType = 'notification_stock';
    
    const isActive = el.classList.contains('active');
    
    if (settingType) {
        saveSetting(settingType, isActive ? '1' : '0');
    }
    
    showNotification(isActive ? '✅ Notifikasi diaktifkan' : '❌ Notifikasi dinonaktifkan');
}

// --- Ganti tema ---
function changeTheme(theme) {
    if (theme === "dark") {
        document.body.classList.add("dark");
        localStorage.setItem('theme', 'dark');
    } else {
        document.body.classList.remove("dark");
        localStorage.setItem('theme', 'light');
    }
    
    // Apply to all pages
    applyThemeGlobally(theme);
    
    // Save to database
    saveSetting('theme', theme);
    
    showNotification(`🎨 Tema diubah ke ${theme === 'dark' ? 'Gelap' : 'Terang'}`);
}

// Apply theme globally
function applyThemeGlobally(theme) {
    const root = document.documentElement;
    if (theme === 'dark') {
        root.style.setProperty('--bg-gradient-start', '#1a1a2e');
        root.style.setProperty('--bg-gradient-end', '#16213e');
        root.style.setProperty('--bg-surface', '#0f3460');
        root.style.setProperty('--text-primary', '#e4e4e4');
        root.style.setProperty('--text-secondary', '#b8b8b8');
        root.style.setProperty('--border-color', '#2d3561');
        root.style.setProperty('--item-bg', '#1a1f3a');
        root.style.setProperty('--hover-bg', '#233155');
    } else {
        root.style.setProperty('--bg-gradient-start', '#a8edea');
        root.style.setProperty('--bg-gradient-end', '#fed6e3');
        root.style.setProperty('--bg-surface', '#ffffff');
        root.style.setProperty('--text-primary', '#333333');
        root.style.setProperty('--text-secondary', '#666666');
        root.style.setProperty('--border-color', '#e0e0e0');
        root.style.setProperty('--item-bg', '#f9f9f9');
        root.style.setProperty('--hover-bg', '#f0f0f0');
    }
}

// --- Simpan ke API ---
async function saveSetting(settingType, value) {
    try {
        const response = await fetch("/NexusFigure/API/save_settings.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                setting_type: settingType,
                value: value
            })
        });

        const data = await response.json();
        
        if (!data.success) {
            console.error("❌ Gagal menyimpan:", data.message);
        }
    } catch (err) {
        console.error("⚠️ Error:", err);
    }
}

// --- Ekspor Data ---
async function exportData() {
    if (!confirm('📥 Unduh semua data akun Anda? File akan dikirim ke email Anda.')) {
        return;
    }
    
    showNotification('⏳ Memproses ekspor data...', 'info');
    
    try {
        const response = await fetch("/NexusFigure/API/export_data.php");
        const data = await response.json();
        
        if (data.success) {
            showNotification('✅ ' + data.message, 'success');
        } else {
            showNotification('❌ ' + data.message, 'error');
        }
    } catch (err) {
        console.error(err);
        showNotification('❌ Terjadi kesalahan', 'error');
    }
}

// --- Hapus Riwayat Pencarian ---
async function clearSearchHistory() {
    if (!confirm('🗑️ Hapus semua riwayat pencarian?')) {
        return;
    }
    
    showNotification('⏳ Menghapus riwayat...', 'info');
    
    try {
        const response = await fetch("/NexusFigure/API/clear_data.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ type: 'search_history' })
        });
        
        const data = await response.json();
        showNotification(data.success ? '✅ ' + data.message : '❌ ' + data.message);
    } catch (err) {
        console.error(err);
        showNotification('❌ Terjadi kesalahan', 'error');
    }
}

// --- Bersihkan Cache ---
async function clearCache() {
    if (!confirm('🧹 Bersihkan cache & data lokal?')) {
        return;
    }
    
    showNotification('⏳ Membersihkan cache...', 'info');
    
    try {
        // Clear localStorage
        localStorage.removeItem('cart_temp');
        localStorage.removeItem('search_history');
        
        // Clear via API
        const response = await fetch("/NexusFigure/API/clear_data.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ type: 'cache' })
        });
        
        const data = await response.json();
        showNotification(data.success ? '✅ Cache berhasil dibersihkan' : '❌ ' + data.message);
    } catch (err) {
        console.error(err);
        showNotification('❌ Terjadi kesalahan', 'error');
    }
}

// --- Hapus Akun ---
async function deleteAccount() {
    const confirmation = prompt('🚨 PERINGATAN: Tindakan ini TIDAK DAPAT DIBATALKAN!\n\nKetik "HAPUS AKUN" untuk konfirmasi:');
    
    if (confirmation !== 'HAPUS AKUN') {
        if (confirmation !== null) {
            alert('Konfirmasi tidak sesuai. Akun tidak dihapus.');
        }
        return;
    }
    
    const doubleConfirm = confirm('Apakah Anda BENAR-BENAR yakin?\n\nSemua data Anda akan DIHAPUS PERMANEN!');
    
    if (!doubleConfirm) {
        return;
    }
    
    showNotification('⏳ Menghapus akun...', 'info');
    
    try {
        const response = await fetch("/NexusFigure/API/clear_data.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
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
            showNotification('❌ ' + data.message, 'error');
        }
    } catch (err) {
        console.error(err);
        showNotification('❌ Terjadi kesalahan', 'error');
    }
}

// --- Notification System ---
function showNotification(message, type = 'info') {
    // Remove existing notifications
    const existing = document.querySelectorAll('.custom-notification');
    existing.forEach(n => n.remove());
    
    const notification = document.createElement('div');
    notification.className = `custom-notification notification-${type}`;
    notification.textContent = message;
    
    notification.style.cssText = `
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
    `;
    
    if (type === 'success') {
        notification.style.background = 'linear-gradient(135deg, #4caf50, #81c784)';
        notification.style.color = 'white';
    } else if (type === 'error') {
        notification.style.background = 'linear-gradient(135deg, #f44336, #e57373)';
        notification.style.color = 'white';
    } else {
        notification.style.background = 'linear-gradient(135deg, #2196f3, #64b5f6)';
        notification.style.color = 'white';
    }
    
    document.body.appendChild(notification);

    setTimeout(() => {
        notification.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => notification.remove(), 300);
    }, 3000);
}

// --- Load saved settings on page load ---
document.addEventListener('DOMContentLoaded', function() {
    // Load theme from localStorage
    const savedTheme = localStorage.getItem('theme') || 'light';
    if (savedTheme === 'dark') {
        document.body.classList.add('dark');
        const themeSelect = document.querySelector('select[onchange*="changeTheme"]');
        if (themeSelect) {
            themeSelect.value = 'dark';
        }
        applyThemeGlobally('dark');
    }
    
    // Handle language change
    const languageSelect = document.querySelectorAll('.select-input')[1];
    if (languageSelect) {
        languageSelect.addEventListener('change', function() {
            saveSetting('language', this.value);
            showNotification('🌐 Bahasa diubah ke ' + (this.value === 'id' ? 'Indonesia' : 'English'));
        });
    }
});

// Add CSS animations
const style = document.createElement('style');
style.textContent = `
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
`;
document.head.appendChild(style);