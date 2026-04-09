<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$message = '';

// Handle inventory adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $product_id = intval($_POST['product_id']);
    $adjustment_qty = intval($_POST['adjustment_qty']);
    $notes = trim($_POST['notes'] ?? '');
    
    // Get current quantity
    $stmt = $conn->prepare("SELECT quantity FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $quantity_before = $product['quantity'];
    $quantity_after = $quantity_before + $adjustment_qty;
    
    // Update product quantity
    $stmt = $conn->prepare("UPDATE products SET quantity = ? WHERE id = ?");
    $stmt->bind_param("ii", $quantity_after, $product_id);
    
    if ($stmt->execute()) {
        // Log the inventory change
        $action_type = ($adjustment_qty > 0) ? 'restock' : 'adjustment';
        $stmt = $conn->prepare("INSERT INTO inventory_log (product_id, quantity_before, quantity_after, action, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiissi", $product_id, $quantity_before, $quantity_after, $action_type, $notes, $_SESSION['user_id']);
        $stmt->execute();
        
        $message = 'Inventory adjusted successfully!';
    }
}

// Get low stock items
$low_stock = $conn->query("SELECT * FROM products WHERE quantity <= reorder_level ORDER BY quantity ASC");

// Get all products
$products = $conn->query("SELECT * FROM products ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory - DND's Pharmacy POS</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --primary-dark: #5a67d8;
            --secondary: #764ba2;
            --success: #48bb78;
            --warning: #ed8936;
            --danger: #f56565;
            --dark: #2d3748;
            --light: #f7fafc;
            --gray-100: #f8fafc;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e0;
            --gray-600: #718096;
            --gray-800: #2d3748;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #2d3748;
        }
        
        .navbar {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            color: var(--gray-800);
            padding: 0;
            margin: 0;
            box-shadow: var(--shadow-lg);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .navbar-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .navbar h2 {
            font-size: 24px;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .navbar-menu {
            list-style: none;
            display: flex;
            gap: 2px;
            align-items: center;
            margin: 0;
        }
        
        .navbar-menu a {
            color: var(--gray-800);
            text-decoration: none;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            border-radius: 12px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .navbar-menu a::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            transition: left 0.5s;
        }
        
        .navbar-menu a:hover::before {
            left: 100%;
        }
        
        .navbar-menu a:hover {
            background: rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .navbar-menu a.logout {
            background: linear-gradient(135deg, var(--danger), #e53e3e);
            color: white;
            margin-left: 10px;
        }
        
        .navbar-menu a.logout:hover {
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 25px rgba(245, 101, 101, 0.4);
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: 30px;
            border-radius: 24px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
            text-align: center;
        }
        
        .header h1 {
            color: var(--gray-800);
            font-size: 36px;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }
        
        .alert {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: 20px 24px;
            border-radius: 16px;
            margin-bottom: 24px;
            box-shadow: var(--shadow);
            border: 1px solid rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideInDown 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .alert-success {
            border-left: 5px solid var(--success);
        }
        
        .alert i {
            font-size: 20px;
            color: var(--success);
        }
        
        .content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
        
        .card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: 30px;
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }
        
        .card:hover {
            transform: translateY(-6px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.15);
        }
        
        .card h2 {
            color: var(--gray-800);
            margin-bottom: 24px;
            font-size: 24px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .form-group {
            margin-bottom: 24px;
            position: relative;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--gray-800);
            font-weight: 600;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid var(--gray-200);
            border-radius: 16px;
            font-size: 15px;
            font-weight: 500;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            color: var(--gray-800);
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }
        
        .btn-submit {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, var(--success), #38a169);
            color: white;
            border: none;
            border-radius: 16px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 8px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-submit::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.6s;
        }
        
        .btn-submit:hover::before {
            left: 100%;
        }
        
        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(72, 187, 120, 0.4);
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            font-size: 15px;
            background: transparent;
            margin-top: 12px;
        }
        
        .table th {
            background: rgba(102, 126, 234, 0.1);
            padding: 16px 20px;
            text-align: left;
            color: var(--primary);
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: none;
        }
        
        .table td {
            padding: 20px 20px;
            border-bottom: 1px solid var(--gray-200);
            transition: background 0.2s;
        }
        
        .table tr:hover {
            background: rgba(102, 126, 234, 0.05);
        }
        
        .table tr:last-child td {
            border-bottom: none;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-critical {
            background: linear-gradient(135deg, #fed7d7, #feb2b2);
            color: #c53030;
            box-shadow: 0 4px 12px rgba(245, 101, 101, 0.3);
            animation: pulse 2s infinite;
        }
        
        .status-low {
            background: linear-gradient(135deg, #fef5e7, #fde68a);
            color: #c05621;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }
        
        .product-count {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        /* Animations */
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        .card {
            animation: fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1) both;
        }
        
        .card:nth-child(1) { animation-delay: 0.1s; }
        .card:nth-child(2) { animation-delay: 0.2s; }
        
        @media (max-width: 768px) {
            .content {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .header {
                padding: 24px 20px;
            }
            
            .card {
                padding: 24px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="navbar">
        <div class="navbar-content">
            <h2>
                <i class="fas fa-pills"></i>
                DND's Pharmacy POS
            </h2>
            <div class="navbar-menu">
                <a href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
                <a href="sales.php">
                    <i class="fas fa-cash-register"></i>
                    Point of Sale
                </a>
                <a href="products.php">
                    <i class="fas fa-box"></i>
                    Products
                </a>
                <a href="inventory.php">
                    <i class="fas fa-warehouse"></i>
                    Inventory
                </a>
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    Reports
                </a>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="users.php">
                        <i class="fas fa-users"></i>
                        Users
                    </a>
                <?php endif; ?>
                <a href="logout.php" class="logout">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <div class="header">
            <h1>
                <i class="fas fa-warehouse"></i>
                Inventory Management
            </h1>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <div><?php echo htmlspecialchars($message); ?></div>
            </div>
        <?php endif; ?>
        
        <div class="content">
            <div class="card">
                <h2>
                                        <i class="fas fa-sync-alt"></i>
                    Adjust Inventory
                </h2>
                
                <form method="POST" action="">
                    <input type="hidden" name="action" value="adjust">
                    
                    <div class="form-group">
                        <label for="product_id">
                            <i class="fas fa-box"></i>
                            Product *
                        </label>
                        <select name="product_id" id="product_id" required>
                            <option value="">Select a product</option>
                            <?php 
                            $products->data_seek(0);
                            while ($product = $products->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $product['id']; ?>" 
                                        data-current-stock="<?php echo $product['quantity']; ?>">
                                    <?php echo htmlspecialchars($product['name']); ?> 
                                    <span style="opacity: 0.7;">(Stock: <?php echo $product['quantity']; ?>)</span>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="adjustment_qty">
                            <i class="fas fa-plus-minus"></i>
                            Adjustment Quantity *
                        </label>
                        <input type="number" 
                               name="adjustment_qty" 
                               id="adjustment_qty" 
                               required 
                               placeholder="Enter quantity (positive to add, negative to remove)"
                               step="any">
                        <small style="color: var(--gray-600); font-size: 13px; margin-top: 4px; display: block;">
                            💡 Positive = Restock | Negative = Remove
                        </small>
                    </div>
                    
                    <div class="form-group">
                        <label for="notes">
                            <i class="fas fa-note-sticky"></i>
                            Notes (Optional)
                        </label>
                        <textarea name="notes" 
                                  id="notes" 
                                  placeholder="Reason for adjustment (e.g., 'Restock from supplier', 'Damaged goods', etc.)..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-check"></i>
                        Apply Adjustment
                    </button>
                </form>
            </div>
            
            <div class="card">
                <h2>
                    <i class="fas fa-exclamation-triangle"></i>
                    Low Stock Alert 
                    <span class="product-count">
                        <i class="fas fa-boxes"></i>
                        <?php echo $low_stock->num_rows; ?>
                    </span>
                </h2>
                
                <div style="height: 400px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th><i class="fas fa-capsules"></i> Product</th>
                                <th><i class="fas fa-layer-group"></i> Current</th>
                                <th><i class="fas fa-level-down-alt"></i> Reorder</th>
                                <th><i class="fas fa-flag"></i> Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $low_stock->data_seek(0);
                            if ($low_stock->num_rows === 0) {
                            ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--gray-500); padding: 60px; font-size: 16px;">
                                        <i class="fas fa-check-circle" style="font-size: 64px; margin-bottom: 16px; color: var(--success);"></i>
                                        <div style="font-weight: 600; margin-bottom: 8px;">All Good!</div>
                                        <div>All products are adequately stocked ✅</div>
                                    </td>
                                </tr>
                            <?php 
                            } else {
                                while ($product = $low_stock->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td style="font-weight: 600; color: var(--gray-800);">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <div style="width: 48px; height: 48px; background: linear-gradient(135deg, var(--warning), #f6ad55); 
                                                        border-radius: 12px; display: flex; align-items: center; justify-content: center; 
                                                        color: white; font-weight: 700; font-size: 16px;">
                                                ⚠️
                                            </div>
                                            <?php echo htmlspecialchars($product['name']); ?>
                                        </div>
                                    </td>
                                    <td style="font-size: 20px; font-weight: 700; color: var(--warning);">
                                        <?php echo $product['quantity']; ?>
                                    </td>
                                    <td style="color: var(--gray-600); font-weight: 500;">
                                        <?php echo $product['reorder_level']; ?>
                                    </td>
                                    <td>
                                        <?php if ($product['quantity'] === 0): ?>
                                            <span class="status-badge status-critical">
                                                <i class="fas fa-times-circle"></i>
                                                OUT OF STOCK
                                            </span>
                                        <?php elseif ($product['quantity'] <= ($product['reorder_level'] * 0.5)): ?>
                                            <span class="status-badge status-critical">
                                                <i class="fas fa-exclamation-circle"></i>
                                                CRITICAL
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-low">
                                                <i class="fas fa-exclamation-triangle"></i>
                                                LOW STOCK
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php 
                                endwhile;
                            } 
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Enhanced form interactions
        document.addEventListener('DOMContentLoaded', function() {
            const productSelect = document.getElementById('product_id');
            const adjustmentInput = document.getElementById('adjustment_qty');
            
            // Live preview of adjustment
            productSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                const currentStock = selectedOption.dataset.currentStock;
                if (currentStock !== undefined) {
                    adjustmentInput.title = `Current stock: ${currentStock}`;
                }
            });
            
            // Real-time adjustment preview
            adjustmentInput.addEventListener('input', function() {
                const productId = productSelect.value;
                const adjustment = parseFloat(this.value) || 0;
                
                if (productId && adjustment !== 0) {
                    // Add visual feedback
                    this.style.background = adjustment > 0 
                        ? 'linear-gradient(135deg, #d4edda, #c3e6cb)'
                        : 'linear-gradient(135deg, #f8d7da, #f5c6cb)';
                } else {
                    this.style.background = '';
                }
            });
            
            // Auto-hide success message
            const alert = document.querySelector('.alert');
            if (alert) {
                setTimeout(() => {
                    alert.style.transition = 'all 0.4s';
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-20px)';
                    setTimeout(() => alert.remove(), 400);
                }, 5000);
            }
        });
    </script>
</body>
</html>