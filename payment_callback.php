<?php
// payment_callback.php
require_once 'config.php';

$status = isset($_GET['status']) ? $_GET['status'] : '';
$tx_ref = isset($_GET['tx_ref']) ? $_GET['tx_ref'] : '';

if (!$tx_ref) {
    die("Invalid callback - No transaction reference found");
}

// Extract user_id from tx_ref (format: MWESO_timestamp_userid_random)
$parts = explode('_', $tx_ref);
$user_id = isset($parts[2]) ? intval($parts[2]) : 0;

// Verify with Flutterwave API
$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL => FLW_API_URL . '/transactions/verify_by_reference?tx_ref=' . $tx_ref,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . FLW_SECRET_KEY]
]);

$response = curl_exec($curl);
$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

$success = false;
$message = '';
$amount = 0;

if ($response) {
    $result = json_decode($response, true);
    
    if ($result && isset($result['status']) && $result['status'] === 'success') {
        $paymentData = $result['data'];
        $paymentStatus = $paymentData['status'] ?? '';
        $amount = $paymentData['amount'] ?? 0;
        
        if ($paymentStatus === 'successful') {
            // Check if already processed
            $stmt = $pdo->prepare("SELECT * FROM transactions WHERE reference = ? AND status = 'completed'");
            $stmt->execute([$tx_ref]);
            
            if (!$stmt->fetch()) {
                // Update transaction as completed
                $stmt = $pdo->prepare("UPDATE transactions SET status = 'completed' WHERE reference = ?");
                $stmt->execute([$tx_ref]);
                
                // Add money to user balance
                $stmt = $pdo->prepare("UPDATE users SET balance = balance + ?, total_deposits = total_deposits + ? WHERE id = ?");
                $stmt->execute([$amount, $amount, $user_id]);
                
                // Update session balance
                if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $user_id) {
                    $_SESSION['balance'] = getUserBalance($pdo, $user_id);
                }
                
                $success = true;
                $message = "Payment successful! UGX " . number_format($amount, 2) . " added to your account.";
                logActivity("Deposit successful", ['user_id' => $user_id, 'amount' => $amount, 'tx_ref' => $tx_ref]);
            } else {
                $message = "Payment already processed.";
            }
        } else {
            $stmt = $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE reference = ?");
            $stmt->execute([$tx_ref]);
            $message = "Payment was not successful. Status: " . $paymentStatus;
        }
    } else {
        $stmt = $pdo->prepare("UPDATE transactions SET status = 'failed' WHERE reference = ?");
        $stmt->execute([$tx_ref]);
        $message = "Unable to verify payment. Please contact support.";
    }
} else {
    $message = "Payment verification failed. Please contact support.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Status - Mweso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="container" style="max-width: 500px; margin: 100px auto;">
        <div class="auth-card" style="text-align: center;">
            <?php if ($success): ?>
                <i class="fas fa-check-circle" style="font-size: 4em; color: #2e7d32;"></i>
                <h2>Payment Successful!</h2>
                <p><?php echo htmlspecialchars($message); ?></p>
                <a href="dashboard.php" class="btn btn-primary" style="margin-top: 20px;">Go to Dashboard</a>
            <?php else: ?>
                <i class="fas fa-times-circle" style="font-size: 4em; color: #e53935;"></i>
                <h2>Payment Failed</h2>
                <p><?php echo htmlspecialchars($message); ?></p>
                <a href="deposit.php" class="btn btn-primary" style="margin-top: 20px;">Try Again</a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>