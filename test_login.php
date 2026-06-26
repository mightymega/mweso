<?php

require_once 'config.php';

echo "<h1>Login Test</h1>";

// Test superadmin login

$username = 'superadmin';

$password = 'superadmin123'; // Try this password

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");

$stmt->execute([$username]);

$user = $stmt->fetch();

if ($user) {

    echo "<p>User found: " . $user['username'] . "</p>";

    echo "<p>Role: " . $user['role'] . "</p>";

    echo "<p>Stored hash: " . $user['password'] . "</p>";

    

    if (password_verify($password, $user['password'])) {

        echo "<p style='color: green'>✓ Password matches! You can login.</p>";

    } else {

        echo "<p style='color: red'>✗ Password does NOT match!</p>";

        

        // Generate new hash for testing

        $new_hash = password_hash($password, PASSWORD_DEFAULT);

        echo "<p>New hash for '$password': <code>" . $new_hash . "</code></p>";

        echo "<p>Run this SQL to update password:<br>

              <code>UPDATE users SET password = '$new_hash' WHERE username = 'superadmin';</code></p>";

    }

} else {

    echo "<p style='color: red'>User not found!</p>";

}

// List all users

echo "<h2>All Users in Database</h2>";

$users = $pdo->query("SELECT id, username, role FROM users")->fetchAll();

echo "<ul>";

foreach ($users as $u) {

    echo "<li>ID: {$u['id']}, Username: {$u['username']}, Role: {$u['role']}</li>";

}

echo "</ul>";

?>