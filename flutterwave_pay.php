<?php
// flutterwave_pay.php - Payment processing page
require_once 'config.php';
session_start();

$amount = $_GET['amount'] ?? 0;
$phone = $_GET['phone'] ?? '';
$email = $_GET['email'] ?? '';
$name = $_GET['name'] ?? '';
$tx_ref = $_GET['tx_ref'] ?? '';

if (!$amount || !$phone || !$tx_ref) {
    die("Invalid payment request");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Payment - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://checkout.flutterwave.com/v3.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a73e8 0%, #0d47a1 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .payment-container {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 24px;
            max-width: 500px;
            margin: 20px;
        }
        .loader {
            width: 50px;
            height: 50px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #1a73e8;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 20px auto;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .success { color: #2e7d32; }
        .error { color: #e53935; }
    </style>
</head>
<body>
    <div class="payment-container" id="paymentContainer">
        <i class="fas fa-spinner fa-spin" style="font-size: 3em; color: #1a73e8;"></i>
        <h2>Processing Payment</h2>
        <p>Please wait while we redirect you to complete your payment...</p>
        <div class="loader"></div>
        <p style="margin-top: 20px; font-size: 14px; color: #666;">
            Amount: <strong>UGX <?php echo number_format($amount, 2); ?></strong><br>
            Phone: <strong><?php echo htmlspecialchars($phone); ?></strong>
        </p>
    </div>

    <script>
        // Flutterwave payment configuration
        const FLW_PUBLIC_KEY = '<?php echo FLW_PUBLIC_KEY; ?>';
        
        const paymentData = {
            public_key: FLW_PUBLIC_KEY,
            tx_ref: '<?php echo $tx_ref; ?>',
            amount: <?php echo $amount; ?>,
            currency: 'UGX',
            payment_options: 'mobilemoneyuganda,card',
            redirect_url: '<?php echo SITE_URL; ?>/payment_callback.php?tx_ref=<?php echo $tx_ref; ?>',
            customer: {
                email: '<?php echo htmlspecialchars($email); ?>',
                phonenumber: '<?php echo htmlspecialchars($phone); ?>',
                name: '<?php echo htmlspecialchars($name); ?>'
            },
            customizations: {
                title: '<?php echo SITE_NAME; ?> Deposit',
                description: 'Add funds to your account',
                logo: '<?php echo SITE_URL; ?>/logo.png'
            },
            callback: function(response) {
                console.log('Payment callback:', response);
                if (response.status === 'successful') {
                    window.location.href = 'payment_callback.php?status=success&tx_ref=<?php echo $tx_ref; ?>&transaction_id=' + response.transaction_id;
                } else {
                    window.location.href = 'payment_callback.php?status=failed&tx_ref=<?php echo $tx_ref; ?>';
                }
            },
            onclose: function() {
                window.location.href = 'dashboard.php?payment=cancelled';
            }
        };

        // Initialize payment
        FlutterwaveCheckout(paymentData);
    </script>
</body>
</html>