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
$writeActions = ['create', 'join', 'move', 'wall', 'create_bot', 'surrender'];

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
        // POST api.php?action=create το body είναι κενό
        // Δημιουργεί νέο PvP παιχνίδι σε αναμονή (initialized) με τον χρήστη ως Λευκό (W)
        // Επιστρέφει: {"game_id": int, "piece_color": "W"}
        case 'create':
            echo json_encode($game->create());
            break;
        // POST api.php?action=join το body είναι κενό
        // Βάζει τον χρήστη ως Μαύρο (B) σε ανοιχτό PvP παιχνίδι και το ξεκινάει (started)
        // Επιστρέφει: {"game_id": int, "piece_color": "B"} ή 404 {"error": "no open game"}
        case 'join':
            $result = $game->join();
            if ($result === null) {
                http_response_code(404);
                $result = ['error' => 'no open game'];
            }
            echo json_encode($result);
            break;
        // GET api.php?action=status&game_id= int  και query param: game_id
        // Ελέγχει χρονόμετρα (40s και 5 λεπτά) και φέρνει όλη την κατάσταση του παιχνιδιού.
        // Επιστρέφει: {
        //   "games": [], "players": [], "board": [], "walls": [], "turn": [], "moves": [],
        //   "steps_to_goal": {"W": int ή null, "B": int ή null},
        //   "turn_seconds_left": 0 έως 40, το αλλάζουμε αν θες λιγότερο.
        //   "my_color": "W" ή "B" ή null,
        //   "valid_moves": [{"x": int, "y": int}, και συνέχιζεται για όλες τις κινήσεις που μπορεί να κάνει σε αυτή την μορφή]
        case 'status':
            echo json_encode($game->status((int)($_GET['game_id'] ?? 0)));
            break;
        // POST api.php?action=move το body: {"game_id": int, "to_x": 0 έως 8, "to_y": 0 έως 8}
        // Μετακινεί το πιόνι με έλεγχω ολους τους κανόνες και αν είναι vs Bot, παίζει αυτόματα και το bot.
        // Επιστρέφει: {"ok": true, "move_number": int, "winner": "W" ή "B" ή "D" ή null}
        case 'move':
            $gameId = (int)($body['game_id'] ?? 0);
            $toX    = (int)($body['to_x'] ?? -1);
            $toY    = (int)($body['to_y'] ?? -1);
            echo json_encode($game->movePawn($gameId, $toX, $toY));
            break;
        // POST api.php?action=wall το body: {"game_id": int, "x": 0 έως 7, "y": 0 έως 7, "orientation": "H" ή "V"}
        // Τοποθετεί τοίχο με έλεγχο του αλγορίθμου BFS και των συγκεντροτικών κανώνων.Επίσης αν αν είναι vs Bot ,παίζει αυτόματα και το bot.
        // Επιστρέφει: {"ok": true, "move_number": int, "wall_number": int, "winner": "W" ή "B" ή "D" ή null}        
        case 'wall':
            $gameId      = (int)($body['game_id'] ?? 0);
            $x           = (int)($body['x'] ?? -1);
            $y           = (int)($body['y'] ?? -1);
            $orientation = (string)($body['orientation'] ?? '');
            echo json_encode($game->placeWall($gameId, $x, $y, $orientation));
            break;
        //POST:pi.php?action=create_bot το body είναι κενό.
        //Δημιουργεί νέο παιχνίδι παίκτη vs Bot και ξεκινάει αμέσως started με χρήστης W και το bot B)
        //Επιστρέφει: {"game_id": int, "piece_color": "W", "vs_bot": true}
        case 'create_bot':
            echo json_encode($game->createVsBot());
            break;
        //POST: api.php?action=surrender το body:{"game_id": int}
        //Τι κάνει: Παραίτηση παίκτη οποιαδήποτε στιγμή και νικητής ο αντίπαλος.
        //Επιστρέφει {"ok": true, "status": "aborted","winner": "W"ή"B"ήnull}
        case 'surrender':
            $gameId      = (int)($body['game_id'] ?? 0);
            echo json_encode($game->surrender($gameId));
            break;
        default:
            http_response_code(404);
            echo json_encode(['error' => 'unknown action']);
    }
} catch (RuntimeException $e) {
    // Σε σφάλμα (400 παράνομη κίνηση/τοίχος, 403 όχι σειρά σου, 404 δεν βρέθηκε, 409 λήξη χρόνου/παιχνιδιού)
    // Επιστρέφει πάντα: {"error": "μήνυμα σφάλματος"}
    $code = $e->getCode();
    http_response_code($code >= 400 && $code < 600 ? $code : 400);
    echo json_encode(['error' => $e->getMessage()]);
}
