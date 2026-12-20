<?php
declare(strict_types=1);

class Game
{
    private PDO $pdo;
    private string $username;

    public function __construct(PDO $pdo, string $username)
    {
        $this->pdo = $pdo;
        $this->username = $username;
    }

    public function create(): array
    {
        $this->pdo->beginTransaction();
        $this->pdo->exec("INSERT INTO games () VALUES ()");
        $gameId = (int)$this->pdo->lastInsertId();

        $this->pdo->prepare("INSERT INTO players (game_id, piece_color, username) VALUES (?, 'W', ?)")
            ->execute([$gameId, $this->username]);
        $this->pdo->prepare("INSERT INTO board (game_id, piece_color, x, y) VALUES (?, 'W', 4, 0)")
            ->execute([$gameId]);
        $this->pdo->prepare("INSERT INTO game_status (game_id) VALUES (?)")
            ->execute([$gameId]);

        $this->pdo->commit();

        return ['game_id' => $gameId, 'piece_color' => 'W'];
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
        $this->pdo->prepare("UPDATE games SET status = 'started' WHERE game_id = ?")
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

            $stmt = $this->pdo->prepare("SELECT x, y FROM board WHERE game_id = ? AND piece_color = ? FOR UPDATE");
            $stmt->execute([$gameId, $color]);
            $pos = $stmt->fetch();
            if (!$pos) {
                throw new RuntimeException('player piece not found', 400);
            }

            $fromX = (int)$pos['x'];
            $fromY = (int)$pos['y'];

            if ($toX < 0 || $toX > 8 || $toY < 0 || $toY > 8 || ($fromX === $toX && $fromY === $toY)) {
                throw new RuntimeException('invalid move', 400);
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
            } else {
                $nextTurn = $color === 'W' ? 'B' : 'W';
                $this->pdo->prepare("UPDATE game_status SET p_turn = ? WHERE game_id = ?")
                    ->execute([$nextTurn, $gameId]);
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

            $nextTurn = $color === 'W' ? 'B' : 'W';
            $this->pdo->prepare("UPDATE game_status SET p_turn = ? WHERE game_id = ?")
                ->execute([$nextTurn, $gameId]);

            $this->pdo->commit();
            return ['ok' => true, 'move_number' => $moveNum, 'wall_number' => $wallNum];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function status(int $gameId): array
    {
        $queries = [
            'games'   => 'SELECT * FROM games WHERE game_id = ?',
            'players' => 'SELECT piece_color, username, walls_left FROM players WHERE game_id = ?',
            'board'   => 'SELECT piece_color, x, y FROM board WHERE game_id = ?',
            'walls'   => 'SELECT wall_number, x, y, orientation FROM walls WHERE game_id = ?',
            'turn'    => 'SELECT p_turn, last_change FROM game_status WHERE game_id = ?',
            'moves'   => 'SELECT * FROM moves WHERE game_id = ? ORDER BY move_number ASC',
        ];

        $out = [];
        foreach ($queries as $key => $sql) {
            $s = $this->pdo->prepare($sql);
            $s->execute([$gameId]);
            $out[$key] = $s->fetchAll();
        }

        return $out;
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
