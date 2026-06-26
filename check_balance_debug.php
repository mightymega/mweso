<?php
require_once 'config.php';

echo "<h1>Balance Check Debug</h1>";

if (!isLoggedIn()) {
    echo "<p style='color: red'>Not logged in!</p>";
    echo "<a href='login.php'>Login here</a>";
    exit;
}

$user_id = $_SESSION['user_id'];
echo "<p>User ID: " . $user_id . "</p>";
echo "<p>Session Balance: " . ($_SESSION['balance'] ?? 'NOT SET') . "</p>";

// Get from database
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if ($user) {
    echo "<p>Database Username: " . $user['username'] . "</p>";
    echo "<p>Database Balance: " . $user['balance'] . "</p>";
    
    // Fix session
    $_SESSION['balance'] = floatval($user['balance']);
    echo "<p style='color: green'>Session balance updated to: " . $_SESSION['balance'] . "</p>";
} else {
    echo "<p style='color: red'>User not found in database!</p>";
}

echo "<br><a href='index.php'>Go to Homepage</a>";
?>