<?php
declare(strict_types=1);
session_start();

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['auth'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'not logged in']));
}

$username = !empty($_SESSION['cn']) ? $_SESSION['cn'] : $_SESSION['userID']; //elegxei ama einai kapoios syndedemenos
echo json_encode(['username' => (string)$username]);