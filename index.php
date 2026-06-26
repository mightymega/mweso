<?php
require_once 'config.php';






// Track visitor on home page
$today = date('Y-m-d');
$user_ip = $_SERVER['REMOTE_ADDR'];

// Check if visitor already counted today
$stmt = $pdo->prepare("SELECT id FROM visitor_tracking WHERE ip_address = ? AND DATE(visit_date) = ?");
$stmt->execute([$user_ip, $today]);
if (!$stmt->fetch()) {
    $stmt = $pdo->prepare("INSERT INTO visitor_tracking (ip_address, visit_date) VALUES (?, NOW())");
    $stmt->execute([$user_ip]);
}

// Rest of your index.php code...

// Get active markets
$stmt = $pdo->prepare("
    SELECT m.*, 
           ROUND(m.yes_pool / (m.yes_pool + m.no_pool) * 100, 1) as yes_probability,
           ROUND(m.no_pool / (m.yes_pool + m.no_pool) * 100, 1) as no_probability,
           (m.yes_pool + m.no_pool) as total_liquidity,
           ROUND(m.yes_pool / (m.yes_pool + m.no_pool), 4) as yes_share_price,
           ROUND(m.no_pool / (m.yes_pool + m.no_pool), 4) as no_share_price
    FROM markets m
    WHERE m.status = 'active' AND m.end_date > NOW()
    ORDER BY m.created_at DESC
");
$stmt->execute();
$markets = $stmt->fetchAll();

// Update session balance if user is logged in
if (isset($_SESSION['user_id'])) {
    $_SESSION['balance'] = getUserBalance($pdo, $_SESSION['user_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mweso - Predict & Win on Uganda Events</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; }
        
        /* Navbar */
        .navbar { background: white; box-shadow: 0 2px 10px rgba(0,0,0,0.1); padding: 15px 0; position: sticky; top: 0; z-index: 100; }
        .container { max-width: 1300px; margin: 0 auto; padding: 0 20px; }
        .navbar .container { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .logo h2 { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .logo span { font-size: 12px; background: #e53935; color: white; padding: 2px 8px; border-radius: 20px; margin-left: 8px; }
        .nav-links { display: flex; gap: 20px; align-items: center; flex-wrap: wrap; }
        .nav-links a { text-decoration: none; color: #333; padding: 8px 18px; border-radius: 25px; transition: all 0.3s; font-weight: 500; }
        .nav-links a:hover, .nav-links a.active { background: #1a73e8; color: white; }
        .user-balance { background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%); color: white; padding: 8px 18px; border-radius: 25px; font-weight: bold; display: flex; align-items: center; gap: 8px; }
        
        /* Hero */
        .hero { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); border-radius: 24px; padding: 60px 40px; margin: 30px 0; color: white; text-align: center; }
        .hero h1 { font-size: 2.5em; margin-bottom: 15px; }
        .hero p { font-size: 1.1em; opacity: 0.9; }
        
        /* Balance Alert */
        .balance-alert { background: #fff3cd; border: 1px solid #ffc107; border-radius: 12px; padding: 15px 20px; margin: 20px 0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; }
        .balance-alert .message { color: #856404; }
        .balance-alert .message i { margin-right: 10px; }
        .btn-deposit { background: #2e7d32; color: white; padding: 8px 20px; border-radius: 25px; text-decoration: none; font-weight: bold; }
        
        /* Markets Grid */
        .markets-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 25px; margin: 30px 0; }
        .market-card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 5px 20px rgba(0,0,0,0.08); cursor: pointer; transition: all 0.3s; }
        .market-card:hover { transform: translateY(-5px); box-shadow: 0 15px 35px rgba(0,0,0,0.12); }
        .card-header { background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%); color: white; padding: 20px; }
        .card-header h3 { font-size: 1.1em; margin-bottom: 10px; line-height: 1.4; }
        .market-stats { display: flex; justify-content: space-between; font-size: 0.8em; opacity: 0.9; margin-top: 10px; }
        .card-body { padding: 20px; }
        .price-container { display: flex; gap: 15px; margin: 15px 0; }
        .price-box { flex: 1; text-align: center; padding: 12px; border-radius: 12px; }
        .price-box.yes { background: #e8f5e9; border: 2px solid #2e7d32; }
        .price-box.no { background: #ffebee; border: 2px solid #e53935; }
        .price-label { font-size: 0.75em; color: #666; }
        .price-value { font-size: 1.3em; font-weight: bold; }
        .price-value.yes { color: #2e7d32; }
        .price-value.no { color: #e53935; }
        .probability-bar { background: #e0e0e0; border-radius: 10px; height: 30px; overflow: hidden; margin: 15px 0; }
        .probability-fill { background: linear-gradient(90deg, #2e7d32 0%, #1b5e20 100%); height: 100%; display: flex; align-items: center; justify-content: flex-end; padding-right: 10px; color: white; font-weight: bold; font-size: 0.85em; }
        .market-details { display: flex; justify-content: space-between; padding-top: 15px; border-top: 1px solid #eee; }
        .detail-item { text-align: center; }
        .detail-label { font-size: 0.7em; color: #999; }
        .detail-value { font-weight: bold; color: #333; }
        .footer { background: white; padding: 30px 0; margin-top: 50px; text-align: center; color: #666; }
        
        @media (max-width: 768px) {
            .markets-grid { grid-template-columns: 1fr; }
            .hero h1 { font-size: 1.8em; }
            .balance-alert { flex-direction: column; text-align: center; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <div class="logo">
                <h2><i class="fas fa-chart-line"></i> Mweso</h2>
                <span>LIVE</span>
            </div>
            <div class="nav-links">
                <a href="index.php" class="active">Home</a>
                <?php if (isLoggedIn()): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="deposit.php">Deposit</a>
                    <span class="user-balance"><i class="fas fa-wallet"></i> <?php echo number_format($_SESSION['balance'] ?? 0, 2); ?> UGX</span>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="hero">
            <h1><i class="fas fa-chart-line"></i> Predict. Trade. Win.</h1>
            <p>Trade YES/NO shares on Uganda's biggest events | Each share = 500 UGX at resolution</p>
        </div>

        <?php if (isLoggedIn()): ?>
            <?php $balance = $_SESSION['balance'] ?? 0; ?>
            <?php if ($balance < 1000): ?>
                <div class="balance-alert">
                    <div class="message">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <strong>Low Balance!</strong> You need at least 1,000 UGX to place bets. Your current balance is <?php echo number_format($balance, 2); ?> UGX.
                    </div>
                    <a href="deposit.php" class="btn-deposit"><i class="fas fa-plus-circle"></i> Deposit Funds</a>
                </div>
            <?php else: ?>
                <div class="balance-alert" style="background: #e8f5e9; border-color: #2e7d32;">
                    <div class="message" style="color: #2e7d32;">
                        <i class="fas fa-check-circle"></i> 
                        <strong>Ready to Bet!</strong> Your balance of <?php echo number_format($balance, 2); ?> UGX is sufficient to place bets. Minimum bet is 1,000 UGX.
                    </div>
                    <a href="#markets" class="btn-deposit" style="background: #1a73e8;"><i class="fas fa-chart-line"></i> Start Betting</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <h2 style="margin: 30px 0 20px;"><i class="fas fa-chart-line"></i> Active Markets</h2>

        <?php if (count($markets) > 0): ?>
            <div class="markets-grid" id="markets">
                <?php foreach ($markets as $market): ?>
                    <div class="market-card" onclick="window.location.href='market.php?id=<?php echo $market['id']; ?>'">
                        <div class="card-header">
                            <h3><?php echo htmlspecialchars($market['question']); ?></h3>
                            <div class="market-stats">
                                <span><i class="fas fa-tag"></i> <?php echo htmlspecialchars($market['category'] ?? 'General'); ?></span>
                                <span><i class="fas fa-clock"></i> <?php echo date('M d, Y', strtotime($market['end_date'])); ?></span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="price-container">
                                <div class="price-box yes">
                                    <div class="price-label">YES Share</div>
                                    <div class="price-value yes"><?php echo round($market['yes_share_price'] * 500); ?> UGX</div>
                                    <div class="price-label"><?php echo $market['yes_probability']; ?>% chance</div>
                                </div>
                                <div class="price-box no">
                                    <div class="price-label">NO Share</div>
                                    <div class="price-value no"><?php echo round($market['no_share_price'] * 500); ?> UGX</div>
                                    <div class="price-label"><?php echo $market['no_probability']; ?>% chance</div>
                                </div>
                            </div>
                            <div class="probability-bar">
                                <div class="probability-fill" style="width: <?php echo $market['yes_probability']; ?>%">
                                    YES: <?php echo $market['yes_probability']; ?>%
                                </div>
                            </div>
                            <div class="market-details">
                                <div class="detail-item">
                                    <div class="detail-label">Total Pool</div>
                                    <div class="detail-value"><?php echo number_format($market['total_liquidity'], 0); ?> UGX</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">YES Pool</div>
                                    <div class="detail-value"><?php echo number_format($market['yes_pool'], 0); ?> UGX</div>
                                </div>
                                <div class="detail-item">
                                    <div class="detail-label">NO Pool</div>
                                    <div class="detail-value"><?php echo number_format($market['no_pool'], 0); ?> UGX</div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 60px; background: white; border-radius: 20px;">
                <i class="fas fa-chart-line" style="font-size: 3em; color: #999;"></i>
                <h3>No active markets at the moment</h3>
                <p>Check back soon for new prediction markets!</p>
            </div>
        <?php endif; ?>
    </div>

    <div class="footer">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Mweso - Predict on Uganda's future events</p>
        </div>
    </div>
</body>
</html>