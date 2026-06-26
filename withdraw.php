<?php
// withdraw.php - Request withdrawal
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$error = '';
$success = '';
$user_id = $_SESSION['user_id'];

// Get user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$current_balance = $user['balance'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $phone = $_POST['phone'] ?? '';
    
    if ($amount < 10000) {
        $error = "Minimum withdrawal is 10,000 UGX";
    } elseif ($amount > $current_balance) {
        $error = "Insufficient balance. You have " . number_format($current_balance) . " UGX";
    } elseif ($amount > 1000000) {
        $error = "Maximum withdrawal is 1,000,000 UGX";
    } elseif (empty($phone)) {
        $error = "Phone number is required";
    } else {
        // For now, store withdrawal request (admin will process)
        $stmt = $pdo->prepare("INSERT INTO withdrawal_requests (user_id, amount, phone, status) VALUES (?, ?, ?, 'pending')");
        $stmt->execute([$user_id, $amount, $phone]);
        
        $success = "Withdrawal request submitted! Admin will process it within 24 hours.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Withdraw Funds - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); min-height: 100vh; }
        .navbar { background: white; padding: 15px 0; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .navbar .container { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .logo h2 { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); background-clip: text; -webkit-background-clip: text; color: transparent; }
        .nav-links { display: flex; gap: 20px; align-items: center; flex-wrap: wrap; }
        .nav-links a { text-decoration: none; color: #333; padding: 8px 16px; border-radius: 20px; }
        .nav-links a:hover { background: #1a73e8; color: white; }
        .user-balance { background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; padding: 8px 16px; border-radius: 20px; font-weight: bold; }
        .withdraw-container { max-width: 550px; margin: 50px auto; }
        .withdraw-card { background: white; border-radius: 24px; padding: 35px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); }
        .header { text-align: center; margin-bottom: 30px; }
        .balance-box { background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%); color: white; padding: 20px; border-radius: 15px; text-align: center; margin-bottom: 30px; }
        .balance-amount { font-size: 2em; font-weight: bold; margin: 10px 0; }
        .form-group { margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; color: #333; }
        input { width: 100%; padding: 14px; border: 2px solid #e0e0e0; border-radius: 12px; font-size: 16px; }
        .withdraw-btn { width: 100%; padding: 16px; background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%); color: white; border: none; border-radius: 12px; font-size: 18px; font-weight: bold; cursor: pointer; margin-top: 16px; }
        .alert { padding: 12px; border-radius: 10px; margin-bottom: 20px; }
        .alert.error { background: #f8d7da; color: #721c24; }
        .alert.success { background: #d4edda; color: #155724; }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <div class="logo"><h2><i class="fas fa-chart-line"></i> <?php echo SITE_NAME; ?></h2></div>
            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="dashboard.php">Dashboard</a>
                <a href="deposit.php">Deposit</a>
                <a href="withdraw.php" class="active">Withdraw</a>
                <span class="user-balance"><i class="fas fa-wallet"></i> <?php echo number_format($current_balance, 2); ?> UGX</span>
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="withdraw-container">
            <div class="withdraw-card">
                <div class="header">
                    <i class="fas fa-download" style="font-size: 3em; color: #ff9800;"></i>
                    <h1>Withdraw Funds</h1>
                    <p>Withdraw your winnings to mobile money</p>
                </div>

                <div class="balance-box">
                    <i class="fas fa-wallet"></i>
                    <div class="balance-amount">UGX <?php echo number_format($current_balance, 2); ?></div>
                    <small>Available Balance</small>
                </div>

                <?php if ($error): ?>
                    <div class="alert error"><?php echo $error; ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert success"><?php echo $success; ?></div>
                <?php endif; ?>

                <form method="POST">
                    <div class="form-group">
                        <label><i class="fas fa-phone"></i> Mobile Money Number</label>
                        <input type="tel" name="phone" placeholder="e.g., 0781234567" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-money-bill-wave"></i> Amount (UGX)</label>
                        <input type="number" name="amount" placeholder="Enter amount" min="10000" max="<?php echo min($current_balance, 1000000); ?>" required>
                    </div>

                    <button type="submit" class="withdraw-btn"><i class="fas fa-download"></i> Request Withdrawal</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>