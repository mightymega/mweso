<?php
require_once 'config.php';

$market_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch market details
$stmt = $pdo->prepare("
    SELECT m.*, 
           ROUND(m.yes_pool / (m.yes_pool + m.no_pool) * 100, 1) as yes_probability,
           ROUND(m.no_pool / (m.yes_pool + m.no_pool) * 100, 1) as no_probability,
           (m.yes_pool + m.no_pool) as total_liquidity
    FROM markets m
    WHERE m.id = ? AND m.status = 'active'
");
$stmt->execute([$market_id]);
$market = $stmt->fetch();

if (!$market) {
    header("Location: index.php");
    exit;
}

$user_balance = isLoggedIn() ? getUserBalance($pdo, $_SESSION['user_id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($market['question']); ?> - Mweso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f6fa; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        
        /* Navbar */
        .navbar { background: white; box-shadow: 0 2px 10px rgba(0,0,0,0.1); padding: 15px 0; }
        .navbar .container { display: flex; justify-content: space-between; align-items: center; }
        .logo h2 { color: #1a73e8; }
        .nav-links { display: flex; align-items: center; gap: 20px; }
        .nav-links a { color: #333; text-decoration: none; font-weight: 500; }
        .nav-links a:hover { color: #1a73e8; }
        .user-balance { background: #e8f5e9; color: #2e7d32; padding: 8px 16px; border-radius: 20px; font-weight: 600; }
        
        /* Buttons */
        .btn { padding: 12px 24px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; transition: all 0.3s; text-decoration: none; display: inline-block; }
        .btn-primary { background: #1a73e8; color: white; }
        .btn-primary:hover { background: #1557b0; }
        .btn-success { background: #2e7d32; color: white; }
        .btn-success:hover { background: #1b5e20; }
        .btn-danger { background: #e53935; color: white; }
        .btn-danger:hover { background: #c62828; }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        
        /* Market Header */
        .market-header { background: white; border-radius: 20px; padding: 30px; margin: 20px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .market-header h1 { font-size: 28px; color: #1a1a2e; }
        .market-meta { display: flex; gap: 30px; margin-top: 15px; color: #666; }
        .market-meta span { display: flex; align-items: center; gap: 8px; }
        
        /* Probability Section */
        .probability-section { background: white; border-radius: 20px; padding: 30px; margin: 20px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .probability-section h3 { color: #1a1a2e; margin-bottom: 20px; }
        .probability-bar { background: #e0e0e0; border-radius: 10px; overflow: hidden; height: 40px; position: relative; }
        .probability-fill { height: 100%; background: linear-gradient(90deg, #2e7d32, #4caf50); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; transition: width 0.5s; }
        .probability-stats { display: flex; justify-content: space-between; margin-top: 15px; font-weight: 500; }
        .prob-yes { color: #2e7d32; }
        .prob-no { color: #e53935; }
        
        /* Bet Section */
        .bet-section { background: white; border-radius: 20px; padding: 30px; margin: 30px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .bet-section h3 { color: #1a1a2e; margin-bottom: 20px; }
        .bet-options { display: flex; gap: 20px; margin: 20px 0; }
        .bet-card { flex: 1; text-align: center; padding: 30px; border-radius: 15px; cursor: pointer; transition: all 0.3s; border: 3px solid #e0e0e0; background: #fafafa; }
        .bet-card:hover { transform: translateY(-5px); box-shadow: 0 5px 20px rgba(0,0,0,0.1); }
        .bet-card.selected-yes { background: #e8f5e9; border-color: #2e7d32; }
        .bet-card.selected-no { background: #ffebee; border-color: #e53935; }
        .bet-card i { font-size: 2.5em; }
        .bet-card h2 { margin: 10px 0; }
        .bet-card p { color: #666; margin: 5px 0; }
        
        .amount-input { margin: 20px 0; }
        .amount-input input { width: 100%; padding: 15px; font-size: 1.2em; text-align: center; border: 2px solid #e0e0e0; border-radius: 10px; transition: border-color 0.3s; }
        .amount-input input:focus { outline: none; border-color: #1a73e8; }
        
        .bet-preview { background: #f8f9fa; padding: 20px; border-radius: 15px; margin: 20px 0; border: 2px dashed #ddd; }
        .bet-preview-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
        .bet-preview-item { text-align: center; }
        .bet-preview-item strong { display: block; color: #666; font-size: 0.9em; margin-bottom: 5px; }
        .bet-preview-item .value { font-size: 1.2em; font-weight: 600; color: #1a1a2e; }
        .bet-preview-item .value.win { color: #2e7d32; }
        .bet-preview-item .value.profit { color: #2e7d32; }
        
        .insufficient { background: #fff3cd; text-align: center; padding: 30px; border-radius: 10px; margin: 20px 0; border: 2px solid #ffc107; }
        .insufficient i { font-size: 3em; color: #ff9800; }
        .insufficient h3 { margin: 15px 0; color: #856404; }
        .insufficient p { color: #856404; margin-bottom: 15px; }
        
        /* Login prompt */
        .login-prompt { background: white; border-radius: 20px; padding: 50px; text-align: center; margin: 30px 0; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .login-prompt i { font-size: 4em; color: #999; margin-bottom: 20px; }
        .login-prompt h3 { color: #1a1a2e; margin-bottom: 10px; }
        .login-prompt p { color: #666; }
        .login-prompt a { color: #1a73e8; text-decoration: none; font-weight: 600; }
        .login-prompt a:hover { text-decoration: underline; }
        
        @media (max-width: 768px) {
            .bet-options { flex-direction: column; }
            .market-meta { flex-direction: column; gap: 10px; }
            .nav-links { gap: 10px; flex-wrap: wrap; }
            .bet-preview-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container">
            <div class="logo"><h2><i class="fas fa-chart-line"></i> Mweso</h2></div>
            <div class="nav-links">
                <a href="index.php">Home</a>
                <a href="markets.php">Markets</a>
                <?php if (isLoggedIn()): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="deposit.php">Deposit</a>
                    <span class="user-balance"><i class="fas fa-wallet"></i> <?php echo number_format($user_balance, 2); ?> UGX</span>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                    <a href="register.php">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Market Header -->
        <div class="market-header">
            <h1><?php echo htmlspecialchars($market['question']); ?></h1>
            <div class="market-meta">
                <span><i class="fas fa-calendar"></i> Resolves: <?php echo date('F d, Y', strtotime($market['end_date'])); ?></span>
                <span><i class="fas fa-chart-line"></i> Total Pool: <?php echo number_format($market['total_liquidity'], 0); ?> UGX</span>
                <span><i class="fas fa-tag"></i> <?php echo htmlspecialchars($market['category']); ?></span>
            </div>
            <?php if (!empty($market['description'])): ?>
                <p style="margin-top: 15px; color: #555;"><?php echo nl2br(htmlspecialchars($market['description'])); ?></p>
            <?php endif; ?>
        </div>

        <!-- Probability Section -->
        <div class="probability-section">
            <h3><i class="fas fa-chart-bar"></i> Current Market Probability</h3>
            <div class="probability-bar">
                <div class="probability-fill" style="width: <?php echo $market['yes_probability']; ?>%;">
                    YES: <?php echo $market['yes_probability']; ?>%
                </div>
            </div>
            <div class="probability-stats">
                <span class="prob-yes"><i class="fas fa-arrow-up"></i> YES Pool: <?php echo number_format($market['yes_pool'], 0); ?> UGX</span>
                <span class="prob-no"><i class="fas fa-arrow-down"></i> NO Pool: <?php echo number_format($market['no_pool'], 0); ?> UGX</span>
            </div>
        </div>

        <?php if (isLoggedIn()): ?>
            <?php if ($user_balance < 1000): ?>
                <div class="insufficient">
                    <i class="fas fa-exclamation-triangle"></i>
                    <h3>Insufficient Balance!</h3>
                    <p>You need at least 1,000 UGX to place a bet.</p>
                    <a href="deposit.php" class="btn btn-success"><i class="fas fa-plus-circle"></i> Deposit Funds Now</a>
                </div>
            <?php endif; ?>

            <div class="bet-section">
                <h3><i class="fas fa-hand-holding-usd"></i> Place Your Bet</h3>
                <div class="bet-options">
                    <div class="bet-card" id="betYes" onclick="selectBet('yes')">
                        <i class="fas fa-thumbs-up" style="color: #2e7d32;"></i>
                        <h2>YES</h2>
                        <p>Price: <?php echo round(($market['yes_pool'] / max($market['yes_pool'] + $market['no_pool'], 1)) * 500, 2); ?> UGX/share</p>
                        <p style="color: #2e7d32; font-weight: 600;"><?php echo $market['yes_probability']; ?>% chance</p>
                    </div>
                    <div class="bet-card" id="betNo" onclick="selectBet('no')">
                        <i class="fas fa-thumbs-down" style="color: #e53935;"></i>
                        <h2>NO</h2>
                        <p>Price: <?php echo round(($market['no_pool'] / max($market['yes_pool'] + $market['no_pool'], 1)) * 500, 2); ?> UGX/share</p>
                        <p style="color: #e53935; font-weight: 600;"><?php echo $market['no_probability']; ?>% chance</p>
                    </div>
                </div>

                <div class="amount-input">
                    <label style="display: block; margin-bottom: 8px; font-weight: 500; color: #555;">Enter Amount (UGX)</label>
                    <input type="number" id="betAmount" placeholder="Minimum 1,000 UGX" min="1000" step="1000">
                </div>

                <div id="betPreview" class="bet-preview" style="display: none;"></div>

                <button class="btn btn-primary" id="placeBetBtn" style="width: 100%; padding: 15px; font-size: 1.1em;" onclick="placeBet()" disabled>
                    Select YES or NO to continue
                </button>
            </div>
        <?php else: ?>
            <div class="login-prompt">
                <i class="fas fa-lock"></i>
                <h3>Login to Place Bets</h3>
                <p><a href="login.php">Login</a> or <a href="register.php">Register</a> to start predicting and winning!</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
        let selectedSide = null;
        const yesPool = <?php echo $market['yes_pool']; ?>;
        const noPool = <?php echo $market['no_pool']; ?>;
        const userBalance = <?php echo $user_balance; ?>;
        const marketId = <?php echo $market_id; ?>;

        function selectBet(side) {
            selectedSide = side;
            
            // Reset styles
            document.getElementById('betYes').className = 'bet-card';
            document.getElementById('betNo').className = 'bet-card';
            
            if (side === 'yes') {
                document.getElementById('betYes').classList.add('selected-yes');
                document.getElementById('placeBetBtn').className = 'btn btn-success';
                document.getElementById('placeBetBtn').innerHTML = '<i class="fas fa-thumbs-up"></i> Place YES Bet';
            } else {
                document.getElementById('betNo').classList.add('selected-no');
                document.getElementById('placeBetBtn').className = 'btn btn-danger';
                document.getElementById('placeBetBtn').innerHTML = '<i class="fas fa-thumbs-down"></i> Place NO Bet';
            }
            
            document.getElementById('placeBetBtn').disabled = false;
            updatePreview();
        }

        function updatePreview() {
            const amount = parseFloat(document.getElementById('betAmount').value);
            if (!selectedSide || !amount || amount < 1000) {
                document.getElementById('betPreview').style.display = 'none';
                return;
            }
            
            const totalPool = yesPool + noPool;
            let sharePrice, shares, actualCost, potentialPayout;
            
            if (selectedSide === 'yes') {
                sharePrice = (yesPool / totalPool) * 500;
            } else {
                sharePrice = (noPool / totalPool) * 500;
            }
            
            shares = Math.floor(amount / sharePrice);
            actualCost = shares * sharePrice;
            potentialPayout = shares * 500;
            
            if (shares < 1) {
                document.getElementById('betPreview').innerHTML = '<div style="color: #e53935; text-align: center;"><i class="fas fa-exclamation-circle"></i> Amount too low. Minimum share price is ' + sharePrice.toFixed(2) + ' UGX</div>';
                document.getElementById('betPreview').style.display = 'block';
                return;
            }
            
            document.getElementById('betPreview').innerHTML = `
                <h4 style="margin-bottom: 15px; color: #1a1a2e;">Bet Summary</h4>
                <div class="bet-preview-grid">
                    <div class="bet-preview-item">
                        <strong>Shares to Buy</strong>
                        <div class="value">${shares} shares</div>
                    </div>
                    <div class="bet-preview-item">
                        <strong>Total Cost</strong>
                        <div class="value">${actualCost.toLocaleString()} UGX</div>
                    </div>
                    <div class="bet-preview-item">
                        <strong>Potential Payout</strong>
                        <div class="value win">${potentialPayout.toLocaleString()} UGX</div>
                    </div>
                    <div class="bet-preview-item">
                        <strong>Potential Profit</strong>
                        <div class="value profit">+${(potentialPayout - actualCost).toLocaleString()} UGX</div>
                    </div>
                </div>
            `;
            document.getElementById('betPreview').style.display = 'block';
        }

        function placeBet() {
            const amount = parseFloat(document.getElementById('betAmount').value);
            
            if (!selectedSide) {
                alert('Please select YES or NO');
                return;
            }
            
            if (!amount || amount < 1000) {
                alert('Minimum bet is 1,000 UGX');
                return;
            }
            
            if (amount > userBalance) {
                alert('Insufficient balance! Please deposit funds first.');
                window.location.href = 'deposit.php';
                return;
            }
            
            const totalPool = yesPool + noPool;
            let sharePrice;
            if (selectedSide === 'yes') {
                sharePrice = (yesPool / totalPool) * 500;
            } else {
                sharePrice = (noPool / totalPool) * 500;
            }
            const shares = Math.floor(amount / sharePrice);
            const actualCost = shares * sharePrice;
            
            if (confirm(`Place ${selectedSide.toUpperCase()} bet?\n\nShares: ${shares}\nCost: ${actualCost.toLocaleString()} UGX\nPotential payout: ${(shares * 500).toLocaleString()} UGX`)) {
                const btn = document.getElementById('placeBetBtn');
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                
                fetch('place_bet.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        market_id: marketId,
                        side: selectedSide,
                        amount: actualCost,
                        shares: shares
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('✅ Bet placed successfully!');
                        location.reload();
                    } else {
                        alert('Error: ' + data.error);
                        btn.disabled = false;
                        btn.innerHTML = `Place ${selectedSide.toUpperCase()} Bet`;
                    }
                })
                .catch(error => {
                    alert('❌ Failed to place bet. Please try again.');
                    btn.disabled = false;
                    btn.innerHTML = `Place ${selectedSide.toUpperCase()} Bet`;
                });
            }
        }

        document.getElementById('betAmount').addEventListener('input', updatePreview);
    </script>
</body>
</html>