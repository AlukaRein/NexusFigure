// Rating Component untuk Marketplace
class ProductRating {
    constructor(productId, containerId) {
        this.productId = productId;
        this.container = document.getElementById(containerId);
        this.data = null;
        
        if (!this.container) {
            console.error('Rating container not found:', containerId);
            return;
        }
        
        this.loadRatings();
    }
    
    async loadRatings() {
        try {
            const response = await fetch(`/NexusFigure/API/get_product_ratings.php?product_id=${this.productId}`);
            const data = await response.json();
            
            if (data.success) {
                this.data = data;
                this.render();
            } else {
                this.renderError(data.message);
            }
        } catch (error) {
            console.error('Error loading ratings:', error);
            this.renderError('Gagal memuat rating');
        }
    }
    
    render() {
        if (!this.data || this.data.stats.total_reviews === 0) {
            this.renderNoRatings();
            return;
        }
        
        const stats = this.data.stats;
        const reviews = this.data.reviews;
        
        this.container.innerHTML = `
            <div class="rating-summary">
                <div class="rating-overview">
                    <div class="avg-rating">
                        <span class="rating-number">${stats.avg_rating}</span>
                        <div class="rating-stars">
                            ${this.renderStars(stats.avg_rating)}
                        </div>
                        <span class="rating-count">(${stats.total_reviews} review${stats.total_reviews > 1 ? 's' : ''})</span>
                    </div>
                </div>
                
                <div class="rating-distribution">
                    ${this.renderDistribution(stats.rating_distribution, stats.total_reviews)}
                </div>
            </div>
            
            <div class="reviews-list">
                <h4>Review Pelanggan</h4>
                ${reviews.length > 0 ? reviews.map(review => this.renderReview(review)).join('') : '<p>Belum ada review.</p>'}
            </div>
        `;
        
        this.addStyles();
    }
    
    renderNoRatings() {
        this.container.innerHTML = `
            <div class="no-ratings">
                <div class="rating-stars">
                    ${this.renderStars(0)}
                </div>
                <span class="no-rating-text">Belum ada rating</span>
            </div>
        `;
        this.addStyles();
    }
    
    renderError(message) {
        this.container.innerHTML = `
            <div class="rating-error">
                <i class="fas fa-exclamation-triangle"></i>
                <span>${message}</span>
            </div>
        `;
        this.addStyles();
    }
    
    renderStars(rating, size = 'normal') {
        const fullStars = Math.floor(rating);
        const hasHalfStar = rating % 1 >= 0.5;
        const emptyStars = 5 - fullStars - (hasHalfStar ? 1 : 0);
        
        let stars = '';
        
        // Full stars
        for (let i = 0; i < fullStars; i++) {
            stars += `<i class="fas fa-star star-filled ${size}"></i>`;
        }
        
        // Half star
        if (hasHalfStar) {
            stars += `<i class="fas fa-star-half-alt star-half ${size}"></i>`;
        }
        
        // Empty stars
        for (let i = 0; i < emptyStars; i++) {
            stars += `<i class="far fa-star star-empty ${size}"></i>`;
        }
        
        return stars;
    }
    
    renderDistribution(distribution, total) {
        let html = '';
        
        for (let i = 5; i >= 1; i--) {
            const count = distribution[i] || 0;
            const percentage = total > 0 ? (count / total) * 100 : 0;
            
            html += `
                <div class="rating-bar">
                    <span class="rating-label">${i} <i class="fas fa-star"></i></span>
                    <div class="bar-container">
                        <div class="bar-fill" style="width: ${percentage}%"></div>
                    </div>
                    <span class="rating-count">${count}</span>
                </div>
            `;
        }
        
        return html;
    }
    
    renderReview(review) {
        return `
            <div class="review-item">
                <div class="review-header">
                    <div class="reviewer-info">
                        <span class="reviewer-name">${this.escapeHtml(review.customer_name)}</span>
                        <span class="review-date">${review.created_at_formatted}</span>
                    </div>
                    <div class="review-rating">
                        ${this.renderStars(review.rating, 'small')}
                    </div>
                </div>
                ${review.review ? `<div class="review-text">${this.escapeHtml(review.review)}</div>` : ''}
            </div>
        `;
    }
    
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    addStyles() {
        if (document.getElementById('rating-component-styles')) return;
        
        const styles = `
            <style id="rating-component-styles">
                .rating-summary {
                    background: #f8f9fa;
                    padding: 20px;
                    border-radius: 10px;
                    margin-bottom: 20px;
                }
                
                .rating-overview {
                    display: flex;
                    align-items: center;
                    margin-bottom: 15px;
                }
                
                .avg-rating {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }
                
                .rating-number {
                    font-size: 32px;
                    font-weight: bold;
                    color: #8b6f47;
                }
                
                .rating-stars {
                    display: flex;
                    gap: 2px;
                }
                
                .rating-stars i {
                    font-size: 16px;
                }
                
                .rating-stars i.small {
                    font-size: 14px;
                }
                
                .star-filled {
                    color: #ffc107;
                }
                
                .star-half {
                    color: #ffc107;
                }
                
                .star-empty {
                    color: #e9ecef;
                }
                
                .rating-count {
                    color: #666;
                    font-size: 14px;
                }
                
                .rating-distribution {
                    display: flex;
                    flex-direction: column;
                    gap: 5px;
                }
                
                .rating-bar {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    font-size: 14px;
                }
                
                .rating-label {
                    width: 40px;
                    display: flex;
                    align-items: center;
                    gap: 3px;
                    color: #666;
                }
                
                .rating-label i {
                    font-size: 12px;
                    color: #ffc107;
                }
                
                .bar-container {
                    flex: 1;
                    height: 8px;
                    background: #e9ecef;
                    border-radius: 4px;
                    overflow: hidden;
                }
                
                .bar-fill {
                    height: 100%;
                    background: linear-gradient(135deg, #ffc107, #ff9800);
                    transition: width 0.3s ease;
                }
                
                .reviews-list h4 {
                    color: #2c3e50;
                    margin-bottom: 15px;
                    font-size: 18px;
                }
                
                .review-item {
                    border-bottom: 1px solid #e9ecef;
                    padding: 15px 0;
                }
                
                .review-item:last-child {
                    border-bottom: none;
                }
                
                .review-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 8px;
                }
                
                .reviewer-info {
                    display: flex;
                    flex-direction: column;
                    gap: 3px;
                }
                
                .reviewer-name {
                    font-weight: 600;
                    color: #2c3e50;
                }
                
                .review-date {
                    font-size: 12px;
                    color: #666;
                }
                
                .review-text {
                    color: #495057;
                    line-height: 1.5;
                    font-style: italic;
                }
                
                .no-ratings {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    padding: 10px 0;
                }
                
                .no-rating-text {
                    color: #666;
                    font-size: 14px;
                }
                
                .rating-error {
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    color: #dc3545;
                    padding: 10px;
                    background: #f8d7da;
                    border-radius: 5px;
                }
                
                @media (max-width: 768px) {
                    .rating-summary {
                        padding: 15px;
                    }
                    
                    .rating-number {
                        font-size: 24px;
                    }
                    
                    .review-header {
                        flex-direction: column;
                        align-items: flex-start;
                        gap: 8px;
                    }
                }
            </style>
        `;
        
        document.head.insertAdjacentHTML('beforeend', styles);
    }
}

// Simple rating display untuk product cards
function renderSimpleRating(avgRating, totalReviews) {
    if (totalReviews === 0) {
        return `
            <div class="simple-rating">
                <div class="rating-stars">
                    <i class="far fa-star"></i>
                    <i class="far fa-star"></i>
                    <i class="far fa-star"></i>
                    <i class="far fa-star"></i>
                    <i class="far fa-star"></i>
                </div>
                <span class="rating-text">Belum ada rating</span>
            </div>
        `;
    }
    
    const fullStars = Math.floor(avgRating);
    const hasHalfStar = avgRating % 1 >= 0.5;
    const emptyStars = 5 - fullStars - (hasHalfStar ? 1 : 0);
    
    let stars = '';
    
    // Full stars
    for (let i = 0; i < fullStars; i++) {
        stars += '<i class="fas fa-star" style="color: #ffc107;"></i>';
    }
    
    // Half star
    if (hasHalfStar) {
        stars += '<i class="fas fa-star-half-alt" style="color: #ffc107;"></i>';
    }
    
    // Empty stars
    for (let i = 0; i < emptyStars; i++) {
        stars += '<i class="far fa-star" style="color: #e9ecef;"></i>';
    }
    
    return `
        <div class="simple-rating">
            <div class="rating-stars" style="display: flex; gap: 2px;">
                ${stars}
            </div>
            <span class="rating-text" style="margin-left: 8px; color: #666; font-size: 14px;">
                ${avgRating} (${totalReviews} review${totalReviews > 1 ? 's' : ''})
            </span>
        </div>
    `;
}

// Export untuk penggunaan global
window.ProductRating = ProductRating;
window.renderSimpleRating = renderSimpleRating;