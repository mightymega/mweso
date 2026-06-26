<?php
require_once 'config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'error' => 'Please login']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$market_id = $data['market_id'] ?? 0;
$side = $data['side'] ?? '';
$amount = floatval($data['amount'] ?? 0);
$shares = intval($data['shares'] ?? 0);
$user_id = $_SESSION['user_id'];

$balance = getUserBalance($pdo, $user_id);

if ($balance < $amount) {
    echo json_encode(['success' => false, 'error' => 'Insufficient balance']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM markets WHERE id = ? AND status = 'active'");
$stmt->execute([$market_id]);
$market = $stmt->fetch();

if (!$market) {
    echo json_encode(['success' => false, 'error' => 'Market not available']);
    exit;
}

$pdo->beginTransaction();
try {
    updateUserBalance($pdo, $user_id, $balance - $amount);
    
    $stmt = $pdo->prepare("INSERT INTO bets (user_id, market_id, side, amount, shares, odds, potential_payout, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
    $stmt->execute([$user_id, $market_id, $side, $amount, $shares, 0, $shares * 500]);
    
    if ($side == 'yes') {
        $pdo->prepare("UPDATE markets SET yes_pool = yes_pool + ? WHERE id = ?")->execute([$amount, $market_id]);
    } else {
        $pdo->prepare("UPDATE markets SET no_pool = no_pool + ? WHERE id = ?")->execute([$amount, $market_id]);
    }
    
    $pdo->commit();
    $_SESSION['balance'] = $balance - $amount;
    
    echo json_encode(['success' => true]);
} catch(Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>