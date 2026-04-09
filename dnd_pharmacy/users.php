<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dashboard.php');
    exit();
}

$message = '';
$action = $_GET['action'] ?? '';

// Handle add/edit user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $role = $_POST['role'] ?? 'cashier';
    $password = trim($_POST['password'] ?? '');
    
    if ($action === 'edit') {
        $user_id = intval($_GET['id'] ?? 0);
        
        if (!empty($password)) {
            $hashedPassword = hash('sha256', $password);
            $stmt = $conn->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, password=? WHERE id=?");
            $stmt->bind_param("sssssi", $username, $email, $full_name, $role, $hashedPassword, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET username=?, email=?, full_name=?, role=? WHERE id=?");
            $stmt->bind_param("ssssi", $username, $email, $full_name, $role, $user_id);
        }
        
        if ($stmt->execute()) {
            $message = 'User updated successfully!';
        } else {
            $message = 'Error updating user: ' . $stmt->error;
        }
    } else {
        if (empty($password)) {
            $message = 'Password is required for new users';
        } else {
            $hashedPassword = hash('sha256', $password);
            $stmt = $conn->prepare("INSERT INTO users (username, email, full_name, role, password) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $username, $email, $full_name, $role, $hashedPassword);
            
            if ($stmt->execute()) {
                $message = 'User created successfully!';
            } else {
                $message = 'Error creating user: ' . $stmt->error;
            }
        }
    }
}

// Get users
$users = $conn->query("SELECT * FROM users ORDER BY full_name");

// Get user for editing
$user_to_edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $user_id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user_to_edit = $stmt->get_result()->fetch_assoc();
}

// Get total users count
$total_users = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - DND's Pharmacy POS</title>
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
        }
        
        .btn-warning:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(237, 137, 54, 0.4);
        }
        
        .btn-submit {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, var(--success), #38a169);
            color: white;
            border: none;
            border-radius: 16px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            box-shadow: var(--shadow);
        }
        
        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(72, 187, 120, 0.4);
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
        
        .form-group {
            margin-bottom: 20px;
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
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }
        
        .alert {
            padding: 20px;
            border-radius: 16px;
            margin-bottom: 30px;
            font-size: 15px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: var(--shadow);
        }
        
        .alert-success {
            background: rgba(72, 187, 120, 0.15);
            color: var(--success);
            border: 1px solid rgba(72, 187, 120, 0.3);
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
        
        .badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .badge-admin {
            background: linear-gradient(135deg, var(--danger), #e53e3e);
            color: white;
        }
        
        .badge-cashier {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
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
                <a href="users.php" style="background: rgba(102, 126, 234, 0.2); color: var(--primary); font-weight: 600;">
                    <i class="fas fa-users"></i> Users
                </a>
                <a href="logout.php" class="logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <div class="header">
            <h1>
                                <i class="fas fa-users-cog"></i>
                <?php echo ($action === 'edit') ? 'Edit User' : 'Users Management'; ?>
            </h1>
            <?php if ($action !== 'edit'): ?>
                <a href="users.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    Add New User
                </a>
            <?php endif; ?>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <div class="content">
            <div class="card">
                <h2>
                    <i class="fas fa-user-plus"></i>
                    <?php echo ($action === 'edit' && $user_to_edit) ? 'Edit User' : 'Add New User'; ?>
                </h2>
                
                <form method="POST" action="<?php echo ($action === 'edit' && isset($_GET['id'])) ? '?action=edit&id=' . $_GET['id'] : ''; ?>">
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user"></i>
                            Full Name *
                        </label>
                        <input type="text" 
                               name="full_name" 
                               value="<?php echo htmlspecialchars($user_to_edit['full_name'] ?? ''); ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-tag"></i>
                            Username *
                        </label>
                        <input type="text" 
                               name="username" 
                               value="<?php echo htmlspecialchars($user_to_edit['username'] ?? ''); ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <i class="fas fa-envelope"></i>
                            Email
                        </label>
                        <input type="email" 
                               name="email" 
                               value="<?php echo htmlspecialchars($user_to_edit['email'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <i class="fas fa-lock"></i>
                            Password <?php echo ($action !== 'edit') ? '*' : '(leave blank to keep current)'; ?>
                        </label>
                        <input type="password" 
                               name="password" 
                               <?php echo ($action !== 'edit') ? 'required' : ''; ?>>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <i class="fas fa-user-shield"></i>
                            Role *
                        </label>
                        <select name="role" required>
                            <option value="cashier" <?php echo (isset($user_to_edit['role']) && $user_to_edit['role'] === 'cashier') ? 'selected' : ''; ?>>
                                Cashier
                            </option>
                            <option value="admin" <?php echo (isset($user_to_edit['role']) && $user_to_edit['role'] === 'admin') ? 'selected' : ''; ?>>
                                Admin
                            </option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i>
                        Save User
                    </button>
                </form>
                
                <?php if ($action === 'edit' && $user_to_edit): ?>
                    <a href="users.php" class="btn btn-primary" style="width: 100%; margin-top: 16px;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Users
                    </a>
                <?php endif; ?>
            </div>
            
            <div class="card">
                <h2>
                    <i class="fas fa-users"></i>
                    Users List (<?php echo number_format($total_users); ?>)
                </h2>
                
                <div style="height: 600px; overflow-y: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th><i class="fas fa-user"></i> Full Name</th>
                                <th><i class="fas fa-user-tag"></i> Username</th>
                                <th><i class="fas fa-envelope"></i> Email</th>
                                <th><i class="fas fa-user-shield"></i> Role</th>
                                <th><i class="fas fa-cogs"></i> Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // Reset the users result pointer
                            $users->data_seek(0);
                            if ($users->num_rows === 0): 
                            ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: var(--gray-500); padding: 80px; font-size: 16px;">
                                        <i class="fas fa-users-slash" style="font-size: 72px; margin-bottom: 20px; opacity: 0.5;"></i>
                                        <div style="font-weight: 600; margin-bottom: 8px;">No users found</div>
                                        <div style="opacity: 0.8;">Create your first user above</div>
                                    </td>
                                </tr>
                            <?php else: 
                                while ($user = $users->fetch_assoc()): 
                            ?>
                                <tr>
                                    <td style="font-weight: 600; color: var(--gray-800);">
                                        <?php echo htmlspecialchars($user['full_name']); ?>
                                    </td>
                                    <td style="color: var(--primary); font-weight: 600;">
                                        <?php echo htmlspecialchars($user['username']); ?>
                                    </td>
                                    <td style="color: var(--gray-600);">
                                        <?php echo htmlspecialchars($user['email'] ?? 'No email'); ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo htmlspecialchars($user['role']); ?>">
                                            <i class="fas fa-user-<?php echo $user['role'] === 'admin' ? 'crown' : 'check-circle'; ?>"></i>
                                            <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="?action=edit&id=<?php echo $user['id']; ?>" class="btn btn-warning" style="padding: 10px 20px; font-size: 14px;">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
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
        // Enhanced form interactions
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('input, select');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                });
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            });
            
            // Smooth scroll for table
            const tableContainer = document.querySelector('.card:last-child > div');
            if (tableContainer) {
                const table = tableContainer.querySelector('.table');
                tableContainer.addEventListener('scroll', function() {
                    const thead = table.querySelector('thead');
                    thead.style.transform = `translateY(${this.scrollTop}px)`;
                });
            }
            
            // Form validation
            const form = document.querySelector('form');
            form.addEventListener('submit', function(e) {
                const password = document.querySelector('input[name="password"]');
                const action = '<?php echo $action; ?>';
                if (action !== 'edit' && !password.value) {
                    e.preventDefault();
                    alert('Password is required for new users');
                    password.focus();
                }
            });
        });
    </script>
</body>
</html>