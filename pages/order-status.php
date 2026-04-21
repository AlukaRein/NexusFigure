<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: /NexusFigure/Account/login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? $_SESSION['full_name'] ?? '';
$userEmail = $_SESSION['user_email'] ?? '';

include '../db.php';
$conn = get_db_connection();

// Get order ID from URL
$orderId = intval($_GET['id'] ?? 0);

if ($orderId <= 0) {
    header("Location: /NexusFigure/pages/purchase-history.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Status Pesanan - Nexus Figura Shop</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 25px 30px;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: #2c3e50;
            font-size: 32px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .back-btn {
            padding: 12px 25px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
            text-decoration: none;
            border-radius: 15px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 111, 71, 0.3);
        }

        .order-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }

        .order-header {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .order-number {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .order-date {
            font-size: 16px;
            opacity: 0.9;
        }

        .status-section {
            padding: 30px;
            text-align: center;
        }

        .status-badge {
            display: inline-block;
            padding: 15px 30px;
            border-radius: 25px;
            font-weight: 700;
            font-size: 18px;
            margin-bottom: 20px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .status-timeline {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 30px 0;
            position: relative;
        }

        .timeline-line {
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 4px;
            background: #e0e0e0;
            z-index: 1;
        }

        .timeline-progress {
            position: absolute;
            top: 50%;
            left: 0;
            height: 4px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            z-index: 2;
            transition: width 0.5s ease;
        }

        .timeline-step {
            background: white;
            border: 4px solid #e0e0e0;
            border-radius: 50%;
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 3;
            transition: all 0.3s ease;
        }

        .timeline-step.active {
            border-color: #8b6f47;
            background: #8b6f47;
            color: white;
        }

        .timeline-step.completed {
            border-color: #2e7d32;
            background: #2e7d32;
            color: white;
        }

        .timeline-label {
            position: absolute;
            top: 70px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 12px;
            font-weight: 600;
            text-align: center;
            white-space: nowrap;
        }

        .products-section {
            padding: 30px;
            border-top: 2px solid #f0f0f0;
        }

        .products-section h3 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .product-item {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }

        .product-item:hover {
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .product-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
        }

        .product-info {
            flex: 1;
        }

        .product-name {
            font-weight: 700;
            color: #2c3e50;
            font-size: 16px;
            margin-bottom: 5px;
        }

        .product-price {
            color: #8b6f47;
            font-weight: 600;
            font-size: 14px;
        }

        .product-quantity {
            color: #6c757d;
            font-size: 14px;
        }

        .rating-section {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .rating-display {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .star {
            color: #ffc107;
            font-size: 16px;
        }

        .star.empty {
            color: #e9ecef;
        }

        .rate-btn {
            padding: 8px 16px;
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 12px;
        }

        .rate-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 10px rgba(139, 111, 71, 0.3);
        }

        .rate-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .total-section {
            padding: 30px;
            border-top: 2px solid #f0f0f0;
            background: #f8f9fa;
            text-align: right;
        }

        .total-amount {
            font-size: 24px;
            font-weight: 700;
            color: #2c3e50;
        }

        .actions-section {
            padding: 30px;
            border-top: 2px solid #f0f0f0;
            display: flex;
            justify-content: center;
            gap: 15px;
        }

        .action-btn {
            padding: 12px 25px;
            border: none;
            border-radius: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-cancel {
            background: linear-gradient(135deg, #f44336, #d32f2f);
            color: white;
        }

        .btn-cancel:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(244, 67, 54, 0.3);
        }

        .btn-reorder {
            background: linear-gradient(135deg, #4caf50, #2e7d32);
            color: white;
        }

        .btn-reorder:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(76, 175, 80, 0.3);
        }

        /* Rating Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 20px;
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .modal-header h2 {
            color: #2c3e50;
            margin-bottom: 10px;
        }

        .rating-stars {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin: 20px 0;
        }

        .rating-star {
            font-size: 32px;
            color: #e9ecef;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .rating-star:hover,
        .rating-star.active {
            color: #ffc107;
            transform: scale(1.1);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            resize: vertical;
            min-height: 100px;
        }

        .form-control:focus {
            outline: none;
            border-color: #8b6f47;
            box-shadow: 0 0 0 3px rgba(139, 111, 71, 0.1);
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 25px;
        }

        .btn-submit {
            background: linear-gradient(135deg, #8b6f47 0%, #a68968 100%);
            color: white;
        }

        .btn-cancel-modal {
            background: #6c757d;
            color: white;
        }

        .loading {
            text-align: center;
            padding: 50px;
            color: #6c757d;
        }

        .error {
            text-align: center;
            padding: 50px;
            color: #e74c3c;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }

            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
                padding: 20px;
            }

            .status-timeline {
                flex-direction: column;
                gap: 30px;
            }

            .timeline-line,
            .timeline-progress {
                display: none;
            }

            .product-item {
                flex-direction: column;
                text-align: center;
            }

            .actions-section {
                flex-direction: column;
            }

            .modal-content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-receipt"></i> Status Pesanan</h1>
            <a href="/NexusFigure/pages/purchase-history.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>

        <div id="orderContent" class="loading">
            <i class="fas fa-spinner fa-spin" style="font-size: 48px;"></i>
            <p>Memuat data pesanan...</p>
        </div>
    </div>

    <!-- Rating Modal -->
    <div id="ratingModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Berikan Rating</h2>
                <p id="ratingProductName"></p>
            </div>
            <form id="ratingForm">
                <input type="hidden" id="ratingOrderId" name="order_id">
                <input type="hidden" id="ratingProductId" name="product_id">
                <input type="hidden" id="ratingValue" name="rating" value="0">
                
                <div class="form-group">
                    <label>Rating:</label>
                    <div class="rating-stars">
                        <i class="fas fa-star rating-star" data-rating="1"></i>
                        <i class="fas fa-star rating-star" data-rating="2"></i>
                        <i class="fas fa-star rating-star" data-rating="3"></i>
                        <i class="fas fa-star rating-star" data-rating="4"></i>
                        <i class="fas fa-star rating-star" data-rating="5"></i>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="reviewText">Review (Opsional):</label>
                    <textarea id="reviewText" name="review" class="form-control" placeholder="Bagikan pengalaman Anda dengan produk ini..."></textarea>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="action-btn btn-cancel-modal" onclick="closeRatingModal()">Batal</button>
                    <button type="submit" class="action-btn btn-submit">Kirim Rating</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currentOrderData = null;

        // Load order data
        async function loadOrderData() {
            try {
                const orderId = <?php echo $orderId; ?>;
                const response = await fetch(`/NexusFigure/API/get_order_status.php?order_id=${orderId}`);
                const data = await response.json();
                
                if (data.success) {
                    currentOrderData = data;
                    displayOrderData(data);
                } else {
                    document.getElementById('orderContent').innerHTML = `
                        <div class="error">
                            <i class="fas fa-exclamation-triangle" style="font-size: 48px;"></i>
                            <h3>Error</h3>
                            <p>${data.message}</p>
                        </div>
                    `;
                }
            } catch (error) {
                document.getElementById('orderContent').innerHTML = `
                    <div class="error">
                        <i class="fas fa-exclamation-triangle" style="font-size: 48px;"></i>
                        <h3>Error</h3>
                        <p>Gagal memuat data pesanan</p>
                    </div>
                `;
            }
        }

        function displayOrderData(data) {
            const order = data.order;
            const products = data.products;
            
            // Calculate timeline progress
            const statusSteps = ['pending', 'processing', 'shipped', 'delivered'];
            const currentStepIndex = statusSteps.indexOf(order.order_status);
            const progressWidth = currentStepIndex >= 0 ? ((currentStepIndex + 1) / statusSteps.length) * 100 : 0;
            
            const html = `
                <div class="order-card">
                    <div class="order-header">
                        <div class="order-number">Order #${order.order_number || order.id_order}</div>
                        <div class="order-date">Dibuat pada ${order.created_at_formatted}</div>
                    </div>
                    
                    <div class="status-section">
                        <div class="status-badge" style="background-color: ${order.order_status_color}; color: white;">
                            ${order.order_status_text}
                        </div>
                        
                        <div class="status-timeline">
                            <div class="timeline-line"></div>
                            <div class="timeline-progress" style="width: ${progressWidth}%"></div>
                            
                            <div class="timeline-step ${order.order_status === 'pending' ? 'active' : (currentStepIndex > 0 ? 'completed' : '')}">
                                <i class="fas fa-clock"></i>
                                <div class="timeline-label">Menunggu</div>
                            </div>
                            
                            <div class="timeline-step ${order.order_status === 'processing' ? 'active' : (currentStepIndex > 1 ? 'completed' : '')}">
                                <i class="fas fa-cog"></i>
                                <div class="timeline-label">Diproses</div>
                            </div>
                            
                            <div class="timeline-step ${order.order_status === 'shipped' ? 'active' : (currentStepIndex > 2 ? 'completed' : '')}">
                                <i class="fas fa-truck"></i>
                                <div class="timeline-label">Dikirim</div>
                            </div>
                            
                            <div class="timeline-step ${order.order_status === 'delivered' ? 'active' : ''}">
                                <i class="fas fa-check"></i>
                                <div class="timeline-label">Selesai</div>
                            </div>
                        </div>
                        
                        <p style="color: #6c757d; margin-top: 20px;">
                            Terakhir diupdate: ${order.updated_at_formatted}
                        </p>
                    </div>
                    
                    <div class="products-section">
                        <h3><i class="fas fa-box"></i> Produk yang Dipesan</h3>
                        ${products.map(product => `
                            <div class="product-item">
                                <img src="${product.gambar || '/NexusFigure/images/no-image.png'}" 
                                     alt="${product.nama_produk}" 
                                     class="product-image"
                                     onerror="this.src='/NexusFigure/images/no-image.png'">
                                <div class="product-info">
                                    <div class="product-name">${product.nama_produk}</div>
                                    <div class="product-price">Rp ${parseInt(product.harga).toLocaleString('id-ID')}</div>
                                    <div class="product-quantity">Jumlah: ${product.quantity}</div>
                                </div>
                                <div class="rating-section">
                                    ${product.rating ? `
                                        <div class="rating-display">
                                            ${[1,2,3,4,5].map(i => `
                                                <i class="fas fa-star star ${i <= product.rating ? '' : 'empty'}"></i>
                                            `).join('')}
                                            <span style="margin-left: 8px; font-weight: 600;">${product.rating}/5</span>
                                        </div>
                                    ` : (order.can_rate ? `
                                        <button class="rate-btn" onclick="openRatingModal(${product.id_produk}, '${product.nama_produk}')">
                                            <i class="fas fa-star"></i> Beri Rating
                                        </button>
                                    ` : '')}
                                </div>
                            </div>
                        `).join('')}
                    </div>
                    
                    <div class="total-section">
                        <div class="total-amount">
                            Total: ${order.total_price_formatted}
                        </div>
                    </div>
                    
                    ${(order.can_cancel || order.order_status === 'delivered') ? `
                        <div class="actions-section">
                            ${order.can_cancel ? `
                                <button class="action-btn btn-cancel" onclick="cancelOrder()">
                                    <i class="fas fa-times"></i> Batalkan Pesanan
                                </button>
                            ` : ''}
                            ${order.order_status === 'delivered' ? `
                                <a href="/NexusFigure/pages/marketplace.php" class="action-btn btn-reorder">
                                    <i class="fas fa-redo"></i> Pesan Lagi
                                </a>
                            ` : ''}
                        </div>
                    ` : ''}
                </div>
            `;
            
            document.getElementById('orderContent').innerHTML = html;
        }

        // Rating functionality
        function openRatingModal(productId, productName) {
            document.getElementById('ratingOrderId').value = currentOrderData.order.id_order;
            document.getElementById('ratingProductId').value = productId;
            document.getElementById('ratingProductName').textContent = productName;
            document.getElementById('ratingValue').value = 0;
            document.getElementById('reviewText').value = '';
            
            // Reset stars
            document.querySelectorAll('.rating-star').forEach(star => {
                star.classList.remove('active');
            });
            
            document.getElementById('ratingModal').style.display = 'flex';
        }

        function closeRatingModal() {
            document.getElementById('ratingModal').style.display = 'none';
        }

        // Star rating interaction
        document.querySelectorAll('.rating-star').forEach(star => {
            star.addEventListener('click', function() {
                const rating = parseInt(this.dataset.rating);
                document.getElementById('ratingValue').value = rating;
                
                document.querySelectorAll('.rating-star').forEach((s, index) => {
                    if (index < rating) {
                        s.classList.add('active');
                    } else {
                        s.classList.remove('active');
                    }
                });
            });
        });

        // Submit rating
        document.getElementById('ratingForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const rating = parseInt(formData.get('rating'));
            
            if (rating === 0) {
                alert('Silakan pilih rating terlebih dahulu');
                return;
            }
            
            try {
                const response = await fetch('/NexusFigure/API/add_rating.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert('Rating berhasil ditambahkan!');
                    closeRatingModal();
                    loadOrderData(); // Reload to show the rating
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Gagal mengirim rating');
            }
        });

        // Cancel order function
        async function cancelOrder() {
            if (!confirm('Apakah Anda yakin ingin membatalkan pesanan ini?')) {
                return;
            }
            
            const reason = prompt('Alasan pembatalan (opsional):');
            if (reason === null) return; // User clicked cancel
            
            try {
                const response = await fetch('/NexusFigure/API/cancel_order.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `order_id=${currentOrderData.order.id_order}&reason=${encodeURIComponent(reason)}`
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert('Permintaan pembatalan berhasil dikirim!');
                    loadOrderData(); // Reload to show updated status
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Gagal membatalkan pesanan');
            }
        }

        // Close modal when clicking outside
        window.addEventListener('click', function(e) {
            const modal = document.getElementById('ratingModal');
            if (e.target === modal) {
                closeRatingModal();
            }
        });

        // Load data when page loads
        document.addEventListener('DOMContentLoaded', loadOrderData);
    </script>
</body>
</html>

<?php $conn->close(); ?>