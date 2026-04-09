<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get dashboard statistics
$stats = [];

// Total sales today
$today = date('Y-m-d');
$result = $conn->query("SELECT SUM(total_amount) as total FROM sales WHERE DATE(created_at) = '$today'");
$stats['today_sales'] = $result->fetch_assoc()['total'] ?? 0;

// Total transactions today
$result = $conn->query("SELECT COUNT(*) as count FROM sales WHERE DATE(created_at) = '$today'");
$stats['today_transactions'] = $result->fetch_assoc()['count'] ?? 0;

// Low stock products
$result = $conn->query("SELECT COUNT(*) as count FROM products WHERE quantity <= reorder_level");
$stats['low_stock'] = $result->fetch_assoc()['count'] ?? 0;

// Total products
$result = $conn->query("SELECT COUNT(*) as count FROM products");
$stats['total_products'] = $result->fetch_assoc()['count'] ?? 0;

// Recent sales
$recent_sales = $conn->query("SELECT s.*, u.full_name FROM sales s JOIN users u ON s.cashier_id = u.id ORDER BY s.created_at DESC LIMIT 5");

// Get welcome message based on role
$welcome_message = '';
if ($_SESSION['role'] === 'admin') {
    $welcome_message = 'Welcome, Admin';
} elseif ($_SESSION['role'] === 'cashier') {
    $welcome_message = 'Welcome, Cashier';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - DND's Pharmacy POS</title>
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .header-info h1 {
            color: var(--gray-800);
            margin-bottom: 8px;
            font-size: 32px;
            font-weight: 700;
        }
        
        .header-info p {
            color: var(--gray-600);
            font-size: 16px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .header-actions {
            display: flex;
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
            gap: 8px;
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
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger), #e53e3e);
            color: white;
        }
        
        .btn-danger:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(245, 101, 101, 0.4);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: 30px;
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
            position: relative;
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        
        .stat-card.warning::before {
            background: linear-gradient(90deg, var(--warning), #dd6b20);
        }
        
        .stat-card h3 {
            color: var(--gray-600);
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .stat-card .value {
            font-size: 40px;
            font-weight: 700;
            color: var(--primary);
            line-height: 1;
            margin-bottom: 4px;
        }
        
        .stat-card.warning .value {
            color: var(--warning);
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
        }
        
        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 40px rgba(0,0,0,0.12);
        }
        
        .card h2 {
            color: var(--gray-800);
            margin-bottom: 24px;
            font-size: 22px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            font-size: 15px;
            background: transparent;
        }
        
        .table th {
            background: rgba(102, 126, 234, 0.1);
            padding: 16px 12px;
            text-align: left;
            color: var(--primary);
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: none;
        }
        
        .table td {
            padding: 16px 12px;
            border-bottom: 1px solid var(--gray-200);
            transition: background 0.2s;
        }
        
        .table tr:hover {
            background: rgba(102, 126, 234, 0.05);
        }
        
        .table tr:last-child td {
            border-bottom: none;
        }
        
        .quick-actions {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        
        .quick-actions .btn {
            justify-content: center;
            padding: 16px;
            font-size: 15px;
        }
        
        /* Animations */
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
        
        .stat-card, .card, .header {
            animation: fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1) both;
        }
        
        .stat-card:nth-child(1) { animation-delay: 0.1s; }
        .stat-card:nth-child(2) { animation-delay: 0.2s; }
        .stat-card:nth-child(3) { animation-delay: 0.3s; }
        .stat-card:nth-child(4) { animation-delay: 0.4s; }
        
        @media (max-width: 768px) {
            .content {
                grid-template-columns: 1fr;
            }
            
            .navbar-menu {
                flex-wrap: wrap;
                gap: 8px;
            }
            
            .header {
                flex-direction: column;
                gap: 20px;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 16px;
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
            <div class="header-info">
                <h1><?php echo $welcome_message; ?></h1>
                <p>
                    <i class="fas fa-user-tag"></i>
                    Role: <?php echo ucfirst($_SESSION['role']); ?>
                </p>
            </div>
            <div class="header-actions">
                <a href="sales.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    New Sale
                </a>
                <a href="logout.php" class="btn btn-danger">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3>
                    <i class="fas fa-dollar-sign"></i>
                    Today's Sales
                </h3>
                <div class="value">₱<?php echo number_format($stats['today_sales'], 2); ?></div>
            </div>
            <div class="stat-card">
                <h3>
                    <i class="fas fa-receipt"></i>
                    Transactions
                </h3>
                <div class="value"><?php echo number_format($stats['today_transactions']); ?></div>
            </div>
            <div class="stat-card warning">
                <h3>
                    <i class="fas fa-exclamation-triangle"></i>
                    Low Stock Items
                </h3>
                <div class="value"><?php echo $stats['low_stock']; ?></div>
            </div>
            <div class="stat-card">
                <h3>
                    <i class="fas fa-boxes"></i>
                    Total Products
                </h3>
                <div class="value"><?php echo number_format($stats['total_products']); ?></div>
            </div>
        </div>
        
        <div class="content">
            <div class="card">
                <h2>
                    <i class="fas fa-clock"></i>
                    Recent Sales
                </h2>
                <table class="table">
                    <thead>
                        <tr>
                            <th><i class="fas fa-hashtag"></i>
                                                        Transaction ID</th>
                            <th><i class="fas fa-user"></i> Cashier</th>
                            <th><i class="fas fa-dollar-sign"></i> Amount</th>
                            <th><i class="fas fa-clock"></i> Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $recent_sales->data_seek(0); // Reset pointer
                        while ($row = $recent_sales->fetch_assoc()): 
                        ?>
                            <tr>
                                <td>
                                    <span style="background: linear-gradient(135deg, var(--primary), var(--secondary)); 
                                                 color: white; padding: 4px 12px; border-radius: 20px; 
                                                 font-size: 13px; font-weight: 600;">
                                        #<?php echo htmlspecialchars($row['transaction_id']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <div style="width: 36px; height: 36px; background: linear-gradient(135deg, var(--primary), var(--secondary)); 
                                                    border-radius: 50%; display: flex; align-items: center; justify-content: center; 
                                                    color: white; font-weight: 600; font-size: 14px;">
                                            <?php echo strtoupper(substr($row['full_name'], 0, 1)); ?>
                                        </div>
                                        <span><?php echo htmlspecialchars($row['full_name']); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <strong style="color: var(--primary); font-size: 16px;">
                                        ₱<?php echo number_format($row['total_amount'], 2); ?>
                                    </strong>
                                </td>
                                <td>
                                    <span style="color: var(--gray-600); font-weight: 500;">
                                        <?php echo date('H:i', strtotime($row['created_at'])); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        <?php if ($stats['today_transactions'] == 0): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; color: var(--gray-500); padding: 40px;">
                                    <i class="fas fa-inbox" style="font-size: 48px; margin-bottom: 16px; opacity: 0.5;"></i>
                                    <div>No sales today</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="card">
                <h2>
                    <i class="fas fa-bolt"></i>
                    Quick Actions
                </h2>
                <div class="quick-actions">
                    <a href="sales.php" class="btn btn-primary">
                        <i class="fas fa-cash-register"></i>
                        Process Sale
                    </a>
                    <a href="products.php" class="btn btn-primary">
                        <i class="fas fa-box"></i>
                        Manage Products
                    </a>
                    <a href="inventory.php" class="btn btn-primary">
                        <i class="fas fa-warehouse"></i>
                        Check Inventory
                    </a>
                    <a href="reports.php" class="btn btn-primary">
                        <i class="fas fa-chart-bar"></i>
                        View Reports
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Add subtle animations and interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Smooth scroll for anchor links
            const links = document.querySelectorAll('a[href^="#"]');
            links.forEach(link => {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth' });
                    }
                });
            });

            // Add pulse animation to low stock if > 0
            const lowStock = <?php echo $stats['low_stock']; ?>;
            if (lowStock > 0) {
                const lowStockCard = document.querySelector('.stat-card.warning');
                if (lowStockCard) {
                    lowStockCard.style.animation = 'pulse 2s infinite';
                }
            }

            // Add CSS for pulse animation
            const style = document.createElement('style');
            style.textContent = `
                @keyframes pulse {
                    0%, 100% { transform: translateY(0px); }
                    50% { transform: translateY(-2px); }
                }
            `;
            document.head.appendChild(style);
        });

        // PWA-like loading indicator
        window.addEventListener('load', function() {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s';
            setTimeout(() => {
                document.body.style.opacity = '1';
            }, 100);
        });
    </script>
</body>
</html>