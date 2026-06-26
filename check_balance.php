<?php
require_once 'config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['balance' => 0]);
    exit;
}

echo json_encode(['balance' => getUserBalance($pdo, $_SESSION['user_id'])]);
?>