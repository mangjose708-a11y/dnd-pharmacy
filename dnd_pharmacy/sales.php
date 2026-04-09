<?php
require_once 'config.php';
require_once 'auth.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$cart = $_SESSION['cart'] ?? [];
$message = '';

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'add_to_cart') {
        $product_id = intval($_POST['product_id']);
        $quantity = intval($_POST['quantity'] ?? 1);
        
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND quantity >= ?");
        $stmt->bind_param("ii", $product_id, $quantity);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        
        if ($product) {
            if (!isset($cart[$product_id])) {
                $cart[$product_id] = [
                    'id' => $product['id'],
                    'name' => $product['name'],
                    'price' => floatval($product['price']),
                    'quantity' => $quantity
                ];
            } else {
                $new_qty = $cart[$product_id]['quantity'] + $quantity;
                if ($new_qty <= $product['quantity']) {
                    $cart[$product_id]['quantity'] = $new_qty;
                } else {
                    $message = 'Insufficient stock for this item!';
                    $_SESSION['cart'] = $cart;
                }
            }
            if (empty($message)) {
                $_SESSION['cart'] = $cart;
                $message = '✅ Product added to cart!';
            }
        } else {
            $message = '❌ Insufficient stock or product not found!';
        }
        $stmt->close();
        
    } elseif ($action === 'update_quantity') {
        $product_id = intval($_POST['product_id']);
        $quantity_change = intval($_POST['quantity_change']);
        
        if (isset($cart[$product_id])) {
            $new_quantity = $cart[$product_id]['quantity'] + $quantity_change;
            
            if ($new_quantity <= 0) {
                unset($cart[$product_id]);
                $message = '✅ Item removed from cart!';
            } else {
                // Check stock availability
                $stmt = $conn->prepare("SELECT quantity FROM products WHERE id = ?");
                $stmt->bind_param("i", $product_id);
                $stmt->execute();
                $product_stock = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                
                if ($new_quantity <= $product_stock['quantity']) {
                    $cart[$product_id]['quantity'] = $new_quantity;
                    $_SESSION['cart'] = $cart;
                    $message = '✅ Cart updated!';
                } else {
                    $message = '❌ Insufficient stock!';
                }
            }
        }
        $_SESSION['cart'] = $cart;
        
    } elseif ($action === 'remove_item') {
        $product_id = intval($_POST['product_id']);
        if (isset($cart[$product_id])) {
            unset($cart[$product_id]);
            $_SESSION['cart'] = $cart;
            $message = '✅ Item removed from cart!';
        }
        
    } elseif ($action === 'checkout') {
        $total = 0;
        foreach ($cart as $item) {
            $total += $item['price'] * $item['quantity'];
        }
        
        $amount_paid = floatval($_POST['amount_paid'] ?? 0);
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $change = $amount_paid - $total;
        
        $payment_details = null;
        $validation_passed = true;
        
        if ($payment_method === 'gcash') {
            $gcash_number = trim($_POST['gcash_number'] ?? '');
            $gcash_name = trim($_POST['gcash_name'] ?? '');
            
            if (empty($gcash_number) || !preg_match('/^09\d{9}$/', $gcash_number) || empty($gcash_name)) {
                $validation_passed = false;
                $message = '❌ Valid GCash number (09XXXXXXXXX) and account name required!';
            } else {
                $payment_details = json_encode([
                    'gcash_number' => $gcash_number,
                    'gcash_name' => $gcash_name
                ]);
            }
        } elseif ($payment_method === 'card') {
            $card_number = trim($_POST['card_number'] ?? '');
            $card_csv = trim($_POST['card_csv'] ?? '');
            $card_name = trim($_POST['card_name'] ?? '');
            
            if (empty($card_number) || strlen($card_number) !== 16 || 
                empty($card_csv) || strlen($card_csv) < 3 || empty($card_name)) {
                $validation_passed = false;
                $message = '❌ Valid 16-digit card number, CSV (3-4 digits), and cardholder name required!';
            } else {
                $masked_card = substr($card_number, 0, 12) . '****';
                $payment_details = json_encode([
                    'card_number' => $masked_card,
                    'csv' => '***',
                    'cardholder' => $card_name
                ]);
            }
        }
        
        if (empty($cart)) {
            $message = 'Cart is empty!';
        } elseif ($amount_paid < $total) {
            $message = 'Insufficient payment! Total: ₱' . number_format($total, 2);
        } elseif (!$validation_passed) {
            // Validation message already set
        } else {
            $conn->autocommit(FALSE);
            
            try {
                $transaction_id = 'TXN-' . date('YmdHis') . '-' . substr(uniqid(), -4);
                $payment_details_value = $payment_details ?? null;
                
                $payment_details_str = $payment_details_value ? $payment_details_value : '';
                
                $stmt = $conn->prepare("INSERT INTO sales (transaction_id, cashier_id, total_amount, amount_paid, change_amount, payment_method, payment_details, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("siddsss", $transaction_id, $_SESSION['user_id'], $total, $amount_paid, $change, $payment_method, $payment_details_str);
                
                if (!$stmt->execute()) {
                    throw new Exception('Failed to create sale record: ' . $stmt->error);
                }
                
                $sale_id = $stmt->insert_id;
                $stmt->close();
                
                foreach ($cart as $item) {
                    $subtotal = $item['price'] * $item['quantity'];
                    
                    $stmt = $conn->prepare("INSERT INTO sales_items (sale_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiddd", $sale_id, $item['id'], $item['quantity'], $item['price'], $subtotal);
                    if (!$stmt->execute()) {
                        throw new Exception('Failed to save sale item: ' . $stmt->error);
                    }
                    $stmt->close();
                    
                    $stmt = $conn->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                    $stmt->bind_param("ii", $item['quantity'], $item['id']);
                    if (!$stmt->execute()) {
                        throw new Exception('Failed to update inventory: ' . $stmt->error);
                    }
                    $stmt->close();
                }
                
                $conn->commit();
                $_SESSION['cart'] = [];
                $cart = [];
                
                $_SESSION['last_transaction'] = [
                    'transaction_id' => $transaction_id,
                    'total' => $total,
                    'paid' => $amount_paid,
                    'change' => $change,
                    'payment_method' => $payment_method,
                    'payment_details' => $payment_details
                ];
                
                $message = '✅ Sale completed! Transaction ID: ' . $transaction_id;
                
            } catch (Exception $e) {
                $conn->rollback();
                $message = '❌ Transaction failed: ' . $e->getMessage();
            }
            $conn->autocommit(TRUE);
        }
        
    } elseif ($action === 'clear_cart') {
        $_SESSION['cart'] = [];
        $cart = [];
        $message = '✅ Cart cleared!';
    }
}

// Get products
$stmt = $conn->prepare("SELECT * FROM products WHERE quantity > 0 ORDER BY name");
$stmt->execute();
$products = $stmt->get_result();
$stmt->close();

// Calculate cart totals
$cart_total = 0;
$cart_count = 0;
foreach ($cart as $item) {
    $cart_total += $item['price'] * $item['quantity'];
    $cart_count += $item['quantity'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale - DND's Pharmacy POS</title>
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
            color: var(--gray-800);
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
        
        .navbar-menu a.active {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
        }
        
        .navbar-menu a.logout {
            background: linear-gradient(135deg, var(--danger), #e53e3e);
            color: white;
            margin-left: 10px;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .pos-layout {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            min-height: calc(100vh - 200px);
            align-items: start;
        }
        
        .section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            border: 1px solid rgba(255, 255, 255, 0.2);
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
        }
        
        .section:hover {
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        
        .products-section {
            display: flex;
            flex-direction: column;
            min-height: 600px;
        }
        
        .section-header {
            padding: 24px 30px;
            border-bottom: 1px solid var(--gray-200);
            background: linear-gradient(135deg, rgba(102,126,234,0.05), rgba(118,75,162,0.05));
            flex-shrink: 0;
        }
        
        .section-header h2 {
            font-size: 22px;
            font-weight: 700;
            color: var(--gray-800);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .search-box {
            padding: 0 30px 24px;
            flex-shrink: 0;
        }
        
        .search-box input {
            width: 100%;
            padding: 16px 20px;
            border: 2px solid var(--gray-200);
            border-radius: 16px;
            font-size: 15px;
            background: rgba(255,255,255,0.8);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            backdrop-filter: blur(10px);
        }
        
        .search-box input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
            transform: translateY(-1px);
        }
        
        .products-grid {
            flex: 1;
            padding: 30px;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 20px;
            overflow-y: auto;
        }
        
        .product-card {
            background: rgba(255,255,255,0.7);
            padding: 24px 16px;
            border-radius: 20px;
            text-align: center;
            border: 2px solid transparent;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            backdrop-filter: blur(10px);
        }
        
        .product-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            transform: scaleX(0);
            transition: transform 0.3s;
        }
        
        .product-card:hover {
            transform: translateY(-8px) scale(1.02);
            border-color: var(--primary);
            box-shadow: var(--shadow-lg);
        }
        
        .product-card:hover::before {
            transform: scaleX(1);
        }
        
        .product-card h4 {
            color: var(--gray-800);
            font-size: 15px;
            font-weight: 600;
            margin-bottom: 12px;
            line-height: 1.4;
            height: 2.8em;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        
        .product-card .price {
            color: var(--primary);
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 8px;
        }
        
        .product-card .quantity {
            color: var(--gray-600);
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 16px;
        }
        
                .btn-small {
            width: 100%;
            padding: 12px 16px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .btn-small:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102,126,234,0.4);
        }

        /* ENHANCED CART SECTION */
        .cart-section {
            display: flex;
            flex-direction: column;
            height: auto;
            min-height: 700px;
            max-height: none !important;
            position: relative;
        }
        
        .cart-header {
            padding: 24px 30px;
            border-bottom: 1px solid var(--gray-200);
            background: linear-gradient(135deg, rgba(72,187,120,0.1), rgba(34,197,94,0.1));
            flex-shrink: 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        .cart-header-content {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .cart-header h3 {
            font-size: 20px;
            font-weight: 700;
            color: var(--success);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .cart-badge {
            background: linear-gradient(135deg, var(--success), #38a169);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            min-width: 70px;
            text-align: center;
            box-shadow: var(--shadow-sm);
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        /* CART ALERT - POSITIONED UNDER HEADER */
        .cart-alert {
            padding: 16px 30px;
            border-radius: 0;
            margin: 0;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border-bottom: 1px solid transparent;
        }
        
        .cart-alert-success {
            background: linear-gradient(135deg, rgba(72,187,120,0.15), rgba(34,197,94,0.08));
            color: var(--success);
            border-bottom-color: rgba(72,187,120,0.3);
        }
        
        .cart-alert-error {
            background: linear-gradient(135deg, rgba(245,101,101,0.15), rgba(229,62,62,0.08));
            color: var(--danger);
            border-bottom-color: rgba(245,101,101,0.3);
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .cart-items {
            flex: 1;
            overflow-y: auto;
            padding: 24px 30px;
            min-height: 200px;
            max-height: 450px;
            display: flex;
            flex-direction: column;
            gap: 16px;
            scrollbar-width: thin;
            scrollbar-color: rgba(102,126,234,0.3) transparent;
        }
        
        .cart-items::-webkit-scrollbar {
            width: 6px;
        }
        
        .cart-items::-webkit-scrollbar-track {
            background: transparent;
        }
        
        .cart-items::-webkit-scrollbar-thumb {
            background: rgba(102,126,234,0.3);
            border-radius: 3px;
        }
        
        .cart-empty {
            text-align: center;
            padding: 80px 20px;
            color: var(--gray-600);
            width: 100%;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        
        .cart-empty i {
            font-size: 64px;
            margin-bottom: 24px;
            opacity: 0.4;
            color: var(--gray-300);
            animation: bounce 2s infinite;
        }
        
        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            60% { transform: translateY(-5px); }
        }
        
        .cart-empty .empty-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 12px;
            color: var(--gray-700);
        }
        
        .cart-empty .empty-subtitle {
            font-size: 15px;
            color: var(--gray-500);
        }
        
        .cart-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            background: rgba(255,255,255,0.9);
            border-radius: 16px;
            border: 1px solid var(--gray-200);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            gap: 16px;
            position: relative;
            backdrop-filter: blur(10px);
        }
        
        .cart-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary);
        }
        
        .cart-item-info {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .cart-item-name {
            font-weight: 600;
            color: var(--gray-800);
            font-size: 16px;
            line-height: 1.4;
        }
        
        .cart-item-price-unit {
            font-size: 13px;
            color: var(--gray-600);
            font-weight: 500;
        }
        
        .cart-item-qty {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .quantity-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    background: var(--gray-100);
    padding: 8px 12px;
    border-radius: 12px;
    border: 1px solid var(--gray-200);
    box-shadow: var(--shadow-sm);
    /* ✅ REMOVED hover transition */
}
        
        .quantity-controls:hover {
            box-shadow: var(--shadow);
            border-color: var(--primary);
        }
        
        .qty-btn {
    width: 36px;
    height: 36px;
    background: linear-gradient(135deg, var(--primary), var(--primary-dark)) !important;
    color: white !important;
    border: none !important;
    border-radius: 10px !important;
    cursor: pointer;
    display: flex !important;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 600;
    transition: none !important; /* ✅ NO ANIMATIONS */
    opacity: 1 !important;
    visibility: visible !important;
    box-shadow: var(--shadow-sm);
    position: relative;
    overflow: hidden;
}
        
        .qty-btn::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    /* ✅ REMOVED shine animation */
}
        
        .qty-btn:hover::before {
            left: 100%;
        }
        
        .qty-btn:hover {
    background: var(--primary-dark) !important; /* ✅ Simple color change only */
    box-shadow: 0 4px 12px rgba(102,126,234,0.4);
    /* ✅ REMOVED transform animations */
}
        
        .qty-btn:active {
    transform: none !important; /* ✅ NO scale animation */
    /* ✅ Simple press effect only */
}
        
        .quantity-value {
            min-width: 28px;
            text-align: center;
            font-weight: 700;
            color: var(--gray-800);
            font-size: 16px;
            font-family: 'Inter', sans-serif;
        }
        
        .cart-item-price {
            color: var(--primary);
            font-weight: 700;
            font-size: 20px;
            min-width: 90px;
            text-align: right;
            flex-shrink: 0;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .btn-remove {
            width: 44px;
            height: 44px;
            background: linear-gradient(135deg, var(--danger), #e53e3e) !important;
            color: white !important;
            border: none !important;
            border-radius: 12px !important;
            cursor: pointer;
            display: flex !important;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            opacity: 1 !important;
            visibility: visible !important;
            flex-shrink: 0;
            box-shadow: var(--shadow-sm);
        }
        
        .btn-remove:hover {
            transform: translateY(-2px) scale(1.1);
            box-shadow: 0 6px 20px rgba(245,101,101,0.4);
        }
        
        .btn-remove:active {
            transform: scale(0.95);
        }
        
        .cart-summary {
            padding: 24px 30px;
            background: linear-gradient(135deg, rgba(248,250,252,0.8), rgba(241,245,249,0.8));
            border-top: 2px solid var(--gray-200);
            flex-shrink: 0;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 12px;
            font-size: 15px;
            font-weight: 500;
            color: var(--gray-700);
        }
        
        .summary-row.total {
            border-top: 3px solid var(--primary);
            padding-top: 20px;
            margin-top: 8px;
            font-size: 24px;
            font-weight: 800;
            color: var(--gray-800);
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .checkout-form {
            padding: 24px 30px;
            background: linear-gradient(135deg, var(--gray-50), var(--gray-100));
            border-top: 1px solid var(--gray-200);
            flex-shrink: 0;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-size: 15px;
            background: white;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102,126,234,0.1);
            transform: translateY(-1px);
        }
        
        .discount-input-group {
            display: flex;
            gap: 12px;
        }
        
        .discount-input-group input {
            flex: 1;
        }
        
        .btn-apply {
            padding: 14px 20px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            white-space: nowrap;
            flex-shrink: 0;
        }
        
        .btn-apply:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102,126,234,0.3);
        }
        
        .btn-checkout,
.btn-clear {
    width: 100%;
    padding: 18px;
    border: none;
    border-radius: 16px;
    cursor: pointer;
    font-size: 16px;
    font-weight: 700;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    display: flex !important;
    align-items: center;
    justify-content: center;
    gap: 10px;
    opacity: 1 !important;
    visibility: visible !important;
    margin-bottom: 12px;
    position: relative;
    overflow: hidden;
    color: white !important; /* ✅ EXPLICIT WHITE TEXT */
    text-shadow: 0 1px 2px rgba(0,0,0,0.1); /* ✅ Better text readability */
}

.btn-checkout {
    background: linear-gradient(135deg, var(--success), #38a169);
    box-shadow: 0 4px 14px rgba(72,187,120,0.3);
}

.btn-checkout:hover:not(:disabled) {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(72,187,120,0.4);
    color: white !important; /* ✅ Maintain white on hover */
}

.btn-clear {
    background: linear-gradient(135deg, var(--danger), #e53e3e);
    box-shadow: 0 4px 14px rgba(245,101,101,0.3);
}

.btn-clear:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(245,101,101,0.4);
    color: white !important; /* ✅ Maintain white on hover */
}

.btn-checkout:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
    color: rgba(255,255,255,0.7) !important; /* ✅ Semi-transparent white when disabled */
}
        
        @media (max-width: 1024px) {
            .pos-layout {
                grid-template-columns: 1fr;
                min-height: auto;
                gap: 20px;
            }
            
            .section {
                min-height: auto;
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .cart-section {
                min-height: 800px;
            }
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 20px 15px;
            }
            
            .navbar-menu {
                flex-wrap: wrap;
                gap: 8px;
            }
            
            .products-grid {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
                gap: 15px;
                padding: 20px;
            }
            
            .pos-layout {
                grid-template-columns: 1fr;
            }
            
            .cart-items {
                max-height: 350px;
            }
            
            .cart-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
            }
            
            .cart-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
                padding: 20px;
            }
            
            .cart-item-price {
                align-self: flex-end;
                font-size: 18px;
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
                <a href="sales.php" class="active">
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
        <div class="pos-layout">
            <div class="section products-section">
                <div class="section-header">
                    <h2>
                        <i class="fas fa-box-open"></i>
                        Available Products
                    </h2>
                </div>
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="🔍 Search products by name..." onkeyup="filterProducts()">
                </div>
                <div class="products-grid" id="productsGrid">
                    <?php while ($product = $products->fetch_assoc()): ?>
                        <form method="POST" action="" style="height: 100%;">
                            <input type="hidden" name="action" value="add_to_cart">
                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                            <div class="product-card" onclick="this.parentElement.submit()">
                                <h4><?php echo htmlspecialchars($product['name']); ?></h4>
                                <div class="price">₱<?php echo number_format($product['price'], 2); ?></div>
                                <div class="quantity">
                                    <i class="fas fa-layer-group"></i>
                                    <?php echo $product['quantity']; ?> in stock
                                </div>
                                <input type="hidden" name="quantity" value="1">
                                <button type="submit" class="btn-small">
                                    <i class="fas fa-plus"></i>
                                    Add to Cart
                                </button>
                            </div>
                        </form>
                    <?php endwhile; ?>
                </div>
            </div>
            
            <div class="section cart-section">
                <!-- Cart Header with Badge -->
                <div class="cart-header">
                    <div class="cart-header-content">
                        <h3>
                            <i class="fas fa-shopping-cart"></i>
                            Shopping Cart
                        </h3>
                        <div class="cart-badge">
                            <?php echo $cart_count; ?> items
                        </div>
                    </div>
                </div>
                
                <!-- ALERT MOVED UNDER CART HEADER -->
                <?php if (!empty($message)): ?>
                    <div class="cart-alert <?php echo strpos($message, '✅') !== false ? 'cart-alert-success' : 'cart-alert-error'; ?>">
                        <?php if (strpos($message, '✅') !== false): ?>
                            <i class="fas fa-check-circle"></i>
                        <?php else: ?>
                            <i class="fas fa-exclamation-circle"></i>
                        <?php endif; ?>
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>
                
                <!-- Cart Items -->
                <div class="cart-items" id="cartItemsContainer">
                    <?php if (empty($cart)): ?>
                        <div class="cart-empty">
                            <i class="fas fa-shopping-cart"></i>
                            <div class="empty-title">Your cart is empty</div>
                            <div class="empty-subtitle">Start adding products from the left to get started</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($cart as $product_id => $item): ?>
                            <div class="cart-item" data-product-id="<?php echo $product_id; ?>">
                                <div class="cart-item-info">
                                    <div class="cart-item-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                    <div class="cart-item-price-unit">
                                        ₱<?php echo number_format($item['price'], 2); ?> each
                                    </div>
                                    <div class="cart-item-qty">
                                        <form method="POST" action="" style="display: contents;">
                                            <input type="hidden" name="action" value="update_quantity">
                                            <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                            <div class="quantity-controls">
                                                <button type="submit" name="quantity_change" value="-1" class="qty-btn minus" title="Decrease quantity">
                                                    <i class="fas fa-minus"></i>
                                                </button>
                                                <span class="quantity-value"><?php echo $item['quantity']; ?></span>
                                                <button type="submit" name="quantity_change" value="1" class="qty-btn plus" title="Increase quantity">
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                <div class="cart-item-price">
                                    ₱<?php echo number_format($item['price'] * $item['quantity'], 2); ?>
                                </div>
                                <form method="POST" action="" class="remove-form" style="margin: 0;">
                                    <input type="hidden" name="action" value="remove_item">
                                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                                    <button type="submit" class="btn-remove" title="Remove item">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Enhanced Cart Summary -->
                <div class="cart-summary">
                    <div class="summary-row">
                        <span>Subtotal:</span>
                        <span>₱<?php echo number_format($cart_total, 2); ?></span>
                    </div>
                    <div class="summary-row discount-row" style="display: none;">
                        <span>Discount:</span>
                        <span>-₱<span id="discountAmount">0.00</span></span>
                    </div>
                    <div class="summary-row tax-row">
                        <span>Tax (12%):</span>
                        <span>₱<span id="taxAmount"><?php echo number_format($cart_total * 0.12, 2); ?></span></span>
                    </div>
                    <div class="summary-row total">
                        <span><i class="fas fa-coins"></i> Total:</span>
                        <span>₱<span id="totalAmount"><?php echo number_format($cart_total * 1.12, 2); ?></span></span>
                    </div>
                </div>
                
                <!-- Checkout Form -->
                <?php if (!empty($cart)): ?>
                    <div class="checkout-form">
                        <div class="form-group">
                            <label for="discountCode">Discount Code</label>
                            <div class="discount-input-group">
                                <input type="text" id="discountCode" placeholder="Enter discount code">
                                <button class="btn-apply" onclick="applyDiscount()" type="button">Apply</button>
                            </div>
                        </div>
                        
                        <form method="POST" action="" id="checkoutForm">
                            <input type="hidden" name="action" value="checkout">
                            <input type="hidden" id="discountApplied" name="discount_applied" value="0">
                            
                            <div class="form-group">
                                <label>Payment Method</label>
                                <select name="payment_method" id="paymentMethod" required onchange="togglePaymentFields()">
                                    <option value="cash">💵 Cash</option>
                                    <option value="card">💳 Card</option>
                                    <option value="gcash">📱 GCash</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Amount Paid</label>
                                <input type="number" name="amount_paid" id="amountPaid" step="0.01" 
                                       value="<?php echo number_format($cart_total * 1.12, 2); ?>" 
                                       min="<?php echo number_format($cart_total * 1.12, 2); ?>" required>
                            </div>
                            
                            <!-- GCash Fields -->
                            <div class="form-group" id="gcashFields" style="display: none;">
                                <label>GCash Number</label>
                                <input type="text" name="gcash_number" placeholder="09XXXXXXXXX" maxlength="11" pattern="09[0-9]{9}">
                                <label>Account Name</label>
                                <input type="text" name="gcash_name" placeholder="Full Name">
                            </div>
                            
                            <!-- Card Fields -->
                            <div class="form-group" id="cardFields" style="display: none;">
                                <label>Card Number</label>
                                <input type="text" name="card_number" placeholder="1234 5678 9012 3456" maxlength="19">
                                <label>CVV</label>
                                <input type="text" name="card_csv" placeholder="123" maxlength="4">
                                <label>Cardholder Name</label>
                                <input type="text" name="card_name" placeholder="John Doe">
                            </div>
                            
                            <button type="submit" class="btn-checkout">
                                <i class="fas fa-check"></i>
                                Complete Sale (₱<span id="checkoutTotal"><?php echo number_format($cart_total * 1.12, 2); ?></span>)
                            </button>
                        </form>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="clear_cart">
                            <button type="submit" class="btn-clear">
                                <i class="fas fa-trash-alt"></i>
                                Clear Cart
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="checkout-form" style="padding: 60px 30px; text-align: center;">
                        <i class="fas fa-lock" style="font-size: 56px; color: var(--gray-400); margin-bottom: 20px; display: block;"></i>
                        <div style="font-size: 18px; color: var(--gray-700); font-weight: 600; margin-bottom: 12px;">
                            Ready for checkout
                        </div>
                        <div style="font-size: 15px; color: var(--gray-500);">
                            Add items to cart to proceed with payment
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        function filterProducts() {
            const input = document.getElementById('searchInput').value.toLowerCase();
            const forms = document.querySelectorAll('.products-grid form');
            
            forms.forEach(form => {
                const text = form.textContent.toLowerCase();
                form.style.display = text.includes(input) ? '' : 'none';
            });
        }
        
        function togglePaymentFields() {
            const method = document.getElementById('paymentMethod').value;
            document.getElementById('gcashFields').style.display = method === 'gcash' ? 'block' : 'none';
            document.getElementById('cardFields').style.display = method === 'card' ? 'block' : 'none';
        }
        
        function applyDiscount() {
            const discountCode = document.getElementById('discountCode').value.trim();
            if (!discountCode) return;
            
            if (discountCode === 'SAVE10') {
                const subtotal = <?php echo $cart_total; ?>;
                const discount = subtotal * 0.10;
                const tax = (subtotal - discount) * 0.12;
                const grandTotal = (subtotal - discount) + tax;
                
                document.getElementById('discountAmount').textContent = discount.toFixed(2);
                document.getElementById('taxAmount').textContent = tax.toFixed(2);
                document.getElementById('totalAmount').textContent = grandTotal.toFixed(2);
                document.getElementById('checkoutTotal').textContent = grandTotal.toFixed(2);
                document.getElementById('discountApplied').value = discount.toFixed(2);
                document.getElementById('amountPaid').value = grandTotal.toFixed(2);
                document.getElementById('amountPaid').min = grandTotal.toFixed(2);
                
                document.querySelector('.discount-row').style.display = 'flex';
                document.getElementById('discountCode').style.borderColor = 'var(--success)';
                
                // Show success feedback
                const input = document.getElementById('discountCode');
                input.style.background = 'rgba(72,187,120,0.1)';
                setTimeout(() => {
                    input.style.background = '';
                }, 2000);
            } else {
                alert('Invalid discount code');
                document.getElementById('discountCode').style.borderColor = 'var(--danger)';
            }
        }
        
        // Format card number and GCash number
        document.addEventListener('input', function(e) {
            if (e.target.name === 'card_number') {
                let value = e.target.value.replace(/\s/g, '').replace(/(.{4})/g, '$1 ').trim();
                e.target.value = value;
            }
            if (e.target.name === 'gcash_number') {
                e.target.value = e.target.value.replace(/[^0-9]/g, '');
                if (e.target.value.length > 11) {
                    e.target.value = e.target.value.slice(0, 11);
                }
            }
        });
        
        // Real-time payment validation
        document.addEventListener('DOMContentLoaded', function() {
            const amountPaid = document.getElementById('amountPaid');
            const checkoutBtn = document.querySelector('.btn-checkout');
            const totalAmountEl = document.getElementById('totalAmount');
            
            if (amountPaid && checkoutBtn && totalAmountEl) {
                function updateCheckoutState() {
                    const grandTotal = parseFloat(totalAmountEl.textContent.replace(/[^\d.]/g, '')) || 0;
                    const paid = parseFloat(amountPaid.value) || 0;
                    
                    if (paid >= grandTotal) {
                        amountPaid.style.borderColor = 'var(--success)';
                        checkoutBtn.disabled = false;
                        checkoutBtn.style.opacity = '1';
                    } else {
                        amountPaid.style.borderColor = 'var(--danger)';
                        checkoutBtn.disabled = true;
                        checkoutBtn.style.opacity = '0.6';
                    }
                }
                
                amountPaid.addEventListener('input', updateCheckoutState);
                updateCheckoutState();
            }
            
            // Smooth animations for cart items and products
            const elements = document.querySelectorAll('.product-card, .cart-item');
            elements.forEach((el, index) => {
                el.style.opacity = '0';
                el.style.transform = 'translateY(30px)';
                setTimeout(() => {
                    el.style.transition = 'all 0.5s cubic-bezier(0.4, 0, 0.2, 1)';
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                }, index * 100);
            });

            // Auto-hide alert after 5 seconds
            const cartAlert = document.querySelector('.cart-alert');
            if (cartAlert) {
                setTimeout(() => {
                    cartAlert.style.transition = 'all 0.4s ease';
                    cartAlert.style.opacity = '0';
                    cartAlert.style.maxHeight = '0';
                    cartAlert.style.padding = '0 30px';
                    cartAlert.style.margin = '0';
                }, 5000);
            }
        });
    </script>
</body>
</html>