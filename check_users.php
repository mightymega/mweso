<?php
require_once 'config.php';

echo "<h1>User List</h1>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Username</th><th>Role</th><th>Balance</th></tr>";

$stmt = $pdo->query("SELECT id, username, role, balance FROM users ORDER BY id");
$users = $stmt->fetchAll();

foreach ($users as $user) {
    echo "<tr>";
    echo "<td>{$user['id']}</td>";
    echo "<td>{$user['username']}</td>";
    echo "<td>{$user['role']}</td>";
    echo "<td>" . number_format($user['balance'], 2) . " UGX</td>";
    echo "</tr>";
}
echo "</table>";

echo "<h2>Reset Admin Password</h2>";
echo "<form method='POST'>";
echo "<input type='text' name='username' placeholder='Username' required>";
echo "<input type='password' name='password' placeholder='New Password' required>";
echo "<button type='submit' name='reset'>Reset Password</button>";
echo "</form>";

if (isset($_POST['reset'])) {
    $username = $_POST['username'];
    $new_password = $_POST['password'];
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = ?");
    $stmt->execute([$hashed, $username]);
    
    echo "<p style='color: green'>Password for '{$username}' has been reset to: {$new_password}</p>";
}
?>