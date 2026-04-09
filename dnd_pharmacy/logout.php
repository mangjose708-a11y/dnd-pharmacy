<?php
require_once 'config.php';

// Check if logout is requested (via GET or POST)
if (isset($_GET['logout']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_logout']))) {
    // Regenerate session ID for security
    session_regenerate_id(true);
    
    // Destroy the session
    session_destroy();
    
    // Clear session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Redirect to login page
    header('Location: login.php');
    exit();
}

// If direct access without session, redirect to login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Logout - DND's Pharmacy POS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4f46e5;
            --primary-dark: #3730a3;
            --danger-color: #ef4444;
            --danger-light: #fef2f2;
            --warning-color: #f59e0b;
            --success-color: #10b981;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --white: #ffffff;
            --shadow-xs: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-sm: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
            --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
            --shadow-2xl: 0 25px 50px -12px rgb(0 0 0 / 0.25);
            --border-radius: 12px;
            --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-long: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: white;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 80%, rgba(120, 119, 198, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255, 119, 198, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 40% 40%, rgba(120, 219, 255, 0.3) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }

        .logout-container {
            background: var(--white);
            padding: 3rem 2.5rem;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-2xl);
            width: 100%;
            max-width: 450px;
            text-align: center;
            position: relative;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transform: translateY(20px);
            opacity: 0;
            animation: slideUpIn 0.6s cubic-bezier(0.25, 0.46, 0.45, 0.94) 0.2s forwards;
        }

        @keyframes slideUpIn {
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .header-section {
            margin-bottom: 2rem;
        }

        .logout-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 90px;
            height: 90px;
            background: linear-gradient(135deg, var(--danger-light), rgba(239, 68, 68, 0.1));
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            color: var(--danger-color);
            font-size: 2.25rem;
            box-shadow: var(--shadow-lg);
            transition: var(--transition-long);
            border: 3px solid rgba(239, 68, 68, 0.1);
        }

        .logout-icon:hover {
            transform: scale(1.05) rotate(5deg);
            box-shadow: var(--shadow-xl);
        }

        .title {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 0.5rem;
            line-height: 1.3;
        }

        .subtitle {
            color: var(--gray-500);
            font-size: 1rem;
            font-weight: 400;
            margin-bottom: 2.5rem;
            line-height: 1.6;
        }

        .user-card {
            background: var(--gray-50);
            padding: 1.75rem;
            border-radius: var(--border-radius);
            margin-bottom: 2.5rem;
            border: 1px solid var(--gray-200);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .user-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 4px;
            width: 100%;
            background: linear-gradient(90deg, var(--danger-color), var(--primary-color));
        }

        .user-info {
            display: grid;
            grid-template-columns: 80px 1fr;
            gap: 1rem;
            align-items: center;
            text-align: left;
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.25rem;
            box-shadow: var(--shadow-md);
        }

        .user-details h3 {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--gray-900);
            margin-bottom: 0.25rem;
        }

        .user-role {
            color: var(--gray-600);
            font-size: 0.95rem;
            font-weight: 500;
        }

        .live-time {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            background: var(--white);
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
            border: 1px solid var(--gray-200);
        }

        .live-time i {
            color: var(--primary-color);
            font-size: 1.1rem;
        }

        .time-text {
            font-size: 1rem;
            font-weight: 500;
            color: var(--gray-700);
        }

        .date-text {
            font-size: 0.875rem;
            color: var(--gray-500);
            margin-top: 0.25rem;
        }

        .button-group {
            display: flex;
            gap: 1rem;
        }

        .btn {
            flex: 1;
            padding: 1rem 1.5rem;
            border: none;
            border-radius: var(--border-radius);
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-long);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            position: relative;
            overflow: hidden;
            font-family: inherit;
            letter-spacing: 0.025em;
            text-transform: none;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-logout {
            background: linear-gradient(135deg, var(--danger-color), #dc2626);
            color: white;
            box-shadow: var(--shadow-lg);
        }

        .btn-logout:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-2xl);
        }

        .btn-logout:active {
            transform: translateY(-1px);
        }

        .btn-cancel {
            background: var(--white);
            color: var(--gray-700);
            border: 2px solid var(--gray-200);
            box-shadow: var(--shadow-sm);
        }

        .btn-cancel:hover {
            background: var(--gray-50);
            border-color: var(--gray-300);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        @media (max-width: 480px) {
            body {
                padding: 0.5rem;
            }
            
            .logout-container {
                padding: 2rem 1.5rem;
                margin: 0.5rem;
            }
            
            .button-group {
                flex-direction: column;
                gap: 0.75rem;
            }
            
            .user-info {
                grid-template-columns: 1fr;
                gap: 1rem;
                text-align: center;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        .loading {
            pointer-events: none;
            opacity: 0.7;
        }

        .loading .btn-logout {
            position: relative;
        }

        .loading .btn-logout::after {
            content: '';
            width: 20px;
            height: 20px;
            border: 2px solid transparent;
            border-top: 2px solid currentColor;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-left: 0.5rem;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="logout-container">
        <div class="header-section">
            <div class="logout-icon" role="img" aria-label="Logout confirmation">
                <i class="fas fa-sign-out-alt" aria-hidden="true"></i>
            </div>
            <h1 class="title">Confirm Logout</h1>
            <p class="subtitle">Are you sure you want to sign out? You'll need to log in again to access your account.</p>
        </div>

        <div class="user-card">
            <div class="user-info">
                <div class="user-avatar" role="img" aria-label="User avatar">
                    <?php echo strtoupper(substr($_SESSION['full_name'], 0, 2)); ?>
                </div>
                <div class="user-details">
                    <h3><?php echo htmlspecialchars($_SESSION['full_name']); ?></h3>
                    <div class="user-role"><?php echo ucfirst($_SESSION['role']); ?></div>
                </div>
            </div>
        </div>

        <div class="live-time">
            <i class="fas fa-clock" aria-hidden="true"></i>
            <div>
                <div class="time-text" id="current-time"><?php echo date('H:i:s'); ?></div>
                <div class="date-text" id="date-display"><?php echo date('l, F j, Y'); ?></div>
            </div>
        </div>

        <div class="button-group">
            <a href="dashboard.php" class="btn btn-cancel" aria-label="Return to dashboard">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
                Go Back
            </a>
            <a href="?logout=true" class="btn btn-logout" id="logout-btn">
                <i class="fas fa-sign-out-alt" aria-hidden="true"></i>
                Logout
            </a>
        </div>
    </div>

    <script>
        // Enhanced time update with smooth transitions
        function updateTime() {
            const now = new Date();
            const timeEl = document.getElementById('current-time');
            const dateEl = document.getElementById('date-display');
            
            const newTime = now.toLocaleTimeString('en-US', { 
                hour: '2-digit', 
                minute: '2-digit', 
                second: '2-digit',
                hour12: false 
            });
            const newDate = now.toLocaleDateString('en-US', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            });
            
            timeEl.style.transition = 'opacity 0.2s ease';
            timeEl.style.opacity = '0.5';
            dateEl.style.opacity = '0.5';
            
            setTimeout(() => {
                timeEl.textContent = newTime;
                dateEl.textContent = newDate;
                timeEl.style.opacity = '1';
                dateEl.style.opacity = '1';
            }, 100);
        }

        // Add loading state when logout is clicked
        document.getElementById('logout-btn').addEventListener('click', function(e) {
            const container = document.querySelector('.logout-container');
            const btn = this;
            
            container.classList.add('loading');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Logging out...';
            btn.style.pointerEvents = 'none';
        });

        // Initialize time display
        updateTime();
        setInterval(updateTime, 1000);

        // Handle escape key to go back
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                window.location.href = 'dashboard.php';
            }
        });

        // Double-click protection
        let logoutClicked = false;
        document.getElementById('logout-btn').addEventListener('click', function(e) {
            if (logoutClicked) {
                e.preventDefault();
            }
            logoutClicked = true;
        });
    </script>
</body>
</html>