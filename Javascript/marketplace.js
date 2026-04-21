let allProducts = [];
let filteredProducts = [];
let currentCategory = 'all';
let currentSort = 'newest';

// Load products on page load
document.addEventListener('DOMContentLoaded', function() {
    loadProducts();
    setupEventListeners();
});

function setupEventListeners() {
    // Search functionality
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            filterProducts(e.target.value);
        });
    }

    // Category filter buttons
    const filterBtns = document.querySelectorAll('.filter-btn[data-category]');
    filterBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            filterBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentCategory = this.dataset.category;
            filterProducts(searchInput ? searchInput.value : '');
        });
    });

    // Sort dropdown
    const sortSelect = document.getElementById('sortSelect');
    if (sortSelect) {
        sortSelect.addEventListener('change', function() {
            currentSort = this.value;
            sortProducts();
            displayProducts(filteredProducts);
        });
    }
}

function loadProducts() {
    fetch('/NexusFigure/api/get_products.php')
        .then(response => response.json())
        .then(data => {
            console.log('API Response:', data); // Debug log
            
            if (data.success) {
                // API sudah return format yang benar (English keys)
                // Tidak perlu mapping lagi, langsung assign
                allProducts = data.products;
                
                console.log('Loaded Products:', allProducts); // Debug log
                console.log('First Product ID:', allProducts[0]?.id_product); // Debug specific ID
                
                filteredProducts = [...allProducts];
                sortProducts();
                displayProducts(filteredProducts);
            } else {
                showEmptyState('Gagal memuat produk');
            }
        })
        .catch(error => {
            console.error('Error loading products:', error);
            showEmptyState('Terjadi kesalahan saat memuat produk');
        });
}

function filterProducts(searchTerm) {
    filteredProducts = allProducts.filter(product => {
        const matchesSearch = product.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
                            product.description.toLowerCase().includes(searchTerm.toLowerCase());
        const matchesCategory = currentCategory === 'all' || product.category === currentCategory;
        
        return matchesSearch && matchesCategory;
    });

    sortProducts();
    displayProducts(filteredProducts);
}

function sortProducts() {
    switch(currentSort) {
        case 'price-low':
            filteredProducts.sort((a, b) => a.price - b.price);
            break;
        case 'price-high':
            filteredProducts.sort((a, b) => b.price - a.price);
            break;
        case 'name':
            filteredProducts.sort((a, b) => a.name.localeCompare(b.name));
            break;
        case 'newest':
        default:
            filteredProducts.sort((a, b) => b.id_product - a.id_product);
            break;
    }
}

function displayProducts(products) {
    const productGrid = document.getElementById('productGrid');
    
    if (!products || products.length === 0) {
        showEmptyState('Tidak ada produk ditemukan');
        return;
    }

    productGrid.innerHTML = products.map(product => `
        <div class="product-card" data-product-id="${product.id_product}">
            <img src="${product.image_url || '/NexusFigure/images/placeholder.jpg'}" 
                 alt="${escapeHtml(product.name)}" 
                 class="product-image">
            <div class="product-info">
                <span class="product-category">${escapeHtml(product.category)}</span>
                <h3 class="product-name">${escapeHtml(product.name)}</h3>
                <p class="product-description">${escapeHtml(product.description)}</p>
                
                <div class="product-footer">
                    <div>
                        <div class="product-price">Rp ${formatPrice(product.price)}</div>
                        <div class="product-stock ${product.stock < 5 ? 'low' : ''}">
                            ${product.stock > 0 ? `Stok: ${product.stock}` : 'Stok Habis'}
                        </div>
                    </div>
                </div>

                <!-- actions removed: buy/wishlist moved to product detail page -->
            </div>
        </div>
    `).join('');
    
    // Add click event listeners after rendering
    attachProductCardListeners();
}

function attachProductCardListeners() {
    document.querySelectorAll('.product-card').forEach(card => {
        card.addEventListener('click', function(e) {
            // On marketplace, clicking the card always goes to product detail page.
            // Buy / wishlist actions were removed from the card and are available on product page.
            const productId = this.dataset.productId;
            if (productId) {
                window.location.href = `/NexusFigure/pages/product.php?id=${productId}`;
            }
        });
    });
}

function showEmptyState(message) {
    const productGrid = document.getElementById('productGrid');
    productGrid.innerHTML = `
        <div class="empty-state" style="grid-column: 1 / -1;">
            <h3>📦 ${message}</h3>
            <p>Coba kata kunci atau filter lain</p>
        </div>
    `;
}

function quickAddToCart(event, productId) {
    event.preventDefault();
    event.stopPropagation();
    
    fetch('/NexusFigure/api/add_to_cart.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        credentials: 'include',
        body: JSON.stringify({
            id_produk: productId,
            quantity: 1
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('✅ Produk ditambahkan ke cart!');
            updateCartBadge();
        } else {
            showNotification('❌ ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('❌ Terjadi kesalahan');
    });
}

function quickAddToWishlist(event, productId) {
    event.preventDefault();
    event.stopPropagation();
    
    fetch('/NexusFigure/api/add_to_wishlist.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        credentials: 'include',
        body: JSON.stringify({
            id_produk: productId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('✅ Ditambahkan ke wishlist!');
        } else {
            showNotification('❌ ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('❌ Terjadi kesalahan');
    });
}

function updateCartBadge() {
    fetch('/NexusFigure/api/get_cart_count.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const badge = document.getElementById('cartBadge');
                if (badge) {
                    badge.textContent = data.count;
                    if (data.count === 0) {
                        badge.style.display = 'none';
                    } else {
                        badge.style.display = 'flex';
                    }
                }
            }
        })
        .catch(error => console.error('Error:', error));
}

function showNotification(message) {
    const notification = document.createElement('div');
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        background: #8b6f47;
        color: #ffffff;
        padding: 15px 25px;
        border-radius: 10px;
        box-shadow: 0 5px 20px rgba(139, 111, 71, 0.3);
        z-index: 9999;
        animation: slideIn 0.3s ease;
        font-weight: 600;
    `;
    notification.textContent = message;
    document.body.appendChild(notification);

    setTimeout(() => {
        notification.style.animation = 'slideOut 0.3s ease';
        setTimeout(() => notification.remove(), 300);
    }, 3000);
}

function formatPrice(price) {
    return new Intl.NumberFormat('id-ID').format(price);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}