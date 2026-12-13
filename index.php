<?php session_start(); ?>
<!DOCTYPE html>
<html lang="el">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quoridor</title>
</head>
<body>
    <h1>Quoridor</h1>
    <?php if (!empty($_SESSION['auth'])): ?>
        <p>Γεια σου <?= htmlspecialchars($_SESSION['cn']) ?> | <a href="logout.php">Logout</a></p>
    <?php else: ?>
        <a href="login.php">Login με SSO</a>
    <?php endif; ?>
</body>
</html>