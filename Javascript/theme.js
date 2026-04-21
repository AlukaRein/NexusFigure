/**
 * Global Theme System for Nexus Figura Shop
 * Handles dark/light mode across all pages
 */

// Initialize theme on page load
(function() {
    const savedTheme = localStorage.getItem('theme') || 'light';
    applyTheme(savedTheme);
})();

// Apply theme
function applyTheme(theme) {
    const root = document.documentElement;
    
    if (theme === 'dark') {
        document.body.classList.add('dark');
        root.style.setProperty('--bg-gradient-start', '#1a1a2e');
        root.style.setProperty('--bg-gradient-end', '#16213e');
        root.style.setProperty('--bg-surface', '#0f3460');
        root.style.setProperty('--text-primary', '#e4e4e4');
        root.style.setProperty('--text-secondary', '#b8b8b8');
        root.style.setProperty('--border-color', '#2d3561');
        root.style.setProperty('--item-bg', '#1a1f3a');
        root.style.setProperty('--hover-bg', '#233155');
        root.style.setProperty('--primary', '#fed6e3');
        root.style.setProperty('--primary-dark', '#fca5ba');
        root.style.setProperty('--toggle-bg', '#555555');
        root.style.setProperty('--success', '#81c784');
        root.style.setProperty('--danger', '#e57373');
        root.style.setProperty('--danger-bg', '#3d1f1f');
        root.style.setProperty('--danger-border', '#5c2828');
        
        updateThemeIcon('🌙');
    } else {
        document.body.classList.remove('dark');
        root.style.setProperty('--bg-gradient-start', '#a8edea');
        root.style.setProperty('--bg-gradient-end', '#fed6e3');
        root.style.setProperty('--bg-surface', '#ffffff');
        root.style.setProperty('--text-primary', '#333333');
        root.style.setProperty('--text-secondary', '#666666');
        root.style.setProperty('--border-color', '#e0e0e0');
        root.style.setProperty('--item-bg', '#f9f9f9');
        root.style.setProperty('--hover-bg', '#f0f0f0');
        root.style.setProperty('--primary', '#bb773cff');
        root.style.setProperty('--primary-dark', '#8d6749ff');
        root.style.setProperty('--toggle-bg', '#cccccc');
        root.style.setProperty('--success', '#4caf50');
        root.style.setProperty('--danger', '#e74c3c');
        root.style.setProperty('--danger-bg', '#fff5f5');
        root.style.setProperty('--danger-border', '#ffcdd2');
        
        updateThemeIcon('☀️');
    }
    
    localStorage.setItem('theme', theme);
}

// Toggle theme
function toggleTheme() {
    const currentTheme = localStorage.getItem('theme') || 'light';
    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
    applyTheme(newTheme);
    
    // Save to database if user is logged in
    if (typeof saveSetting === 'function') {
        saveSetting('theme', newTheme);
    }
    
    // Show notification if function exists
    if (typeof showNotification === 'function') {
        showNotification(`🎨 Tema diubah ke ${newTheme === 'dark' ? 'Gelap' : 'Terang'}`);
    }
    
    return newTheme;
}

// Update theme icon in toggle button
function updateThemeIcon(icon) {
    const themeIcon = document.getElementById('themeIcon');
    if (themeIcon) {
        themeIcon.textContent = icon;
    }
}

// Get current theme
function getCurrentTheme() {
    return localStorage.getItem('theme') || 'light';
}

// Export functions for use in other scripts
if (typeof window !== 'undefined') {
    window.themeSystem = {
        applyTheme,
        toggleTheme,
        getCurrentTheme
    };
}

// Auto-detect system preference (optional)
function detectSystemTheme() {
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        return 'dark';
    }
    return 'light';
}

// Listen for system theme changes
if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', e => {
        const autoTheme = localStorage.getItem('theme-auto');
        if (autoTheme === 'true') {
            const newTheme = e.matches ? 'dark' : 'light';
            applyTheme(newTheme);
        }
    });
}