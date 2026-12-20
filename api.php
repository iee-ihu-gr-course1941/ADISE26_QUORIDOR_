<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/lib/dbconnect.php';
require_once __DIR__ . '/lib/rules_of_the_game.php';
require_once __DIR__ . '/lib/Game.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['auth'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'not logged in']));
}

$method       = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action       = (string)($_GET['action'] ?? '');
$writeActions = ['create', 'join', 'move', 'wall'];

if ($action === 'status' && $method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit(json_encode(['error' => 'method not allowed, use GET']));
}

if (in_array($action, $writeActions, true) && $method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit(json_encode(['error' => 'method not allowed, use POST']));
}

$username = $_SESSION['cn'] !== '' ? (string)$_SESSION['cn'] : (string)$_SESSION['userID'];
$game     = new Game($pdo, $username);
$body     = $method === 'POST'
    ? (json_decode(file_get_contents('php://input') ?: '[]', true) ?: [])
    : [];

try {
    switch ($action) {
        case 'create':
            echo json_encode($game->create());
            break;

        case 'join':
            $result = $game->join();
            if ($result === null) {
                http_response_code(404);
                $result = ['error' => 'no open game'];
            }
            echo json_encode($result);
            break;

        case 'status':
            echo json_encode($game->status((int)($_GET['game_id'] ?? 0)));
            break;

        case 'move':
            $gameId = (int)($body['game_id'] ?? 0);
            $toX    = (int)($body['to_x'] ?? -1);
            $toY    = (int)($body['to_y'] ?? -1);
            echo json_encode($game->movePawn($gameId, $toX, $toY));
            break;

        case 'wall':
            $gameId      = (int)($body['game_id'] ?? 0);
            $x           = (int)($body['x'] ?? -1);
            $y           = (int)($body['y'] ?? -1);
            $orientation = (string)($body['orientation'] ?? '');
            echo json_encode($game->placeWall($gameId, $x, $y, $orientation));
            break;

        default:
            http_response_code(404);
            echo json_encode(['error' => 'unknown action']);
    }
} catch (RuntimeException $e) {
    $code = $e->getCode();
    http_response_code($code >= 400 && $code < 600 ? $code : 400);
    echo json_encode(['error' => $e->getMessage()]);
}
