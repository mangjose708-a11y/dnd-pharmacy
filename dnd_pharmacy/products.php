<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$message = '';
$action = $_GET['action'] ?? '';

// Handle add/edit product
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $barcode = trim($_POST['barcode'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $cost_price = floatval($_POST['cost_price'] ?? 0);
    $quantity = intval($_POST['quantity'] ?? 0);
    $reorder_level = intval($_POST['reorder_level'] ?? 10);
    $expiry_date = $_POST['expiry_date'] ?? null;
    $description = trim($_POST['description'] ?? '');
    
    if ($action === 'edit') {
        $product_id = intval($_GET['id'] ?? 0);
        $stmt = $conn->prepare("UPDATE products SET barcode=?, name=?, description=?, category=?, price=?, cost_price=?, quantity=?, reorder_level=?, expiry_date=? WHERE id=?");
        $stmt->bind_param("ssssdddii", $barcode, $name, $description, $category, $price, $cost_price, $quantity, $reorder_level, $expiry_date, $product_id);
        
        if ($stmt->execute()) {
            $message = 'Product updated successfully!';
        } else {
            $message = 'Error updating product: ' . $stmt->error;
        }
    } else {
        $stmt = $conn->prepare("INSERT INTO products (barcode, name, description, category, price, cost_price, quantity, reorder_level, expiry_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssdddii", $barcode, $name, $description, $category, $price, $cost_price, $quantity, $reorder_level, $expiry_date);
        
        if ($stmt->execute()) {
            $message = 'Product added successfully!';
        } else {
            $message = 'Error adding product: ' . $stmt->error;
        }
    }
}

// Get products
$products = $conn->query("SELECT * FROM products ORDER BY name");

// Get product for editing
$product_to_edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $product_id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM products WHERE id=?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product_to_edit = $stmt->get_result()->fetch_assoc();
}

// Get total count
$total_products = $conn->query("SELECT COUNT(*) as count FROM products")->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - DND's Pharmacy POS</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .header h1 {
            color: var(--gray-800);
            font-size: 32px;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .btn {
            padding: 14px 28px;
            border: none;
            border-radius: 16px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow);
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.6s;
        }
        
        .btn:hover::before {
            left: 100%;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(102, 126, 234, 0.4);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, var(--warning), #dd6b20);
            color: white;
            padding: 12px 20px;
            font-size: 14px;
        }
        
        .btn-warning:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(237, 137, 54, 0.4);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger), #e53e3e);
            color: white;
            padding: 10px 16px;
            font-size: 13px;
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
            grid-template-columns: 1fr 2fr;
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
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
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
        .form-group textarea,
        .form-group select {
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
        .form-group textarea:focus,
        .form-group select:focus {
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
            margin-top: 16px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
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
        
        .price-tag {
            background: linear-gradient(135deg, var(--success), #38a169);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .stock-badge {
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 600;
        }
        
        .stock-high { background: rgba(72, 187, 120, 0.2); color: var(--success); }
        .stock-low { background: rgba(245, 158, 11, 0.2); color: var(--warning); }
        .stock-out { background: rgba(245, 101, 101, 0.2); color: var(--danger); }
        
        .product-avatar {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 16px;
            flex-shrink: 0;
        }
        
        /* Animations */
        @keyframes slideInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .card { animation: fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1) both; }
        .card:nth-child(1) { animation-delay: 0.1s; }
        .card:nth-child(2) { animation-delay: 0.2s; }
        
        @media (max-width: 768px) {
            .content {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                text-align: center;
                gap: 20px;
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
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="sales.php">
                    <i class="fas fa-cash-register"></i> Point of Sale
                </a>
                <a href="products.php">
                    <i class="fas fa-boxes-stacked"></i> Products
                </a>
                <a href="inventory.php">
                    <i class="fas fa-warehouse"></i> Inventory
                </a>
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="users.php">
                        <i class="fas fa-users"></i> Users
                    </a>
                <?php endif; ?>
                <a href="logout.php" class="logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <div class="header">
            <h1>
                <i class="fas fa-<?php echo ($action === 'edit') ? 'edit' : 'box'; ?>"></i>
                <?php echo ($action === 'edit') ? 'Edit Product' : 'Products Management'; ?>
            </h1>
            <?php if ($action !== 'edit'): ?>
                <a href="products.php?action=edit" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    Add New Product
                </a>
            <?php endif; ?>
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
                    <i class="fas fa-<?php echo ($action === 'edit' && $product_to_edit) ? 'edit' : 'plus'; ?>"></i>
                    <?php echo ($action === 'edit' && $product_to_edit) ? 'Edit Product' : 'Add New Product'; ?>
                </h2>
                
                <form method="POST" action="<?php echo ($action === 'edit' && isset($_GET['id'])) ? '?action=edit&id=' . $_GET['id'] : ''; ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-tag"></i>
                                Product Name *
                            </label>
                            <input type="text" 
                                   name="name" 
                                   value="<?php echo htmlspecialchars($product_to_edit['name'] ?? ''); ?>" 
                                   required 
                                   placeholder="Enter product name">
                        </div>
                        <div class="form-group">
                            <label>
                                <i class="fas fa-barcode"></i>
                                Barcode
                            </label>
                            <input type="text" 
                                   name="barcode" 
                                   value="<?php echo htmlspecialchars($product_to_edit['barcode'] ?? ''); ?>"
                                   placeholder="Scan or enter barcode">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <i class="fas fa-align-left"></i>
                            Description
                        </label>
                        <textarea name="description" 
                                  placeholder="Product description, usage instructions..."><?php echo htmlspecialchars($product_to_edit['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-layer-group"></i>
                                Category
                            </label>
                            <input type="text" 
                                   name="category" 
                                   value="<?php echo htmlspecialchars($product_to_edit['category'] ?? ''); ?>"
                                   placeholder="e.g., Antibiotics, Pain Relief">
                        </div>
                        <div class="form-group">
                            <label>
                                <i class="fas fa-dollar-sign"></i>
                                Selling Price *
                            </label>
                            <input type="number" 
                                   name="price" 
                                   step="0.01" 
                                   value="<?php echo $product_to_edit['price'] ?? ''; ?>" 
                                   required 
                                   placeholder="0.00">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-coins"></i>
                                Cost Price
                            </label>
                            <input type="number" 
                                   name="cost_price" 
                                   step="0.01" 
                                   value="<?php echo $product_to_edit['cost_price'] ?? ''; ?>"
                                   placeholder="0.00">
                        </div>
                        <div class="form-group">
                            <label>
                                <i class="fas fa-layer-group"></i>
                                Quantity
                            </label>
                            <input type="number" 
                                   name="quantity" 
                                   value="<?php echo $product_to_edit['quantity'] ?? '0'; ?>"
                                   placeholder="0">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-level-down-alt"></i>
                                Reorder Level
                            </label>
                            <input type="number" 
                                   name="reorder_level" 
                                   value="<?php echo $product_to_edit['reorder_level'] ?? '10'; ?>"
                                   placeholder="10">
                        </div>
                        <div class="form-group">
                            <label>
                                <i class="fas fa-calendar-alt"></i>
                                Expiry Date
                            </label>
                            <input type="date" 
                                   name="expiry_date" 
                                   value="<?php echo $product_to_edit['expiry_date'] ?? ''; ?>">
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i>
                        <?php echo ($action === 'edit') ? 'Update Product' : 'Add Product'; ?>
                    </button>
                </form>
                
                <?php if ($action === 'edit' && $product_to_edit): ?>
                    <a href="products.php" class="btn btn-primary" style="width: 100%; margin-top: 16px;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Products
                    </a>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>
                    <i class="fas fa-list"></i>
                    Products List 
                    <span style="background: linear-gradient(135deg, var(--primary), var(--secondary)); 
                                                     color: white; padding: 8px 16px; border-radius: 20px; 
                                 font-weight: 600; font-size: 14px; display: inline-flex; 
                                 align-items: center; gap: 8px;">
                        <i class="fas fa-boxes"></i>
                        <?php echo $total_products; ?>
                    </span>
                </h2>
                
                <div style="height: 600px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th><i class="fas fa-barcode"></i> Barcode</th>
                                <th><i class="fas fa-capsules"></i> Name</th>
                                <th><i class="fas fa-layer-group"></i> Category</th>
                                <th><i class="fas fa-dollar-sign"></i> Price</th>
                                <th><i class="fas fa-hashtag"></i> Qty</th>
                                <th><i class="fas fa-cog"></i> Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $products->data_seek(0);
                            if ($total_products === 0): 
                            ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--gray-500); padding: 80px; font-size: 16px;">
                                        <i class="fas fa-box-open" style="font-size: 72px; margin-bottom: 20px; opacity: 0.5;"></i>
                                        <div style="font-weight: 600; margin-bottom: 8px;">No Products Yet</div>
                                        <div style="opacity: 0.8;">Add your first product using the form above</div>
                                    </td>
                                </tr>
                            <?php else: 
                                while ($product = $products->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td style="font-family: 'Courier New', monospace; font-weight: 600; color: var(--gray-700);">
                                        <?php echo htmlspecialchars($product['barcode'] ?? 'N/A'); ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <div class="product-avatar">
                                                <?php echo strtoupper(substr($product['name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div style="font-weight: 600; color: var(--gray-800); margin-bottom: 2px;">
                                                    <?php echo htmlspecialchars($product['name']); ?>
                                                </div>
                                                <?php if ($product['description']): ?>
                                                    <div style="font-size: 13px; color: var(--gray-500);">
                                                        <?php echo substr(htmlspecialchars($product['description']), 0, 50) . '...'; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="color: var(--gray-600); font-weight: 500;">
                                        <?php echo htmlspecialchars($product['category'] ?? 'General'); ?>
                                    </td>
                                    <td>
                                        <span class="price-tag">
                                            <i class="fas fa-tag"></i>
                                            ₱<?php echo number_format($product['price'], 2); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php 
                                        $qty = $product['quantity'];
                                        $statusClass = $qty === 0 ? 'stock-out' : ($qty <= $product['reorder_level'] ? 'stock-low' : 'stock-high');
                                        ?>
                                        <span class="stock-badge <?php echo $statusClass; ?>">
                                            <?php echo $qty; ?> 
                                            <i class="fas fa-<?php echo $qty === 0 ? 'times-circle' : ($qty <= $product['reorder_level'] ? 'exclamation-triangle' : ''); ?>"></i>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 8px;">
                                            <a href="?action=edit&id=<?php echo $product['id']; ?>" class="btn btn-warning">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Smart form enhancements
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form');
            const inputs = document.querySelectorAll('input, textarea, select');
            const priceInput = document.querySelector('input[name="price"]');
            const costInput = document.querySelector('input[name="cost_price"]');
            
            // Real-time price formatting
            priceInput?.addEventListener('input', function() {
                let value = parseFloat(this.value.replace(/[^\d.]/g, ''));
                if (!isNaN(value)) {
                    this.value = value.toFixed(2);
                    this.style.background = 'linear-gradient(135deg, #d4edda, #c3e6cb)';
                } else {
                    this.style.background = '';
                }
            });
            
            // Profit margin preview
            const updateProfit = () => {
                const price = parseFloat(priceInput?.value || 0);
                const cost = parseFloat(costInput?.value || 0);
                if (price > 0 && cost > 0) {
                    const margin = ((price - cost) / price * 100).toFixed(1);
                    priceInput.parentElement.style.position = 'relative';
                    // Could add tooltip here
                }
            };
            
            costInput?.addEventListener('input', updateProfit);
            priceInput?.addEventListener('input', updateProfit);
            
            // Auto-hide alert
            const alert = document.querySelector('.alert');
            if (alert) {
                setTimeout(() => {
                    alert.style.transition = 'all 0.4s';
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-20px)';
                    setTimeout(() => alert.remove(), 400);
                }, 4000);
            }
            
            // Form validation feedback
            inputs.forEach(input => {
                input.addEventListener('blur', function() {
                    if (this.value.trim() === '') {
                        this.style.borderColor = 'var(--danger)';
                    } else {
                        this.style.borderColor = 'var(--success)';
                    }
                });
            });
        });
    </script>
</body>
</html>