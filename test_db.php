<?php

require 'config.php';

echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>DB Test — Sewa Garau</title>
</head>
<body style="font-family: sans-serif; text-align: center; margin-top: 80px;">
    <h2 style="color: #27ae60;">✅ Database connected successfully!</h2>
    <p>Connected to: <strong>' . DB_NAME . '</strong> on <strong>' . DB_HOST . '</strong></p>
</body>
</html>';

$conn->close();