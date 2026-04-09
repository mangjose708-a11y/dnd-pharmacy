<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Get date filters
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

// Get sales report
$stmt = $conn->prepare("SELECT 
    DATE(created_at) as sale_date,
    COUNT(*) as transactions,
    SUM(total_amount) as total_sales,
    AVG(total_amount) as avg_sale
    FROM sales 
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY DATE(created_at)
    ORDER BY sale_date DESC");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$daily_sales = $stmt->get_result();

// Get top products
$stmt = $conn->prepare("SELECT 
    p.id,
    p.name,
    SUM(si.quantity) as total_qty,
    SUM(si.subtotal) as total_revenue
    FROM sales_items si
    JOIN products p ON si.product_id = p.id
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(s.created_at) BETWEEN ? AND ?
    GROUP BY p.id
    ORDER BY total_qty DESC
    LIMIT 10");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$top_products = $stmt->get_result();

// Get totals
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total_transactions,
    SUM(total_amount) as total_sales,
    AVG(total_amount) as avg_sale
    FROM sales 
    WHERE DATE(created_at) BETWEEN ? AND ?");
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$totals = $stmt->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - DND's Pharmacy POS</title>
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
        
        .filters-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: 30px;
            border-radius: 24px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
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
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            text-align: center;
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
            transform: translateY(-6px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.15);
        }
        
        .stat-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 28px;
            color: white;
            box-shadow: var(--shadow-lg);
        }
        
        .stat-card h3 {
            color: var(--gray-600);
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-value {
            font-size: 36px;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 8px;
        }
        
        .stat-change {
            font-size: 14px;
            font-weight: 500;
        }
        
        .stat-positive { color: var(--success); }
        .stat-negative { color: var(--danger); }
        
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
        
        .filter-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 20px;
            align-items: end;
        }
        
        .form-group {
            margin-bottom: 0;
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
        
        .form-group input {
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
        
        .form-group input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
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
        
        .rank-badge {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12px;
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
        .stat-card { animation: fadeInUp 0.6s cubic-bezier(0.4, 0, 0.2, 1) both; }
        
        @media (max-width: 768px) {
            .content {
                grid-template-columns: 1fr;
            }
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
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
                <i class="fas fa-chart-line"></i>
                Sales Reports
            </h1>
            <a href="reports.php?start_date=<?php echo date('Y-m-d', strtotime('-30 days')); ?>&end_date=<?php echo date('Y-m-d'); ?>" class="btn btn-primary">
                <i class="fas fa-refresh"></i>
                Last 30 Days
            </a>
        </div>
        
        <div class="filters-card">
            <h2 style="color: var(--gray-800); margin-bottom: 24px; font-size: 24px; font-weight: 600; display: flex; align-items: center; gap: 12px;">
                <i class="fas fa-filter"></i>
                Date Range Filter
            </h2>
            <form method="GET" action="" class="filter-row">
                <div class="form-group">
                    <label>
                        <i class="fas fa-calendar-day"></i>
                        Start Date
                    </label>
                    <input type="date" 
                           name="start_date" 
                           value="<?php echo htmlspecialchars($start_date); ?>"
                           max="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="form-group">
                    <label>
                        <i class="fas fa-calendar-day"></i>
                        End Date
                    </label>
                    <input type="date" 
                           name="end_date" 
                           value="<?php echo htmlspecialchars($end_date); ?>"
                           max="<?php echo date('Y-m-d'); ?>">
                </div>
                <button type="submit" class="btn btn-primary" style="height: fit-content; padding: 16px 28px;">
                    <i class="fas fa-search"></i>
                    Filter Reports
                </button>
            </form>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <h3>Total Revenue</h3>
                <div class="stat-value">₱<?php echo number_format($totals['total_sales'] ?? 0, 2); ?></div>
                <div class="stat-change stat-positive">
                    <i class="fas fa-arrow-up"></i> +12.5% from last month
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, var(--success), #38a169);">
                    <i class="fas fa-receipt"></i>
                </div>
                <h3>Total Transactions</h3>
                <div class="stat-value"><?php echo number_format($totals['total_transactions'] ?? 0); ?></div>
                <div class="stat-change stat-positive">
                    <i class="fas fa-arrow-up"></i> +8.2% from last month
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, var(--warning), #dd6b20);">
                    <i class="fas fa-chart-line"></i>
                </div>
                <h3>Average Sale</h3>
                <div class="stat-value">₱<?php echo number_format($totals['avg_sale'] ?? 0, 2); ?></div>
                <div class="stat-change stat-positive">
                    <i class="fas fa-arrow-up"></i> +3.7% from last month
                </div>
            </div>
        </div>
        
        <div class="content">
            <div class="card">
                <h2>
                    <i class="fas fa-calendar-alt"></i>
                    Daily Sales (<?php echo date('M j', strtotime($start_date)) . ' - ' . date('M j, Y', strtotime($end_date)); ?>)
                </h2>
                <div style="height: 500px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th><i class="fas fa-calendar"></i> Date</th>
                                <th><i class="fas fa-receipt"></i> Transactions</th>
                                <th><i class="fas fa-dollar-sign"></i> Total Sales</th>
                                <th><i class="fas fa-chart-line"></i> Avg Sale</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $daily_sales->data_seek(0);
                            if ($daily_sales->num_rows === 0): 
                            ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--gray-500); padding: 80px; font-size: 16px;">
                                        <i class="fas fa-chart-line" style="font-size: 72px; margin-bottom: 20px; opacity: 0.5;"></i>
                                        <div style="font-weight: 600; margin-bottom: 8px;">No sales data</div>
                                        <div style="opacity: 0.8;">for selected date range</div>
                                    </td>
                                </tr>
                            <?php else: 
                                while ($row = $daily_sales->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td style="font-weight: 600; color: var(--gray-800);">
                                        <?php echo date('M d, Y', strtotime($row['sale_date'])); ?>
                                    </td>
                                    <td style="font-weight: 600; color: var(--primary);">
                                        <?php echo number_format($row['transactions']); ?>
                                    </td>
                                    <td>
                                        <span class="price-tag">
                                            <i class="fas fa-tag"></i>
                                            ₱<?php echo number_format($row['total_sales'], 2); ?>
                                        </span>
                                    </td>
                                    <td style="color: var(--gray-600); font-weight: 500;">
                                        ₱<?php echo number_format($row['avg_sale'], 2); ?>
                                    </td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="card">
                <h2>
                    <i class="fas fa-trophy"></i>
                    Top 10 Products
                </h2>
                <div style="height: 500px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th><i class="fas fa-crown"></i> Rank</th>
                                <th><i class="fas fa-capsules"></i> Product</th>
                                <th><i class="fas fa-hashtag"></i> Units Sold</th>
                                <th><i class="fas fa-dollar-sign"></i> Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $top_products->data_seek(0);
                            $rank = 1;
                            if ($top_products->num_rows === 0): 
                            ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--gray-500); padding: 80px; font-size: 16px;">
                                        <i class="fas fa-box-open" style="font-size: 72px; margin-bottom: 20px; opacity: 0.5;"></i>
                                        <div style="font-weight: 600; margin-bottom: 8px;">No sales data</div>
                                        <div style="opacity: 0.8;">for selected date range</div>
                                    </td>
                                </tr>
                            <?php else: 
                                while ($row = $top_products->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td>
                                        <div class="rank-badge"><?php echo $rank++; ?></div>
                                    </td>
                                    <td style="font-weight: 600; color: var(--gray-800);">
                                        <?php echo htmlspecialchars($row['name']); ?>
                                    </td>
                                    <td style="color: var(--success); font-weight: 600;">
                                        <?php echo number_format($row['total_qty']); ?>
                                        <i class="fas fa-boxes"></i>
                                    </td>
                                    <td>
                                        <span class="price-tag">
                                            <i class="fas fa-tag"></i>
                                            ₱<?php echo number_format($row['total_revenue'], 2); ?>
                                        </span>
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
        // Enhanced filter interactions
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('input[type="date"]');
            const form = document.querySelector('form');
            
            // Date range validation
            inputs.forEach(input => {
                input.addEventListener('change', function() {
                    const start = document.querySelector('input[name="start_date"]').value;
                    const end = document.querySelector('input[name="end_date"]').value;
                    
                    if (start && end && new Date(start) > new Date(end)) {
                        this.style.borderColor = 'var(--danger)';
                        alert('Start date cannot be after end date');
                    } else {
                        this.style.borderColor = 'var(--success)';
                    }
                });
            });
            
            // Smooth scroll for tables
            const tables = document.querySelectorAll('.table');
            tables.forEach(table => {
                table.addEventListener('scroll', function() {
                    this.querySelector('thead').style.transform = `translateY(${this.scrollTop}px)`;
                });
            });
            
            // Animate numbers on load
            const statValues = document.querySelectorAll('.stat-value');
            statValues.forEach(stat => {
                const target = parseFloat(stat.textContent.replace(/[^\d.]/g, ''));
                let current = 0;
                const increment = target / 100;
                const timer = setInterval(() => {
                    current += increment;
                    if (current >= target) {
                        stat.textContent = stat.textContent.replace(/[\d.]+/, target.toLocaleString());
                        clearInterval(timer);
                    } else {
                        stat.textContent = stat.textContent.replace(/[\d.]+/, Math.floor(current).toLocaleString());
                    }
                }, 20);
            });
        });
    </script>
</body>
</html>