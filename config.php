<?php

// ========================================

// CONFIGURATION FILE - MWESO

// ========================================

// Prevent direct access if needed later

defined('APP_INIT') or define('APP_INIT', true);

// ----------------------------------------

// DATABASE SETTINGS

// ----------------------------------------

define('DB_HOST', 'fdb1028.awardspace.net');

define('DB_NAME', '4259415_myappserver');

define('DB_USER', '4259415_myappserver');

define('DB_PASS', 'brave4444');

// ----------------------------------------

// SITE SETTINGS

// ----------------------------------------

define('SITE_NAME', 'Mweso');

define('SITE_URL', 'http://thsysgdggdg.atwebpages.com');

// Environment

define('APP_ENV', 'development');

// ----------------------------------------

// SHARE TRADING CONSTANTS

// ----------------------------------------

define('SHARE_VALUE_UGX', 500); // Each winning share pays 500 UGX

define('MIN_TRADE_AMOUNT', 100);

define('MAX_TRADE_AMOUNT', 1000000);

// ----------------------------------------

// FLUTTERWAVE PAYMENT SETTINGS

// ----------------------------------------

define('FLW_PUBLIC_KEY', 'FLWPUBK-c7f18ba2ee5c2c79fc1c32c9fdcfdfa5-X');

define('FLW_SECRET_KEY', 'FLWSECK-84cdccdfbc7f94bf70f1930334bd8d12-19eacb92b7cvt-X');

define('FLW_ENCRYPTION_KEY', '84cdccdfbc7fb32a3b2aa44a');

define('FLW_ENV', 'production');

define('FLW_API_URL', 'https://api.flutterwave.com/v3');

// ----------------------------------------

// SESSION START

// ----------------------------------------

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

// ----------------------------------------

// TIMEZONE

// ----------------------------------------

date_default_timezone_set('Africa/Kampala');

// ----------------------------------------

// ERROR REPORTING

// ----------------------------------------

if (APP_ENV === 'development') {

    ini_set('display_errors', 1);

    error_reporting(E_ALL);

} else {

    ini_set('display_errors', 0);

    error_reporting(0);

}

// ----------------------------------------

// USER ROLES

// ----------------------------------------

define('ROLE_USER', 'user');

define('ROLE_ADMIN', 'admin');

define('ROLE_SUPER_ADMIN', 'super_admin');

define('ROLE_GUEST', 'guest');

// ----------------------------------------

// DATABASE CONNECTION

// ----------------------------------------

try {

    $pdo = new PDO(

        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",

        DB_USER,

        DB_PASS,

        [

            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES => false

        ]

    );

} catch (PDOException $e) {

    die("Database Connection Failed: " . $e->getMessage());

}

// ============================================

// HELPER FUNCTIONS

// ============================================

function isLoggedIn() {

    return isset($_SESSION['user_id']);

}

function isAdmin() {

    return isset($_SESSION['role']) && ($_SESSION['role'] === ROLE_ADMIN || $_SESSION['role'] === ROLE_SUPER_ADMIN);

}

function isSuperAdmin() {

    return isset($_SESSION['role']) && $_SESSION['role'] === ROLE_SUPER_ADMIN;

}

function redirect($path) {

    header("Location: " . SITE_URL . "/" . $path);

    exit;

}

function logPaymentActivity($message, $data = null) {

    $logFile = __DIR__ . '/payment_log.txt';

    $timestamp = date('Y-m-d H:i:s');

    $logEntry = "[$timestamp] $message";

    if ($data) {

        $logEntry .= " - " . json_encode($data);

    }

    $logEntry .= PHP_EOL;

    file_put_contents($logFile, $logEntry, FILE_APPEND);

}

// Get user balance

function getUserBalance($pdo, $user_id) {

    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id = ?");

    $stmt->execute([$user_id]);

    $result = $stmt->fetch();

    return $result ? floatval($result['balance']) : 0;

}

// Update user balance

function updateUserBalance($pdo, $user_id, $new_balance) {

    $stmt = $pdo->prepare("UPDATE users SET balance = ? WHERE id = ?");

    return $stmt->execute([$new_balance, $user_id]);

}

// Refresh user balance in session

function refreshUserBalance($pdo, $user_id) {

    $balance = getUserBalance($pdo, $user_id);

    $_SESSION['balance'] = $balance;

    return $balance;

}

// Calculate share price based on pool (Polymarket style)

function calculateSharePrice($yes_pool, $no_pool, $side) {

    $total_pool = floatval($yes_pool) + floatval($no_pool);

    if ($total_pool == 0) {

        return SHARE_VALUE_UGX / 2; // 250 UGX starting price

    }

    

    if ($side == 'yes') {

        $probability = floatval($yes_pool) / $total_pool;

    } else {

        $probability = floatval($no_pool) / $total_pool;

    }

    

    return round($probability * SHARE_VALUE_UGX, 2);

}

// Calculate probability percentage

function calculateProbability($yes_pool, $no_pool) {

    $total_pool = floatval($yes_pool) + floatval($no_pool);

    if ($total_pool == 0) {

        return 50;

    }

    return round((floatval($yes_pool) / $total_pool) * 100, 1);

}

// Get market with calculated prices

function getMarketWithPrices($pdo, $market_id) {

    $stmt = $pdo->prepare("SELECT * FROM markets WHERE id = ?");

    $stmt->execute([$market_id]);

    $market = $stmt->fetch();

    

    if ($market) {

        $market['yes_price'] = calculateSharePrice($market['yes_pool'], $market['no_pool'], 'yes');

        $market['no_price'] = calculateSharePrice($market['yes_pool'], $market['no_pool'], 'no');

        $market['yes_probability'] = calculateProbability($market['yes_pool'], $market['no_pool']);

        $market['no_probability'] = 100 - $market['yes_probability'];

        $market['total_pool'] = floatval($market['yes_pool']) + floatval($market['no_pool']);

    }

    

    return $market;

}

// Execute a trade (buy shares)

function executeTrade($pdo, $user_id, $market_id, $side, $shares, $price) {

    $cost = floatval($shares) * floatval($price);

    $balance = getUserBalance($pdo, $user_id);

    

    if ($balance < $cost) {

        return ['success' => false, 'error' => 'Insufficient balance'];

    }

    

    $market = getMarketWithPrices($pdo, $market_id);

    if (!$market || $market['status'] != 'active') {

        return ['success' => false, 'error' => 'Market not available'];

    }

    

    // Verify price hasn't changed significantly

    $current_price = ($side == 'yes') ? $market['yes_price'] : $market['no_price'];

    if (abs($current_price - $price) > 10) {

        return ['success' => false, 'error' => 'Price has changed. Please refresh and try again.'];

    }

    

    $pdo->beginTransaction();

    

    try {

        // Deduct balance

        $new_balance = $balance - $cost;

        updateUserBalance($pdo, $user_id, $new_balance);

        $_SESSION['balance'] = $new_balance;

        

        // Record bet with shares

        $potential_payout = floatval($shares) * SHARE_VALUE_UGX;

        $stmt = $pdo->prepare("

            INSERT INTO bets (user_id, market_id, side, amount, shares, price, potential_payout, status, created_at)

            VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())

        ");

        $stmt->execute([$user_id, $market_id, $side, $cost, $shares, $price, $potential_payout]);

        

        // Update market pool

        if ($side == 'yes') {

            $pdo->prepare("UPDATE markets SET yes_pool = yes_pool + ? WHERE id = ?")

                ->execute([$cost, $market_id]);

        } else {

            $pdo->prepare("UPDATE markets SET no_pool = no_pool + ? WHERE id = ?")

                ->execute([$cost, $market_id]);

        }

        

        // Record transaction

        $stmt = $pdo->prepare("

            INSERT INTO transactions (user_id, type, amount, reference, status, created_at)

            VALUES (?, 'bet', ?, ?, 'completed', NOW())

        ");

        $stmt->execute([$user_id, -$cost, 'TRADE_' . time() . '_' . $user_id]);

        

        $pdo->commit();

        

        return [

            'success' => true, 

            'new_balance' => $new_balance,

            'shares' => $shares,

            'cost' => $cost,

            'payout' => $potential_payout

        ];

        

    } catch (Exception $e) {

        $pdo->rollBack();

        return ['success' => false, 'error' => $e->getMessage()];

    }

}

?>