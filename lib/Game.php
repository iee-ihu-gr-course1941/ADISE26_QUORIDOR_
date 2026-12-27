<?php
declare(strict_types=1);
 

require_once __DIR__ . '/rules_of_the_game.php';

class Game
{
    private PDO $pdo;
    private string $username;
    
    private const BOT_USERNAME = '__BOT__';
    private const TURN_SECONDS = 40;
    private const MAX_INACTIVE_SECONDS = 300;
    
    public function __construct(PDO $pdo, string $username)
    {
        $this->pdo = $pdo;
        $this->username = $username;
    }

    public function create(): array
    {   
        //Ξεκινάει μια συναλλαγή δεδομένων με την βάση.
        $this->pdo->beginTransaction();
        //Δημιουργώ ενα παιχνίδι στην βάση με default δεδομένα (Είναι ήδη ετοιμα απο τον κώδικα sql).
        $this->pdo->exec("INSERT INTO games () VALUES ()");
        //Πέρνω το id του παιχνιδιού που μόλις δημιούργησα.
        $gameId = (int)$this->pdo->lastInsertId();
        //Βάζω τα στοιχεία του W  παίχτει στον χώρο και τα αποθηκεύω στην βάση.
        $this->pdo->prepare("INSERT INTO players (game_id, piece_color, username) VALUES (?, 'W', ?)")
            ->execute([$gameId, $this->username]);
        $this->pdo->prepare("INSERT INTO board (game_id, piece_color, x, y) VALUES (?, 'W', 4, 0)")
            ->execute([$gameId]);
        $this->pdo->prepare("INSERT INTO game_status (game_id) VALUES (?)")
            ->execute([$gameId]);
        //Τα οριστικοποιή στην βάση όλα μαζί
        $this->pdo->commit();
        //Η συνάρτηση μου επιστρέφει το gameID  και το χρώμα του παίχτει.
        return ['game_id' => $gameId, 'piece_color' => 'W'];
    }
    


    //Δημιουργώ την βάση για να παίξει ο χρήστης εναντίον bot. Το bot παίζει πάντα με μαύρα και ο χρήστης με άσπρα.
    public function createVsBot(): ?array
    
    {
        $this->pdo->beginTransaction();
        try
        {   //Πέρνω το id του παιχνιδιού και το βάζω στην βάση με κατάσταση started.
            $this->pdo->exec("INSERT INTO games (status) VALUES ('started')");
            $gameId = (int)$this->pdo->lastInsertId();
            
            //Προσθέτω το ονομα του παίκτη και το bot στην βάση.
            $this->pdo->prepare(
                "INSERT INTO players (game_id, piece_color, username) VALUES (?, 'W', ?), (?, 'B', ?)"
            )->execute([$gameId, $this->username, $gameId, self::BOT_USERNAME]);

            //Προσθέτω τα πιόνια στην αρχική τους θέση στο board(Ενημερώνω την βάση).
            $this->pdo->prepare(
                "INSERT INTO board (game_id, piece_color, x, y) VALUES (?, 'W', 4, 0), (?, 'B', 4, 8)"
            )->execute([$gameId, $gameId]);

            //Προσθέτω την σειρά του παιχνιδιού στην βάση.
            $this->pdo->prepare("INSERT INTO game_status (game_id, p_turn) VALUES (?, 'W')")
                ->execute([$gameId]);

            
            //Ανεβάζω στην βάση οτι αλλαγές έγιναν
            $this->pdo->commit();

            //Επιστρέφω το id του παιχνιδιού, το χρώμα του παίκτη και οτι παίζει εναντίον bot.
            return ['game_id' => $gameId, 'piece_color' => 'W', 'vs_bot' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
       
    }

    public function join(): ?array
    {
        $this->pdo->beginTransaction();

        $stmt = $this->pdo->prepare(
            "SELECT g.game_id
               FROM games g
               JOIN players p ON p.game_id = g.game_id
              WHERE g.status = 'initialized'
              GROUP BY g.game_id
             HAVING COUNT(*) = 1 AND MAX(p.username) <> ?
              LIMIT 1
                FOR UPDATE"
        );
        $stmt->execute([$this->username]);
        $gameId = $stmt->fetchColumn();

        if ($gameId === false) {
            $this->pdo->rollBack();
            return null;
        }

        $gameId = (int)$gameId;
        
        $this->pdo->prepare("INSERT INTO players (game_id, piece_color, username) VALUES (?, 'B', ?)")
            ->execute([$gameId, $this->username]);
        $this->pdo->prepare("INSERT INTO board (game_id, piece_color, x, y) VALUES (?, 'B', 4, 8)")
            ->execute([$gameId]);
        $this->pdo->prepare("UPDATE games SET status = 'started', created_at = CURRENT_TIMESTAMP WHERE game_id = ?")
        ->execute([$gameId]);    
        //Ξεκινάω να μετράω απο την ώρα που μπήκε ο άλλος παίχτεις μέσα στο παιχνίδι.
        $this->pdo->prepare("UPDATE game_status SET p_turn = 'W', last_change = CURRENT_TIMESTAMP WHERE game_id = ?")
            ->execute([$gameId]);
            
        $this->pdo->commit();

        return ['game_id' => $gameId, 'piece_color' => 'B'];
    }

    public function movePawn(int $gameId, int $toX, int $toY): array
    {
        $this->pdo->beginTransaction();
        try {
            $state = $this->lockAndValidateTurn($gameId);
            $color = $state['color'];

            // Ξεκινάει ο έλεγχος αν είναι επιτρεπόμενη κίνηση
            $gameState = $this->loadGameState($gameId);
            if ($gameState === null) {
                throw new RuntimeException('invalid game state', 409);
            }

           $timerEvent = $this->checkTimers($gameId, $gameState);
            if ($timerEvent !== null) {
                $this->pdo->commit();
                $msg = $timerEvent === 'aborted' ? 'inactive timeout - game aborted': 'turn time expired - turn changed';
            throw new RuntimeException($msg, 409);
}

            $playerNum = $color === 'W' ? 1 : 2;
            $fromX = $gameState['players'][$playerNum]['x'];
            $fromY = $gameState['players'][$playerNum]['y'];

            $updated = applyMove($gameState, $toX, $toY);
            // Αν δεν επιστραφή κάτι η είναι null  τοτε δεν είναι εγκυρη κίνηση
            if ($updated === null) {
                throw new RuntimeException('illegal move', 400);
            }
            $this->pdo->prepare("UPDATE board SET x = ?, y = ? WHERE game_id = ? AND piece_color = ?")
                ->execute([$toX, $toY, $gameId, $color]);

            $moveNum = $this->nextMoveNumber($gameId);
            $this->pdo->prepare(
                "INSERT INTO moves (game_id, move_number, piece_color, action_type, from_x, from_y, to_x, to_y)
                 VALUES (?, ?, ?, 'pawn', ?, ?, ?, ?)"
            )->execute([$gameId, $moveNum, $color, $fromX, $fromY, $toX, $toY]);

            $winner = null;
            if (($color === 'W' && $toY === 8) || ($color === 'B' && $toY === 0)) {
                $winner = $color;
                $this->pdo->prepare("UPDATE games SET status = 'ended', result = ? WHERE game_id = ?")
                ->execute([$winner, $gameId]);
            }
            //Αυτό ουσιαστικά δεν θα γίνει ποτέ true και αυτο γιατί έχουμε τον αλγοριθμο για να ελέγχουμε αν έχουμε έστω μια κίνηση που να επιτρέπεται
            elseif(isDeadlock($updated)){
                $winner = 'D';
                $this->pdo->prepare("UPDATE games SET status = 'ended', result = 'D' WHERE game_id = ?")
                ->execute([$gameId]);
            
            } 
            else {
                $nextTurn = $color === 'W' ? 'B' : 'W';
                $this->pdo->prepare("UPDATE game_status SET p_turn = ? WHERE game_id = ?")
                    ->execute([$nextTurn, $gameId]);  
                $winner = $this->runBotTurnIfNeeded($gameId, $updated);
            }

            $this->pdo->commit();
            return ['ok' => true, 'move_number' => $moveNum, 'winner' => $winner];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function placeWall(int $gameId, int $x, int $y, string $orientation): array
    {
        if (!in_array($orientation, ['H', 'V'], true) || $x < 0 || $x > 7 || $y < 0 || $y > 7) {
            throw new RuntimeException('invalid wall', 400);
        }

        $this->pdo->beginTransaction();
        try {
            $state = $this->lockAndValidateTurn($gameId);
            $color = $state['color'];

            $stmt = $this->pdo->prepare("SELECT walls_left FROM players WHERE game_id = ? AND piece_color = ? FOR UPDATE");
            $stmt->execute([$gameId, $color]);
            $wallsLeft = (int)$stmt->fetchColumn();
            if ($wallsLeft <= 0) {
                throw new RuntimeException('no walls left', 400);
            }
            //Παίρνω το τελευταίο στιγμηότοιπο του παιχνιδιού.
            $gameState = $this->loadGameState($gameId);
            if ($gameState === null)
                 {
                throw new RuntimeException('invalid game state', 409);
                }
            //Ελέγχω δεν έχει περάσει ο χρόνος που δεν είναι ενεργός ο παίχτεις.
            $timerEvent = $this->checkTimers($gameId, $gameState);
            if ($timerEvent !== null) 
                {
                $this->pdo->commit();
                $msg = $timerEvent === 'aborted'
                ? 'inactive timeout - game aborted'
                : 'turn time expired - turn changed';
                throw new RuntimeException($msg, 409);
                }

            $updated = applyWall($gameState, $x, $y, $orientation);
            if ($updated === null) {
                throw new RuntimeException('illegal wall placement', 400);
            }

            $stmt = $this->pdo->prepare("SELECT COALESCE(MAX(wall_number), 0) + 1 FROM walls WHERE game_id = ?");
            $stmt->execute([$gameId]);
            $wallNum = (int)$stmt->fetchColumn();

            $this->pdo->prepare(
                "INSERT INTO walls (game_id, wall_number, x, y, orientation) VALUES (?, ?, ?, ?, ?)"
            )->execute([$gameId, $wallNum, $x, $y, $orientation]);

            $this->pdo->prepare(
                "UPDATE players SET walls_left = walls_left - 1 WHERE game_id = ? AND piece_color = ?"
            )->execute([$gameId, $color]);

            $moveNum = $this->nextMoveNumber($gameId);
            $this->pdo->prepare(
                "INSERT INTO moves (game_id, move_number, piece_color, action_type, wall_x, wall_y, wall_orientation)
                 VALUES (?, ?, ?, 'wall', ?, ?, ?)"
            )->execute([$gameId, $moveNum, $color, $x, $y, $orientation]);
            
            $winner = null;
            //Αυτό ουσιαστικά δεν θα γίνει ποτέ true και αυτο γιατί έχουμε τον αλγοριθμο για να ελέγχουμε αν έχουμε έστω μια κίνηση που να επιτρέπεται
            if(isDeadlock($updated))
                {   
                    $winner = 'D';
                    $this->pdo ->prepare("UPDATE games set result ='D' , status='ended' where game_id = ?")
                    ->execute([$gameId]);
                }
            else
                {
                    $nextTurn = $color === 'W' ? 'B' : 'W';
                    $this->pdo->prepare("UPDATE game_status SET p_turn = ? WHERE game_id = ?")
                     ->execute([$nextTurn, $gameId]);
                    // Αν ο αντίπαλος είναι το bot, απαντάει αμέσως
                    $winner = $this->runBotTurnIfNeeded($gameId, $updated);
                }
            $this->pdo->commit();
            return ['ok' => true, 'move_number' => $moveNum, 'wall_number' => $wallNum,'winner' => $winner];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function status(int $gameId): ?array
    {


        $this->pdo->beginTransaction();
        try{
         $stmt = $this->pdo->prepare("SELECT status FROM games WHERE game_id = ? FOR UPDATE");
            $stmt->execute([$gameId]);
            //Ελέγχω αν το παιχνίδι έχει ξεκινήσει 
            if ($stmt->fetchColumn() === 'started') {
                //Παίρνω το τελευταίο στιγμιότυπο του παιχνιδίου.
                $preState = $this->loadGameState($gameId);
                //Ελέγχω αν έχουν λήξει τα χρονόμετρα.
                if ($preState !== null) {
                    $this->checkTimers($gameId, $preState);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Διάβασμα όλων των πινάκων από τη βάση με καινούργια δεδομένα
        $queries = [
            'games'   => 'SELECT * FROM games WHERE game_id = ?',
            'players' => 'SELECT piece_color, username, walls_left FROM players WHERE game_id = ?',
            'board'   => 'SELECT piece_color, x, y FROM board WHERE game_id = ?',
            'walls'   => 'SELECT wall_number, x, y, orientation FROM walls WHERE game_id = ?',
            'turn'    => 'SELECT p_turn, last_change FROM game_status WHERE game_id = ?',
            'moves'   => 'SELECT * FROM moves WHERE game_id = ? ORDER BY move_number ASC',
        ];

        $out = [];
        //Εκτέλεση του κάθε κομμάτι sql.
        foreach ($queries as $key => $sql) {
            $s = $this->pdo->prepare($sql);
            $s->execute([$gameId]);
            $out[$key] = $s->fetchAll();
        }

        // Προσθήκη των 4 έξτρα πεδίων για την επικοινωνία με το Frondend (χρόνος, χρώμα, έγκυρες κινήσεις, η ελάχιστες κινήσης τερματισμού)
        $gameRow   = $out['games'][0] ?? null;
        $gameState = $this->loadGameState($gameId);

        //Παίρνω τα ελάχιστα βήματα που χρειάζεται κάθε παίκτης για να φτάσει στη γραμμή τερματισμού
        $out['steps_to_goal'] = ['W' => null, 'B' => null];
        if ($gameState !== null) {
            $out['steps_to_goal']['W'] = shortestPathSteps($gameState['walls'], $gameState['players'][1]);
            $out['steps_to_goal']['B'] = shortestPathSteps($gameState['walls'], $gameState['players'][2]);
        }

        //Πόσα δευτερόλεπτα απομένουν για τον τρέχοντα γύρο
        $out['turn_seconds_left'] = 0;
        if ($gameRow && $gameRow['status'] === 'started' && $gameState !== null) {
            $elapsed = max(0, time() - $gameState['last_move_time']);
            $out['turn_seconds_left'] = max(0, self::TURN_SECONDS - $elapsed);
        }

        //Ποιο χρώμα έχει ο χρήστης που κάνει το αίτημα
        $myColor = null;
        foreach ($out['players'] as $p) {
            if ($p['username'] === $this->username) {
                $myColor = $p['piece_color'];
                break;
            }
        }
        $out['my_color'] = $myColor;

        //Έγκυρες κινήσεις (μόνο αν το παιχνίδι τρέχει και έχει σειρά αυτός ο χρήστης)
        $out['valid_moves'] = [];
        if (
            $gameRow &&
            $gameRow['status'] === 'started' &&
            $gameState !== null &&
            $myColor !== null &&
            ($out['turn'][0]['p_turn'] ?? null) === $myColor
        ) {
            $out['valid_moves'] = validMovementSetOfPlayer($gameState);
        }

        return $out;
    }
   
    //Μεταφράζει τους πίνακες MySQL στον πίνακα $game που χρειάζεται ο rules_of_the_game.php
    private function loadGameState(int $gameId ): ?array
    {
        //Ετοιμάζω την συνάρτηση για να πάρω τον χρόνο που έγινε η τελευτία κίνηση
        $stmt = $this->pdo->prepare(
            "SELECT p_turn, UNIX_TIMESTAMP(last_change) AS last_change_ts
               FROM game_status
              WHERE game_id = ?"
        );
        $stmt->execute([$gameId]);
        //Επιστρέφει έναν πίνακα απο την βάση όπου τα κλειδία είναι τα ονόματα των στηλών
        $st = $stmt->fetch(PDO::FETCH_ASSOC);
        //Για να ελέγχουμε αν έχει αποτελέσματα
        if ($st === false) {
            return null;
        }

        $game = [
            'turn'           => $st['p_turn'] === 'W' ? 1 : 2,
            'last_move_time' => (int)($st['last_change_ts'] ?? 0),
            'players'        => [],
            'walls'          => [],
        ];

        $stmt = $this->pdo->prepare(
            "SELECT b.piece_color, b.x, b.y, p.walls_left
               FROM board b
               JOIN players p ON b.game_id = p.game_id AND b.piece_color = p.piece_color
              WHERE b.game_id = ?"
        );
        //Γεμίζω τον πίνακα με τα στοιχεία του παίχτει
        $stmt->execute([$gameId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $num = $row['piece_color'] === 'W' ? 1 : 2;
            $game['players'][$num] = [
                'x'      => (int)$row['x'],
                'y'      => (int)$row['y'],
                'walls'  => (int)$row['walls_left'],
                'goal_y' => $num === 1 ? 8 : 0,
            ];
        }
        // Ελέγχω αν υπαρχουν δυο παιχτες γενικα στο game 
        if (!isset($game['players'][1], $game['players'][2])) {
            return null;
        }

        $stmt = $this->pdo->prepare("SELECT x, y, orientation FROM walls WHERE game_id = ? ORDER BY wall_number ASC");
        $stmt->execute([$gameId]);
        // Γεμίζω τον πίνακα με τα στοιχεία των τοίχων
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $game['walls'][] = [
                'x'           => (int)$row['x'],
                'y'           => (int)$row['y'],
                'orientation' => (string)$row['orientation'],
            ];
        }

        return $game;
    }

    //Ακυρώνει την σειρά αν έληξε ο χρόνος του παίκτη που έχει σειρά
    private function changeTurnIfTimeExpired(int $gameId, array $gameState): bool
{                                //Μεταβλητή που είναι σταθερά για να την αλλάζω απο την αρχή του αρχείου.
    if (PlayerHasTime($gameState,self::TURN_SECONDS)) {
        return false;
    }

    $nextTurn = $gameState['turn'] === 1 ? 'B' : 'W';
    // Ενημερώνει τη βάση ότι άλλαξε η σειρά λόγω χρόνου και μηδενίζει το χρονόμετρο
    $this->pdo->prepare(
        "UPDATE game_status SET p_turn = ?, last_change = CURRENT_TIMESTAMP WHERE game_id = ?"
    )->execute([$nextTurn, $gameId]);

    return true;
}

    // Παίζει και αποθηκεύει την κίνηση του bot αν ο αντίπαλος είναι το __BOT__
    private function runBotTurnIfNeeded(int $gameId, array $stateAfterHuman): ?string
    {
        if ($stateAfterHuman['turn'] !== 2) {
            return null;
        }

        $stmt = $this->pdo->prepare("SELECT username FROM players WHERE game_id = ? AND piece_color = 'B'");
        $stmt->execute([$gameId]);
        if ($stmt->fetchColumn() !== self::BOT_USERNAME) {
            return null;
        }

        $afterBot = ComputerPlayMoves($stateAfterHuman);
        if ($afterBot === null) {
            return null;
        }

        $moveNum = $this->nextMoveNumber($gameId);

        if (count($afterBot['walls']) > count($stateAfterHuman['walls'])) {
            $newWall = $afterBot['walls'][array_key_last($afterBot['walls'])];

            $stmt = $this->pdo->prepare("SELECT COALESCE(MAX(wall_number), 0) + 1 FROM walls WHERE game_id = ?");
            $stmt->execute([$gameId]);
            $wallNum = (int)$stmt->fetchColumn();

            $this->pdo->prepare(
                "INSERT INTO walls (game_id, wall_number, x, y, orientation) VALUES (?, ?, ?, ?, ?)"
            )->execute([$gameId, $wallNum, $newWall['x'], $newWall['y'], $newWall['orientation']]);

            $this->pdo->prepare(
                "UPDATE players SET walls_left = walls_left - 1 WHERE game_id = ? AND piece_color = 'B'"
            )->execute([$gameId]);

            $this->pdo->prepare(
                "INSERT INTO moves (game_id, move_number, piece_color, action_type, wall_x, wall_y, wall_orientation)
                 VALUES (?, ?, 'B', 'wall', ?, ?, ?)"
            )->execute([$gameId, $moveNum, $newWall['x'], $newWall['y'], $newWall['orientation']]);
        } else {
            $fromX = $stateAfterHuman['players'][2]['x'];
            $fromY = $stateAfterHuman['players'][2]['y'];
            $toX   = $afterBot['players'][2]['x'];
            $toY   = $afterBot['players'][2]['y'];

            $this->pdo->prepare("UPDATE board SET x = ?, y = ? WHERE game_id = ? AND piece_color = 'B'")
                ->execute([$toX, $toY, $gameId]);

            $this->pdo->prepare(
                "INSERT INTO moves (game_id, move_number, piece_color, action_type, from_x, from_y, to_x, to_y)
                 VALUES (?, ?, 'B', 'pawn', ?, ?, ?, ?)"
            )->execute([$gameId, $moveNum, $fromX, $fromY, $toX, $toY]);
        }

        if (IsPlayWin($afterBot) === 2) {
            $this->pdo->prepare("UPDATE games SET status = 'ended', result = 'B' WHERE game_id = ?")
                ->execute([$gameId]);
            return 'B';
        }
        //Αυτό ουσιαστικά δεν θα γίνει ποτέ true και αυτο γιατί έχουμε τον αλγοριθμο για να ελέγχουμε αν έχουμε έστω μια κίνηση που να επιτρέπεται
        if (isDeadlock($afterBot)) {
            $this->pdo->prepare("UPDATE games SET status = 'ended', result = 'D' WHERE game_id = ?")
                ->execute([$gameId]);
            return 'D';
        }

        $this->pdo->prepare("UPDATE game_status SET p_turn = 'W', last_change = CURRENT_TIMESTAMP WHERE game_id = ?")
            ->execute([$gameId]);

        return null;
    }

//Ελέγχει αν ο πάιχτεις έχει ξεπεράσει το όριο MAX_INACTIVE_SECONDS ώστε να χάσει την παρτήδα του και αν έχει ξεπεράσει το όριο που μπορείς να αποφασήσει την κίνηση του.
private function checkTimers(int $gameId, array $gameState): ?string
{                                                       //σταθερά που ορίσα πάνω για να το ελέγχω πιο εύκολα 
    if($this->abortIfInactive($gameId,$gameState,self::MAX_INACTIVE_SECONDS) === true)
        {
            return 'aborted';
        }
    elseif($this->changeTurnIfTimeExpired($gameId, $gameState)=== true)
        {  
            $gameState['turn'] = $gameState['turn'] === 1 ? 2 : 1;
            $gameState['last_move_time'] = time();
            $this->runBotTurnIfNeeded($gameId, $gameState);
            return 'turn_changed';
        }
    return null;
}  
//Ελέγχει με βάσει την τελευταία κίνηση του παίχτει αν δεν έχει κάνει τίποτα για maxInactiveSeconds τότε σταματάει το game  και νικάει ο αλλος παίχτεις.
private function abortIfInactive(int $gameId, array $gameState, int $maxInactiveSeconds = 300): bool
{
    $currentColor = $gameState['turn'] === 1 ? 'W' : 'B';

    // Πότε έκανε τελευταία πραγματική κίνηση αυτός ο παίκτης
    $stmt = $this->pdo->prepare(
        "SELECT UNIX_TIMESTAMP(MAX(played_at)) FROM moves WHERE game_id = ? AND piece_color = ?"
    );
    $stmt->execute([$gameId, $currentColor]);
    $lastMoveTs = $stmt->fetchColumn();

    // Αν δεν έχει παίξει ακόμα καμία κίνηση, μετράμε από την 1η κίνηση του αγώνα (ή το created_at)
    if ($lastMoveTs === false || $lastMoveTs === null) {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(
                (SELECT UNIX_TIMESTAMP(MIN(played_at)) FROM moves WHERE game_id = ?),
                (SELECT UNIX_TIMESTAMP(created_at) FROM games WHERE game_id = ?)
             )"
        );
        $stmt->execute([$gameId, $gameId]);
        $lastMoveTs = $stmt->fetchColumn();
    }

    if ($lastMoveTs === false || (time() - (int)$lastMoveTs) < $maxInactiveSeconds) {
        return false;
    }
    // Αν πέρασαν  τα 5 λεπτά τότε ακυρώνεται η παρτίδα και κερδίζει ο αντίπαλος.
    $winner = $currentColor === 'W' ? 'B' : 'W';
    $this->pdo->prepare(
        "UPDATE games SET status = 'aborted', result = ? WHERE game_id = ? AND status = 'started'"
    )->execute([$winner, $gameId]);

    return true;
}

    //Αυτό θα είναι η επιλογή για την παραίτηση όποτε θέλει ο παίχτεις ,αλλά μόνο αν συμμετέχει στο παιχνίδι.
    public function surrender(int $gameId):array
    {
        $this->pdo->beginTransaction();
        try
        {  //Παίρνω την παρτίδα παιχνιδιού και κοιτάω να δώ αν έχει τελείωσει 
           $stmt = $this->pdo->prepare("SELECT status FROM games WHERE game_id = ? FOR UPDATE");
           $stmt->execute([$gameId]);
           $gameStatus = $stmt->fetchColumn();

           if ($gameStatus === false) 
            {
                throw new RuntimeException('game not found', 404);
            }
           if ($gameStatus !== 'started' && $gameStatus !== 'initialized') 
            {
                throw new RuntimeException('game already finished', 409);
            }
            //Κοιτάω αν αυτό που παίζει ,είναι και εκείνο που ζητάει το surrender.
            $stmt = $this->pdo->prepare("SELECT piece_color FROM players WHERE game_id = ? AND username = ?");
            $stmt->execute([$gameId, $this->username]);
            $color = $stmt->fetchColumn();

            if ($color === false) {
                throw new RuntimeException('not a player in this game', 403);
            }

            if($gameStatus==='started')
            {
                    $winner = $color === 'W' ? 'B' : 'W';
            }
            else
            {
                $winner =null;
            }
            
         $this->pdo->prepare("UPDATE games SET status = 'aborted', result = ? WHERE game_id = ?")
                ->execute([$winner, $gameId]);

            $this->pdo->commit();
            return ['ok' => true, 'status' => 'aborted', 'winner' => $winner];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function lockAndValidateTurn(int $gameId): array
    {
        $stmt = $this->pdo->prepare("SELECT status FROM games WHERE game_id = ? FOR UPDATE");
        $stmt->execute([$gameId]);
        $gameStatus = $stmt->fetchColumn();
        if ($gameStatus !== 'started') {
            throw new RuntimeException('game not started', 409);
        }

        $stmt = $this->pdo->prepare("SELECT piece_color FROM players WHERE game_id = ? AND username = ?");
        $stmt->execute([$gameId, $this->username]);
        $color = $stmt->fetchColumn();
        if ($color === false) {
            throw new RuntimeException('not a player in this game', 403);
        }

        $stmt = $this->pdo->prepare("SELECT p_turn FROM game_status WHERE game_id = ? FOR UPDATE");
        $stmt->execute([$gameId]);
        $turn = $stmt->fetchColumn();
        if ($turn !== $color) {
            throw new RuntimeException('not your turn', 403);
        }

        return ['color' => (string)$color];
    }

    private function nextMoveNumber(int $gameId): int
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(MAX(move_number), 0) + 1 FROM moves WHERE game_id = ?");
        $stmt->execute([$gameId]);
        return (int)$stmt->fetchColumn();
    }
}
