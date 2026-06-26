<?php
// process_deposit.php
require_once 'config.php';

$amount = isset($_GET['amount']) ? floatval($_GET['amount']) : 0;
$phone = isset($_GET['phone']) ? $_GET['phone'] : '';
$email = isset($_GET['email']) ? $_GET['email'] : '';
$name = isset($_GET['name']) ? $_GET['name'] : '';
$tx_ref = isset($_GET['tx_ref']) ? $_GET['tx_ref'] : '';

if (!$amount || !$phone || !$tx_ref) {
    die("Invalid payment request. Please go back and try again.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Payment - Mweso</title>
    <script src="https://checkout.flutterwave.com/v3.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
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
            padding: 50px;
            background: white;
            border-radius: 24px;
            max-width: 500px;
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
    </style>
</head>
<body>
    <div class="payment-container">
        <i class="fas fa-spinner fa-spin" style="font-size: 3em; color: #1a73e8;"></i>
        <h2>Processing Payment</h2>
        <p>Please wait while we redirect you...</p>
        <div class="loader"></div>
        <p>Amount: <strong>UGX <?php echo number_format($amount, 2); ?></strong></p>
        <p>Phone: <strong><?php echo htmlspecialchars($phone); ?></strong></p>
    </div>

    <script>
        const FLW_PUBLIC_KEY = '<?php echo FLW_PUBLIC_KEY; ?>';
        
        FlutterwaveCheckout({
            public_key: FLW_PUBLIC_KEY,
            tx_ref: '<?php echo addslashes($tx_ref); ?>',
            amount: <?php echo $amount; ?>,
            currency: 'UGX',
            payment_options: 'mobilemoneyuganda,card',
            redirect_url: '<?php echo SITE_URL; ?>/payment_callback.php?tx_ref=<?php echo urlencode($tx_ref); ?>',
            customer: {
                email: '<?php echo addslashes($email); ?>',
                phonenumber: '<?php echo addslashes($phone); ?>',
                name: '<?php echo addslashes($name); ?>'
            },
            customizations: {
                title: 'Mweso Deposit',
                description: 'Add funds to your account'
            },
            callback: function(response) {
                console.log('Payment callback:', response);
                if (response.status === 'successful') {
                    window.location.href = 'payment_callback.php?status=success&tx_ref=<?php echo urlencode($tx_ref); ?>';
                } else if (response.status === 'cancelled') {
                    window.location.href = 'dashboard.php?payment=cancelled';
                } else {
                    window.location.href = 'payment_callback.php?status=failed&tx_ref=<?php echo urlencode($tx_ref); ?>';
                }
            },
            onclose: function() {
                window.location.href = 'dashboard.php';
            }
        });
    </script>
</body>
</html>