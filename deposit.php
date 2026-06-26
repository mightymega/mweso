<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

// Get user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    redirect('login.php');
}

$balance = floatval($user['balance'] ?? 0);
$_SESSION['balance'] = $balance;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $phone = $_POST['phone'] ?? '';
    $email = !empty($_POST['email']) ? trim($_POST['email']) : '';
    
    if ($amount < 5000) {
        $error = "Minimum deposit is 5,000 UGX";
    } elseif ($amount > 2000000) {
        $error = "Maximum deposit is 2,000,000 UGX";
    } elseif (empty($phone)) {
        $error = "Phone number is required";
    } else {
        // Generate unique transaction reference
        $tx_ref = 'MWESO_' . time() . '_' . $user_id . '_' . rand(1000, 9999);
        
        // Clean and validate email
        if (empty($email)) {
            // Use a properly formatted email without duplication
            $clean_phone = preg_replace('/[^0-9]/', '', $phone);
            $email = 'user_' . $user_id . '_' . $clean_phone . '@mweso.com';
        } else {
            // Ensure email is valid and not malformed
            $email = filter_var($email, FILTER_SANITIZE_EMAIL);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = 'user_' . $user_id . '@mweso.com';
            }
        }
        
        // Clean phone number (remove any non-digits)
        $clean_phone = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($clean_phone) == 9) {
            $clean_phone = '256' . $clean_phone;
        } elseif (strlen($clean_phone) == 10 && substr($clean_phone, 0, 1) == '0') {
            $clean_phone = '256' . substr($clean_phone, 1);
        }
        
        try {
            $stmt = $pdo->prepare("INSERT INTO transactions (user_id, type, amount, reference, status) VALUES (?, 'deposit', ?, ?, 'pending')");
            $stmt->execute([$user_id, $amount, $tx_ref]);
            
            $_SESSION['pending_deposit'] = ['tx_ref' => $tx_ref, 'amount' => $amount];
            
            // Redirect to Flutterwave payment
            $redirect_url = "process_deposit.php?amount=" . urlencode($amount) . 
                           "&phone=" . urlencode($clean_phone) . 
                           "&email=" . urlencode($email) . 
                           "&name=" . urlencode($user['username']) . 
                           "&tx_ref=" . urlencode($tx_ref);
            
            header("Location: " . $redirect_url);
            exit();
            
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deposit - Mweso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); min-height: 100vh; }
        .navbar { background: white; padding: 15px 0; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .navbar .container { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .logo h2 { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .nav-links { display: flex; gap: 20px; align-items: center; flex-wrap: wrap; }
        .nav-links a { text-decoration: none; color: #333; padding: 8px 16px; border-radius: 20px; }
        .nav-links a:hover { background: #1a73e8; color: white; }
        .user-balance { background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; padding: 8px 16px; border-radius: 20px; font-weight: bold; }
        .deposit-container { max-width: 500px; margin: 50px auto; }
        .auth-card { background: white; border-radius: 24px; padding: 35px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .auth-card h2 { text-align: center; margin-bottom: 30px; color: #1a73e8; }
        .balance-card { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); color: white; border-radius: 15px; padding: 20px; text-align: center; margin: 20px 0; }
        .balance-amount { font-size: 2em; font-weight: bold; margin: 10px 0; }
        .form-group { margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; color: #333; }
        input { width: 100%; padding: 14px; border: 2px solid #e0e0e0; border-radius: 12px; font-size: 16px; }
        input:focus { outline: none; border-color: #1a73e8; }
        .amount-presets { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 10px; }
        .preset { padding: 10px; background: #f0f0f0; text-align: center; border-radius: 10px; cursor: pointer; transition: all 0.3s; }
        .preset:hover { background: #1a73e8; color: white; }
        .btn-primary { width: 100%; padding: 14px; background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; border: none; border-radius: 12px; font-size: 16px; font-weight: bold; cursor: pointer; margin-top: 10px; }
        .alert-error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 10px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
        .info-box { background: #e3f2fd; padding: 15px; border-radius: 10px; margin-top: 20px; font-size: 0.85em; }
        @media (max-width: 768px) { .amount-presets { grid-template-columns: repeat(2, 1fr); } }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <div class="logo"><h2><i class="fas fa-chart-line"></i> Mweso</h2></div>
            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="dashboard.php">Dashboard</a>
                <a href="deposit.php" class="active">Deposit</a>
                <span class="user-balance"><i class="fas fa-wallet"></i> <?php echo number_format($balance, 2); ?> UGX</span>
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="deposit-container">
            <div class="auth-card">
                <h2><i class="fas fa-money-bill-wave"></i> Deposit Funds</h2>
                
                <div class="balance-card">
                    <i class="fas fa-wallet"></i>
                    <div class="balance-amount">UGX <?php echo number_format($balance, 2); ?></div>
                    <small>Current Balance</small>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label><i class="fas fa-phone"></i> Mobile Money Number</label>
                        <input type="tel" name="phone" placeholder="0781234567" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" required>
                        <small style="color: #666;">Enter your MTN or Airtel number</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email (Optional)</label>
                        <input type="email" name="email" placeholder="your@email.com">
                        <small style="color: #666;">For payment receipts (optional)</small>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-money-bill-wave"></i> Amount (UGX)</label>
                        <input type="number" name="amount" id="amount" placeholder="Enter amount" min="5000" max="2000000" step="1000" required>
                        <div class="amount-presets">
                            <div class="preset" data-amount="10000">10,000</div>
                            <div class="preset" data-amount="25000">25,000</div>
                            <div class="preset" data-amount="50000">50,000</div>
                            <div class="preset" data-amount="100000">100,000</div>
                            <div class="preset" data-amount="250000">250,000</div>
                            <div class="preset" data-amount="500000">500,000</div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-primary">Proceed to Payment</button>
                </form>
                
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <strong>Payment Information:</strong><br>
                    Minimum: 5,000 UGX | Maximum: 2,000,000 UGX<br>
                    Supported: MTN Mobile Money, Airtel Money
                </div>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('.preset').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('amount').value = this.dataset.amount;
            });
        });
    </script>
</body>
</html>