<?php
// payment-test.php - Standalone payment page (No login required)
require_once 'config.php';

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Your Flutterwave credentials
$secretKey = 'FLWSECK-ccefb6ac2eb08256121ab99dcc89ebd1-19ea81c7299vt-X';
$publicKey = ' FLWPUBK-dedb03bfc684565b18e19a6e7c607a2c-X  '; // Replace with your public key

$error = '';
$success = '';
$payment_url = '';

// Process payment request
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $amount = floatval($_POST['amount'] ?? 0);
    $phone = $_POST['phone'] ?? '';
    $email = $_POST['email'] ?? '';
    $full_name = $_POST['full_name'] ?? 'Customer';
    $user_id = 0; // No user logged in
    
    // Validate inputs
    if ($amount < 5000) {
        $error = "Minimum deposit is UGX 5,000";
    } elseif ($amount > 2000000) {
        $error = "Maximum deposit is UGX 2,000,000";
    } elseif (empty($phone)) {
        $error = "Phone number is required";
    } elseif (empty($full_name)) {
        $error = "Full name is required";
    } else {
        // Generate unique transaction reference
        $tx_ref = 'DEP_' . time() . '_' . rand(10000, 99999) . '_' . rand(1000, 9999);
        
        // Save pending transaction (user_id = 0 for non-logged in)
        $stmt = $pdo->prepare("INSERT INTO transactions (user_id, type, amount, reference, status, customer_phone, customer_name) VALUES (0, 'deposit', ?, ?, 'pending', ?, ?)");
        $stmt->execute([$amount, $tx_ref, $phone, $full_name]);
        $transaction_id = $pdo->lastInsertId();
        
        // Prepare data for Flutterwave
        $postData = [
            'tx_ref' => $tx_ref,
            'amount' => $amount,
            'currency' => 'UGX',
            'redirect_url' => SITE_URL . '/payment-test.php?verify=' . $tx_ref,
            'payment_options' => 'mobilemoneyuganda,card',
            'customer' => [
                'email' => $email ?: $phone . '@customer.com',
                'phonenumber' => $phone,
                'name' => $full_name
            ],
            'customizations' => [
                'title' => SITE_NAME . ' Deposit',
                'description' => 'Add funds to your account',
                'logo' => SITE_URL . '/logo.png'
            ]
        ];
        
        // Initialize payment with Flutterwave API
        $curl = curl_init();
        
        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://api.flutterwave.com/v3/payments',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => json_encode($postData),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $secretKey,
                'Content-Type: application/json'
            ],
        ]);
        
        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);
        
        if ($err) {
            $error = "cURL Error: " . $err;
            $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?")->execute([$transaction_id]);
        } else {
            $result = json_decode($response, true);
            
            if ($result && isset($result['status']) && $result['status'] === 'success') {
                if (isset($result['data']['link'])) {
                    $payment_url = $result['data']['link'];
                    // Store in session for later use
                    $_SESSION['pending_tx_ref'] = $tx_ref;
                    $_SESSION['pending_amount'] = $amount;
                    $_SESSION['pending_phone'] = $phone;
                    
                    // Redirect to payment page
                    header("Location: " . $payment_url);
                    exit();
                } else {
                    $error = "Payment link not received. Please try again.";
                    $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?")->execute([$transaction_id]);
                }
            } else {
                $error = $result['message'] ?? 'Failed to initialize payment. Please try again.';
                $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?")->execute([$transaction_id]);
            }
        }
    }
}

// Handle payment verification
if (isset($_GET['verify'])) {
    $tx_ref = $_GET['verify'];
    
    // Verify payment with Flutterwave
    $curl = curl_init();
    
    curl_setopt_array($curl, [
        CURLOPT_URL => 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . $tx_ref,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/json'
        ],
    ]);
    
    $response = curl_exec($curl);
    curl_close($curl);
    
    $result = json_decode($response, true);
    
    if ($result && isset($result['status']) && $result['status'] === 'success') {
        $paymentData = $result['data'];
        $paymentStatus = $paymentData['status'];
        $amount = $paymentData['amount'];
        $customer_phone = $paymentData['customer']['phonenumber'] ?? '';
        
        if ($paymentStatus === 'successful') {
            // Check if already processed
            $stmt = $pdo->prepare("SELECT * FROM transactions WHERE reference = ? AND status = 'completed'");
            $stmt->execute([$tx_ref]);
            
            if (!$stmt->fetch()) {
                // Update transaction as completed
                $pdo->prepare("UPDATE transactions SET status = 'completed' WHERE reference = ?")->execute([$tx_ref]);
                
                // Get transaction details
                $stmt = $pdo->prepare("SELECT * FROM transactions WHERE reference = ?");
                $stmt->execute([$tx_ref]);
                $transaction = $stmt->fetch();
                
                $success = "Payment successful! UGX " . number_format($amount) . " has been processed.";
                $success_phone = $customer_phone;
                
                // Send SMS notification (optional - you can implement later)
                // sendSMS($customer_phone, "Your deposit of UGX ".number_format($amount)." was successful. Reference: $tx_ref");
            } else {
                $success = "Payment already processed.";
            }
        } else {
            $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE reference = ?")->execute([$tx_ref]);
            $error = "Payment was not successful. Status: " . $paymentStatus;
        }
    } else {
        $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE reference = ?")->execute([$tx_ref]);
        $error = "Unable to verify payment. Please contact support.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deposit Funds - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        .container {
            max-width: 550px;
            margin: 50px auto;
            padding: 20px;
        }

        .payment-card {
            background: white;
            border-radius: 20px;
            padding: 35px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #667eea;
            margin-bottom: 10px;
            font-size: 1.8em;
        }

        .header p {
            color: #666;
            font-size: 0.9em;
        }

        .logo {
            text-align: center;
            margin-bottom: 20px;
        }

        .logo i {
            font-size: 3em;
            color: #667eea;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #333;
        }

        input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 1em;
            transition: border-color 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #667eea;
        }

        .amount-presets {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 10px;
        }

        .preset-btn {
            padding: 10px;
            background: #f0f0f0;
            border: 2px solid #ddd;
            border-radius: 8px;
            cursor: pointer;
            text-align: center;
            font-weight: bold;
            transition: all 0.3s;
        }

        .preset-btn:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .pay-btn {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #00d25b 0%, #00b84c 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1em;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
            transition: transform 0.3s;
        }

        .pay-btn:hover {
            transform: translateY(-2px);
        }

        .pay-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .alert {
            padding: 12px 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .alert.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .info-box {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            font-size: 0.85em;
        }

        .info-box i {
            color: #667eea;
            margin-right: 8px;
        }

        .info-box ul {
            margin-left: 20px;
            margin-top: 10px;
        }

        .info-box li {
            margin: 5px 0;
        }

        .home-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: white;
            text-decoration: none;
        }

        .home-link:hover {
            text-decoration: underline;
        }

        .payment-methods {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin: 20px 0;
        }

        .method-badge {
            background: #f0f0f0;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8em;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        @media (max-width: 768px) {
            .container {
                margin: 20px auto;
            }
            .payment-card {
                padding: 25px;
            }
            .amount-presets {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="payment-card">
            <div class="logo">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="header">
                <h1><?php echo SITE_NAME; ?> Deposit</h1>
                <p>Add funds to your betting account</p>
            </div>

            <?php if ($error): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                    <div style="margin-top: 10px; font-size: 0.9em;">
                        <strong>Transaction Reference:</strong> <?php echo htmlspecialchars($tx_ref); ?><br>
                        <?php if (isset($success_phone)): ?>
                            <strong>Phone:</strong> <?php echo htmlspecialchars($success_phone); ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="text-align: center; margin-top: 20px;">
                    <a href="payment-test.php" class="pay-btn" style="display: inline-block; width: auto; padding: 10px 25px; text-decoration: none;">
                        <i class="fas fa-plus"></i> Make Another Deposit
                    </a>
                    <a href="index.php" class="home-link" style="color: #667eea; margin-top: 15px; display: block;">
                        <i class="fas fa-home"></i> Return to Homepage
                    </a>
                </div>
            <?php else: ?>
                <form method="POST" id="paymentForm">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Full Name</label>
                        <input type="text" name="full_name" placeholder="Enter your full name" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-money-bill-wave"></i> Amount (UGX)</label>
                        <input type="number" name="amount" id="amount" placeholder="Enter amount" 
                               min="5000" max="2000000" step="1000" required>
                        <div class="amount-presets">
                            <div class="preset-btn" data-amount="10000">10,000</div>
                            <div class="preset-btn" data-amount="25000">25,000</div>
                            <div class="preset-btn" data-amount="50000">50,000</div>
                            <div class="preset-btn" data-amount="100000">100,000</div>
                            <div class="preset-btn" data-amount="250000">250,000</div>
                            <div class="preset-btn" data-amount="500000">500,000</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-phone"></i> Mobile Money Number</label>
                        <input type="tel" name="phone" placeholder="+256 XXX XXX XXX" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email Address (Optional)</label>
                        <input type="email" name="email" placeholder="your@email.com">
                    </div>

                    <div class="payment-methods">
                        <span class="method-badge"><i class="fas fa-mobile-alt"></i> MTN Mobile Money</span>
                        <span class="method-badge"><i class="fas fa-mobile-alt"></i> Airtel Money</span>
                        <span class="method-badge"><i class="fas fa-credit-card"></i> Card Payment</span>
                    </div>

                    <button type="submit" class="pay-btn" id="payBtn">
                        <i class="fas fa-arrow-right"></i> Proceed to Payment
                    </button>
                </form>

                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <strong>Payment Information:</strong>
                    <ul>
                        <li>Minimum deposit: <strong>5,000 UGX</strong></li>
                        <li>Maximum deposit: <strong>2,000,000 UGX</strong></li>
                        <li>Supported: MTN Mobile Money, Airtel Money, Cards</li>
                        <li>Money credited instantly after payment</li>
                        <li>No registration required to deposit</li>
                    </ul>
                </div>

                <a href="index.php" class="home-link">
                    <i class="fas fa-home"></i> Return to Homepage
                </a>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Amount preset buttons
        document.querySelectorAll('.preset-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const amount = this.dataset.amount;
                document.getElementById('amount').value = amount;
                
                // Highlight selected preset
                document.querySelectorAll('.preset-btn').forEach(b => {
                    b.style.background = '#f0f0f0';
                    b.style.color = '#333';
                });
                this.style.background = '#667eea';
                this.style.color = 'white';
            });
        });

        // Form validation
        document.getElementById('paymentForm')?.addEventListener('submit', function(e) {
            const amount = document.getElementById('amount').value;
            const phone = document.querySelector('input[name="phone"]').value;
            const fullName = document.querySelector('input[name="full_name"]').value;
            
            if (!fullName || fullName.length < 3) {
                e.preventDefault();
                alert('Please enter your full name');
                return false;
            }
            
            if (!amount || amount < 5000) {
                e.preventDefault();
                alert('Please enter a valid amount (minimum 5,000 UGX)');
                return false;
            }
            
            if (!phone || phone.length < 10) {
                e.preventDefault();
                alert('Please enter a valid phone number (e.g., 0781234567)');
                return false;
            }
            
            const btn = document.getElementById('payBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Redirecting to payment...';
        });
    </script>
</body>
</html>