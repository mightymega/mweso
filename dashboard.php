<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];
$balance = getUserBalance($pdo, $user_id);
$_SESSION['balance'] = $balance;

// Get user's bets
$stmt = $pdo->prepare("
    SELECT b.*, m.question, m.status as market_status 
    FROM bets b 
    JOIN markets m ON b.market_id = m.id 
    WHERE b.user_id = ? 
    ORDER BY b.created_at DESC 
    LIMIT 20
");
$stmt->execute([$user_id]);
$bets = $stmt->fetchAll();

// Get transactions
$stmt = $pdo->prepare("
    SELECT * FROM transactions 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 20
");
$stmt->execute([$user_id]);
$transactions = $stmt->fetchAll();

// Calculate stats
$total_bets = count($bets);
$active_bets = 0;
$total_deposits = 0;

foreach ($bets as $bet) {
    if ($bet['status'] == 'active') $active_bets++;
}

foreach ($transactions as $t) {
    if ($t['type'] == 'deposit' && $t['status'] == 'completed') {
        $total_deposits += $t['amount'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Mweso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; }
        
        .navbar { background: white; box-shadow: 0 2px 10px rgba(0,0,0,0.1); padding: 15px 0; position: sticky; top: 0; z-index: 100; }
        .container { max-width: 1300px; margin: 0 auto; padding: 20px; }
        .navbar .container { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .logo h2 { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .nav-links { display: flex; gap: 20px; align-items: center; flex-wrap: wrap; }
        .nav-links a { text-decoration: none; color: #333; padding: 8px 18px; border-radius: 25px; transition: all 0.3s; font-weight: 500; }
        .nav-links a:hover, .nav-links a.active { background: #1a73e8; color: white; }
        .user-balance { background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; padding: 8px 18px; border-radius: 25px; font-weight: bold; display: flex; align-items: center; gap: 8px; }
        
        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin: 30px 0; }
        .stat-card { background: white; border-radius: 20px; padding: 25px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.05); transition: transform 0.3s; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-icon { font-size: 2.5em; margin-bottom: 15px; }
        .stat-value { font-size: 2em; font-weight: bold; color: #1a73e8; }
        .stat-label { color: #666; margin-top: 5px; }
        
        /* Balance Card */
        .balance-card { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); color: white; border-radius: 20px; padding: 30px; margin: 30px 0; text-align: center; }
        .balance-amount { font-size: 3em; font-weight: bold; margin: 15px 0; }
        .balance-actions { display: flex; gap: 15px; justify-content: center; margin-top: 20px; flex-wrap: wrap; }
        .btn-deposit { background: #2e7d32; color: white; padding: 12px 30px; border-radius: 30px; text-decoration: none; font-weight: bold; display: inline-flex; align-items: center; gap: 8px; transition: transform 0.2s; }
        .btn-deposit:hover { transform: translateY(-2px); }
        .btn-bet { background: white; color: #1a73e8; padding: 12px 30px; border-radius: 30px; text-decoration: none; font-weight: bold; display: inline-flex; align-items: center; gap: 8px; transition: transform 0.2s; }
        .btn-bet:hover { transform: translateY(-2px); }
        
        /* Tables */
        .table-container { background: white; border-radius: 20px; overflow-x: auto; margin: 20px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f8f9fa; font-weight: bold; color: #555; }
        .status-active { color: #ff9800; font-weight: bold; }
        .status-won { color: #2e7d32; font-weight: bold; }
        .status-lost { color: #e53935; font-weight: bold; }
        .status-completed { color: #2e7d32; font-weight: bold; }
        .bet-yes { color: #2e7d32; font-weight: bold; }
        .bet-no { color: #e53935; font-weight: bold; }
        
        /* Alert */
        .alert-warning { background: #fff3cd; border: 1px solid #ffc107; border-radius: 12px; padding: 15px 20px; margin: 20px 0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; }
        .alert-warning .message { color: #856404; }
        
        .footer { background: white; padding: 30px 0; margin-top: 50px; text-align: center; color: #666; }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .balance-amount { font-size: 2em; }
            .balance-actions { flex-direction: column; }
            .alert-warning { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <div class="logo"><h2><i class="fas fa-chart-line"></i> Mweso</h2></div>
            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="dashboard.php" class="active">Dashboard</a>
                <a href="deposit.php">Deposit</a>
                <span class="user-balance"><i class="fas fa-wallet"></i> <?php echo number_format($balance, 2); ?> UGX</span>
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-wallet"></i></div>
                <div class="stat-value">UGX <?php echo number_format($balance, 2); ?></div>
                <div class="stat-label">Current Balance</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                <div class="stat-value"><?php echo $total_bets; ?></div>
                <div class="stat-label">Total Bets</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-play-circle"></i></div>
                <div class="stat-value"><?php echo $active_bets; ?></div>
                <div class="stat-label">Active Bets</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-arrow-down"></i></div>
                <div class="stat-value">UGX <?php echo number_format($total_deposits, 2); ?></div>
                <div class="stat-label">Total Deposits</div>
            </div>
        </div>

        <div class="balance-card">
            <i class="fas fa-wallet" style="font-size: 2em;"></i>
            <div class="balance-amount">UGX <?php echo number_format($balance, 2); ?></div>
            <p>Available to bet</p>
            <div class="balance-actions">
                <a href="deposit.php" class="btn-deposit"><i class="fas fa-plus-circle"></i> Deposit Funds</a>
                <a href="index.php" class="btn-bet"><i class="fas fa-chart-line"></i> Place a Bet</a>
            </div>
        </div>

        <?php if ($balance < 1000 && $balance > 0): ?>
            <div class="alert-warning">
                <div class="message">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <strong>Low Balance!</strong> You need at least 1,000 UGX to place a bet. Your current balance is <?php echo number_format($balance, 2); ?> UGX.
                </div>
                <a href="deposit.php" class="btn-deposit" style="background: #ff9800;"><i class="fas fa-plus-circle"></i> Add Funds</a>
            </div>
        <?php elseif ($balance < 1000 && $balance == 0): ?>
            <div class="alert-warning">
                <div class="message">
                    <i class="fas fa-info-circle"></i> 
                    <strong>No Funds!</strong> You need to deposit at least 1,000 UGX to start betting.
                </div>
                <a href="deposit.php" class="btn-deposit" style="background: #2e7d32;"><i class="fas fa-plus-circle"></i> Make a Deposit</a>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <h3 style="padding: 20px 0 0 20px;"><i class="fas fa-history"></i> Your Betting History</h3>
            <?php if (count($bets) > 0): ?>
                <table>
                    <thead>
                        <tr><th>Market</th><th>Prediction</th><th>Amount</th><th>Potential Payout</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bets as $bet): ?>
                            <tr>
                                <td style="max-width: 300px;"><?php echo htmlspecialchars(substr($bet['question'], 0, 50)); ?>...</td>
                                <td class="bet-<?php echo $bet['side']; ?>"><strong><?php echo strtoupper($bet['side']); ?></strong></td>
                                <td>UGX <?php echo number_format($bet['amount'], 2); ?></td>
                                <td>UGX <?php echo number_format($bet['potential_payout'] ?? $bet['amount'] * 1.5, 2); ?></td>
                                <td class="status-<?php echo $bet['status']; ?>"><?php echo ucfirst($bet['status']); ?></td>
                                <td><small><?php echo date('M d, H:i', strtotime($bet['created_at'])); ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-chart-line" style="font-size: 3em; color: #999;"></i>
                    <p style="margin-top: 15px;">No bets placed yet.</p>
                    <a href="index.php" class="btn-deposit" style="display: inline-block; margin-top: 15px;">Start Betting</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="table-container">
            <h3 style="padding: 20px 0 0 20px;"><i class="fas fa-exchange-alt"></i> Transaction History</h3>
            <?php if (count($transactions) > 0): ?>
                <table>
                    <thead>
                        <tr><th>Date</th><th>Type</th><th>Amount</th><th>Reference</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td><?php echo date('M d, H:i', strtotime($t['created_at'])); ?></td>
                                <td><strong><?php echo ucfirst($t['type']); ?></strong></td>
                                <td style="color: <?php echo $t['type'] == 'deposit' ? '#2e7d32' : '#e53935'; ?>">
                                    <?php echo $t['type'] == 'deposit' ? '+' : ''; ?>UGX <?php echo number_format(abs($t['amount']), 2); ?>
                                </td>
                                <td><small><?php echo $t['reference']; ?></small></td>
                                <td class="status-<?php echo $t['status']; ?>"><?php echo ucfirst($t['status']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-history" style="font-size: 3em; color: #999;"></i>
                    <p style="margin-top: 15px;">No transactions yet.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="footer">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Mweso - Predict on Uganda's future events</p>
        </div>
    </div>
</body>
</html>