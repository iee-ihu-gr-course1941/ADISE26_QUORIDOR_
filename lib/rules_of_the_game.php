<?php

declare(strict_types=1); // Ενεργοποίηση αυστηρού τύπου για τις μεταβλητές 
// και αποτρέπει σιωπηλές αλλοιώσεις δεδομένων 

//-------------------Κεντρικές Συναρτήσεις ελέγχου παιχνιδιού.Επικοινωνουν απευθείας με το Game.php --------------------------------

//Τοποθέτηση των τοίχων στο ταμπλό , μειώνει το απόθεμα και αλλάζει τον γύρο.
function applyWall(array $game, int $x, int $y, string $orientation): ?array
{
    if (IsPlayWin($game) !== null) {
        return null; // Το παιχνίδι έχει ήδη τελειώσει
    }
    //Έλεγχος αν επιτρέπεται ο τοίχος (απόθεμα, όρια, σύγκρουση, BFS μη εγκλωβισμού)
    if (!isWallPlacementValid($x, $y, $orientation, $game)) {
        return null; // Παράνομη τοποθέτηση τοίχου
    }

    //Προσθήκη του τοίχου στο ταμπλό
    $game['walls'][] = [
        'x' => $x,
        'y' => $y,
        'orientation' => $orientation
    ];

    //Μείωση των διαθέσιμων τοίχων του παίκτη κατά 1
    $game = decreaseWalls($game);

    //Αλλαγή σειράς και ανανέωση χρονομέτρου (ο τοίχος δεν δίνει άμεση νίκη)
    return nextTurn($game);
}


//Μετακίνηση του πιονιού στην νέα θέση μετά απο τους απαραίτητους ελέγχους.
function applyMove(array $game, int $newX, int $newY): ?array
{
    if (IsPlayWin($game) !== null) {
        return null; // Το παιχνίδι έχει ήδη τελειώσει
    }
    $validMoves = validMovementSetOfPlayer($game);
    // Έλεγχος αν η νέα θέση υπάρχει στον πίνακα με τις έγκυρες κινήσεις του παίκτη
    if (!in_array(['x' => $newX, 'y' => $newY], $validMoves, true)) {
        return null; // Παράνομη κίνηση
    }
    $game['players'][$game['turn']]['x'] = $newX;
    $game['players'][$game['turn']]['y'] = $newY;
    // Eλέγχουμε αν ο παίκτης έχει κερδίσει με αυτή την κίνηση, αν ναι επιστρέφουμε το παιχνίδι χωρίς να αλλάξουμε τον γύρο
    if (IsPlayWin($game) !== null) {
        return $game; // Ο παίκτης κέρδισε, δεν αλλάζουμε τον γύρο
    }


    return nextTurn($game);
}


//Συνάρτηση όπου λειτουργεί σαν χρονόμετρο.
function PlayerHasTime(array $game, int $limit = 40): bool
{

    if (array_key_exists('last_move_time', $game) && $game['last_move_time'] !== null && $game['last_move_time'] !== 0) {
        $currentTime = time();
        $elapsedTime = $currentTime - $game['last_move_time'];
        return $elapsedTime <= $limit; // Ελέγχουμε αν έχουν περάσει λιγότερα από $limit δευτερόλεπτα
    }
    return true; // Αν δεν υπάρχει last_move_time, θεωρούμε ότι ο παίκτης έχει χρόνο

}


//Επιστρέφει ένα πίνακα με τις έγκυρες συντεταγμένες κινήσεις του παίκτη (απλές κινήσεις και άλματα)
function validMovementSetOfPlayer(array $game): array
{
    $player = $game['players'][$game['turn']];
    $walls = $game['walls'];
    $opponentTurn = $game['turn'] === 1 ? 2 : 1;
    $opponent = $game['players'][$opponentTurn];
    //Οι 4 πιθανές γειτονικές θέσεις γύρω από τον παίκτη
    $standardMoves = [
        ['x' => $player['x'], 'y' => $player['y'] + 1], // πάνω
        ['x' => $player['x'], 'y' => $player['y'] - 1], // κάτω
        ['x' => $player['x'] - 1, 'y' => $player['y']], // αριστερά
        ['x' => $player['x'] + 1, 'y' => $player['y']], // δεξιά
    ];
    $moves = [];


    foreach ($standardMoves as $pos) {
        //Ελεγχουμε αν η θέση του παίχτη έιναι 1 τετράγωνο μακριά από 
        //τον αντίπαλο και αν είναι το χειριστή η συνάρτηση PlayerHasPlayerNearby()
        if ($pos['x'] === $opponent['x'] && $pos['y'] === $opponent['y']) {
            continue; // Αποκλείουμε την κίνηση προς τη θέση του αντιπάλου
        }

        // Έλεγχος αν η θέση είναι εντός του ταμπλό και αν δεν υπάρχει τοίχος ανάμεσα στον παίκτη και την καινούργια θέση
        if (IsInsideBoard($pos['x'], $pos['y']) && !hasWallBetween($walls, $player['x'], $player['y'], $pos['x'], $pos['y'])) {
            $moves[] = ['x' => $pos['x'], 'y' => $pos['y']];
        }
    }
    // Προσθέτουμε τυχόν έγκυρες κινήσεις άλματος (ευθεία ή διαγώνια) πάνω από τον αντίπαλο
    $Jumps = PlayerHasPlayerNearby($game);
    if (!empty($Jumps)) {
        foreach ($Jumps as $jump) {
            $moves[] = ['x' => $jump['x'], 'y' => $jump['y']];
        }
    }

    return $moves;
}


//Εκτελεί την κίνηση του bot τυχαία και λειτουργεί το βήμα με βάση την BFS.
function ComputerPlayMoves(array $game): ?array
{
    if (IsPlayWin($game) !== null) {
        return null; // Το παιχνίδι έχει ήδη τελειώσει
    }
    $player = $game['players'][$game['turn']];

    // Τυχαια και εφόσον έχει τοίχους, δοκιμάζει να βάλει τυχαίο τοίχο
    if ($player['walls'] > 0 && rand(1, 2) === 2) {
        $orientations = ['H', 'V'];

        // Δοκιμάζει έως 15 τυχαίες θέσεις τοίχου μέχρι να βρει κάποια νόμιμη
        for ($i = 0; $i < 15; $i++) {
            $wx = rand(0, 7);
            $wy = rand(0, 7);
            $orientation = $orientations[rand(0, 1)];

            $newGame = applyWall($game, $wx, $wy, $orientation);
            if ($newGame !== null) {
                return $newGame; // Νόμιμη τοποθέτηση τοίχου
            }
        }
    }
    // Αν έτυχε 1 ή  αν δεν έχει τοίχους, ή αν δεν βρέθηκε έγκυρος τοίχος)
    $validMoves = validMovementSetOfPlayer($game);
    if (empty($validMoves)) {
        return null; // Δεν υπάρχουν έγκυρες κινήσεις
    }

    // Αντί για εντελώς τυχαία κίνηση, διαλέγει αυτήν που μειώνει περισσότερο τα βήματα προς το goal_y
    shuffle($validMoves); // Ανακατέυουμε τις κινήσεις ώστε να μην είναι πάντα η ίδια
    $bestMove = $validMoves[0];
    $minSteps = 85; // Αρχικοποίηση με μέγιστη τιμή για να βρούμε το ελάχιστο 9*9=81 <85
    // Για κάθε έγκυρη κίνηση, υπολογίζουμε τα βήματα προς το goal_y και κρατάμε την καλύτερη 
    //δηλαδή εκείνη που μας δίνει τα λιγότερα επόμενα steps
    foreach ($validMoves as $move) {
        $steps = shortestPathSteps($game['walls'], ['x' => $move['x'], 'y' => $move['y'], 'goal_y' => $player['goal_y']]);
        if ($steps !== null && $steps < $minSteps) {
            $minSteps = $steps;
            $bestMove = $move;
        }
    }

    return applyMove($game, $bestMove['x'], $bestMove['y']);
}

//Ελεγχει αν νίκησε ο παίκτης και επιστρέφει τον αριθμό του νικητή ή null αν δεν υπάρχει νικητής
function IsPlayWin(array $game): ?int
{

    //Έλεγχος αν ο παίκτης έχει φτάσει στην αντίθετη πλευρά του ταμπλό
    if ($game['turn'] === 1 && $game['players'][1]['y'] === $game['players'][1]['goal_y']) {
        return 1; // Ο Παίκτης 1 κερδίζει

    } elseif ($game['turn'] === 2 && $game['players'][2]['y'] === $game['players'][2]['goal_y']) {

        return 2; // Ο Παίκτης 2 κερδίζει

    }

    return null;
}

// Ελέγχει αν ο παίκτης δεν έχει ούτε έγκυρη κίνηση πιονιού ούτε διαθέσιμους τοίχους
function isDeadlock(array $game): bool
{
    $hasMoves = !empty(validMovementSetOfPlayer($game));
    $hasWalls = $game['players'][$game['turn']]['walls'] > 0;

    return !$hasMoves && !$hasWalls;
}


// Έλεγχος αν υπάρχει έγκυρη διαδρομή για τον παίκτη προς τη γραμμή τερματισμού(BFS algorithm) και επιστρέφει
// τον ελάχιστο αριθμό βημάτων μέχρι τον στόχο
function shortestPathSteps(array $walls, array $player): ?int
{
    $startX = $player['x'];
    $startY = $player['y'];
    $goalY = $player['goal_y'];

    $queue = new SplQueue();
    $queue->enqueue([$startX, $startY, 0]); // [x, y, βήματα μέχρι εδώ]

    $visited = [];
    $visited[$startX . ',' . $startY] = true;

    $directions = [[0, 1], [0, -1], [-1, 0], [1, 0]];

    while (!$queue->isEmpty()) {
        [$x, $y, $steps] = $queue->dequeue();

        if ($y === $goalY) {
            return $steps; // Ελάχιστα βήματα για τον τερματισμό
        }

        foreach ($directions as [$dx, $dy]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            $key = $nx . ',' . $ny;

            if (IsInsideBoard($nx, $ny) && !isset($visited[$key]) && !hasWallBetween($walls, $x, $y, $nx, $ny)) {
                $visited[$key] = true;
                $queue->enqueue([$nx, $ny, $steps + 1]);
            }
        }
    }

    return null; // Δεν υπάρχει διαδρομή , o παίκτης είναι εγκλωβισμένος
}


//--------------------------Βοηθητικές Συναρτήσεις ελέγχου παιχνιδιού ---------------------------------

// Βοηθητικές με σχέση το ταμπλό.-------------------------------------

//Ελέγχει αν οι συντεταγμένες είναι εντός του ταμπλό
function IsInsideBoard(int $x, int $y): bool
{
    return (($x >= 0 && $x < 9) && ($y >= 0 && $y < 9));
}

// Επιστρέφει την αλλαγή σειράς του παίκτη που παίζει και ενημερώνει τον χρόνο της τελευταίας κίνησης
function nextTurn(array $game): array
{
    $game['turn'] = $game['turn'] === 1 ? 2 : 1;
    $game['last_move_time'] = time(); // Ενημέρωση του χρόνου της τελευταίας κίνησης
    return $game;
}

//Μειώνει τον αριθμό των διαθέσιμων τοίχων του παίκτη κατά 1
function decreaseWalls(array $game): array
{
    if ($game['players'][$game['turn']]['walls'] > 0) {
        $game['players'][$game['turn']]['walls'] -= 1;
    }
    return $game;
}

//Βοηθητικές με σχέση την κίνηση του παίχτη.

// Επιστρέφει τις έγκυρες κινήσεις άλματος (ευθεία ή διαγώνια και για τοίχους) αν ο αντίπαλος είναι δίπλα στον παίκτη 
function PlayerHasPlayerNearby(array $game): array
{
    $player = $game['players'][$game['turn']];
    $opponentTurn = $game['turn'] === 1 ? 2 : 1;
    $opponent = $game['players'][$opponentTurn];
    $walls = $game['walls'];

    $dx = $player['x'] - $opponent['x'];
    $dy = $player['y'] - $opponent['y'];

    $moves = [];

    if ($dx < -1 || $dx > 1 || $dy < -1 || $dy > 1 || abs($dx) + abs($dy) !== 1) {
        return []; // Ο αντίπαλος δεν είναι 1 τετράγωνο δίπλα στον παίκτη
    }

    // Έλεγχος για τοίχο ανάμεσα στους παίκτες
    if (hasWallBetween($walls, $player['x'], $player['y'], $opponent['x'], $opponent['y'])) {
        return [];
    }

    if ($dx === 1 && $dy === 0) {
        // Ο αντίπαλος είναι αριστερά από τον παίκτη (χ1 -1 = χ2)
        if (IsInsideBoard($player['x'] - 2, $player['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $player['x'] - 2, $player['y'])) {
            $moves[] = ['x' => $player['x'] - 2, 'y' => $player['y']]; // Ο αντίπαλος είναι αριστερά από τον παίκτη και η μελλοντική θέση είναι εντός του ταμπλό
        }
        // Το ευθύ άλμα αριστερά εμποδίζεται (τοίχος ή άκρη ταμπλό) — έλεγχος διαγώνιων
        else {

            if (IsInsideBoard($opponent['x'], $opponent['y'] + 1) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'], $opponent['y'] + 1)) {
                $moves[] = ['x' => $opponent['x'], 'y' => $opponent['y'] + 1];
            }
            if (IsInsideBoard($opponent['x'], $opponent['y'] - 1) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'], $opponent['y'] - 1)) {
                $moves[] = ['x' => $opponent['x'], 'y' => $opponent['y'] - 1];
            }
        }
    }

    if ($dx === -1 && $dy === 0) {
        // Ο αντίπαλος είναι δεξιά από τον παίκτη(χ1 +1 = χ2)
        if (IsInsideBoard($player['x'] + 2, $player['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $player['x'] + 2, $player['y'])) {

            $moves[] = ['x' => $player['x'] + 2, 'y' => $player['y']]; // Ο αντίπαλος είναι δεξιά από τον παίκτη και η μελλοντική θέση είναι εντός του ταμπλό
        }
        // Το ευθύ άλμα δεξιά εμποδίζεται (τοίχος ή άκρη ταμπλό) και έλεγχος αν είναι διαγώνιο άλμα
        else {
            if (IsInsideBoard($opponent['x'], $opponent['y'] + 1) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'], $opponent['y'] + 1)) {
                $moves[] = ['x' => $opponent['x'], 'y' => $opponent['y'] + 1];
            }
            if (IsInsideBoard($opponent['x'], $opponent['y'] - 1) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'], $opponent['y'] - 1)) {
                $moves[] = ['x' => $opponent['x'], 'y' => $opponent['y'] - 1];
            }
        }
    }
    if ($dx === 0 && $dy === 1) {
        // Ο αντίπαλος είναι κάτω από τον παίκτη(y1 -1 = y2)
        if (IsInsideBoard($player['x'], $player['y'] - 2) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $player['x'], $player['y'] - 2)) {

            $moves[] = ['x' => $player['x'], 'y' => $player['y'] - 2]; // Ο αντίπαλος είναι κάτω από τον παίκτη και η μελλοντική θέση είναι εντός του ταμπλό
        }
        // Το ευθύ άλμα κάτω εμποδίζεται (τοίχος ή άκρη ταμπλό) και έλεγχος αν είναι διαγώνιο άλμα
        else {

            if (IsInsideBoard($opponent['x'] - 1, $opponent['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'] - 1, $opponent['y'])) {
                $moves[] = ['x' => $opponent['x'] - 1, 'y' => $opponent['y']];
            }
            if (IsInsideBoard($opponent['x'] + 1, $opponent['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'] + 1, $opponent['y'])) {
                $moves[] = ['x' => $opponent['x'] + 1, 'y' => $opponent['y']];
            }
        }
    }
    if ($dx === 0 && $dy === -1) {
        // Ο αντίπαλος είναι πάνω από τον παίκτη(y1 +1 = y2)
        if (IsInsideBoard($player['x'], $player['y'] + 2) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $player['x'], $player['y'] + 2)) {

            $moves[] = ['x' => $player['x'], 'y' => $player['y'] + 2]; // Ο αντίπαλος είναι πάνω από τον παίκτη και η μελλοντική θέση είναι εντός του ταμπλό
        }
        // Το ευθύ άλμα πάνω εμποδίζεται (τοίχος ή άκρη ταμπλό) και έλεγχος αν είναι διαγώνιο άλμα
        else {

            if (IsInsideBoard($opponent['x'] - 1, $opponent['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'] - 1, $opponent['y'])) {
                $moves[] = ['x' => $opponent['x'] - 1, 'y' => $opponent['y']];
            }
            if (IsInsideBoard($opponent['x'] + 1, $opponent['y']) && !hasWallBetween($walls, $opponent['x'], $opponent['y'], $opponent['x'] + 1, $opponent['y'])) {
                $moves[] = ['x' => $opponent['x'] + 1, 'y' => $opponent['y']];
            }
        }
    }

    return $moves;
}

//Βοηθητικές ως αφορά την δημιουργία και τοποθέτηση τοίχου.

//Ελέγχει αν υπάρχει σύγκρουση με υπάρχοντες τοίχους
function hasWallCollision(array $walls, int $x, int $y, string $orientation): bool
{


    foreach ($walls as $wall) {
        if ($wall['x'] === $x && $wall['y'] === $y) {
            return true; //Υπάρχει σύγκρουση με υπάρχοντα τοίχο
        }
        if ($wall['orientation'] === 'H' && $orientation === 'H') {
            if ($wall['y'] === $y && ($wall['x'] + 1 === $x || $wall['x'] - 1 === $x)) {
                return true; //Υπάρχει σύγκρουση με υπάρχοντα οριζόντιο τοίχο
            }
        }
        if ($wall['orientation'] === 'V' && $orientation === 'V') {
            if ($wall['x'] === $x && ($wall['y'] + 1 === $y || $wall['y'] - 1 === $y)) {
                return true; //Υπάρχει σύγκρουση με υπάρχοντα τοίχο
            }
        }
    }
    return false; // Δεν υπάρχει σύγκρουση
}

//Ελέγχει αν ένας τοίχος είναι έγκυρος ως προς την τοποθέτηση μεσα στο ταμπλό, σύγκρουση με υπάρχον τοίχο και αν εγκλωβίζει τον παίχτη. 
function isWallPlacementValid(int $x, int $y, string $orientation, array $game): bool
{

    if ($game['players'][$game['turn']]['walls'] <= 0) {

        return false; // Ο παίκτης δεν έχει διαθέσιμους τοίχους
    }

    // Έλεγχος αν η θέση του τοίχου είναι έγκυρη και μέσα στο ταμπλό
    if (!IsWallPositionValid($x, $y, $orientation)) {

        return false;
    }

    // Έλεγχος για σύγκρουση με υπάρχοντες τοίχους
    if (hasWallCollision($game['walls'], $x, $y, $orientation)) {
        return false;
    }
    // Προσθήκη του τοίχου προσωρινά για να ελέγξουμε αν εγκλωβίζει κάποιον παίκτη
    $tempWalls = $game['walls'];
    $tempWalls[] = ['x' => $x, 'y' => $y, 'orientation' => $orientation];
    // Έλεγχος αν η τοποθέτηση του τοίχου δεν εγκλωβίζει κανέναν παίκτη
    if (shortestPathSteps($tempWalls, $game['players'][1]) === null || shortestPathSteps($tempWalls, $game['players'][2]) === null) {
        return false;
    }

    return true; // Η τοποθέτηση του τοίχου είναι έγκυρη
}


//Ελεγχει αν η θέση του τοίχου είναι έγκυρη(H ή V) και μέσα στο ταμπλό
function IsWallPositionValid(int $x, int $y, string $orientation): bool
{
    //Τα === τα χρησιμοποιούμε για να ελέγξουμε και τον τύπο της μεταβλητής, όχι μόνο την τιμή της
    if ($orientation === 'H' || $orientation === 'V') {
        return IsInsideBoard($x, $y) && IsInsideBoard($x + 1, $y + 1);
    }

    return false;
}


// Έλεγχος αν υπάρχει τοίχος ανάμεσα σε δύο σημεία
function hasWallBetween(array $walls, int $x1, int $y1, int $x2, int $y2): bool
{
    foreach ($walls as $wall) {
        if ($wall['orientation'] === 'H') {
            $sameColumn = ($x1 === $wall['x'] || $x1 === $wall['x'] + 1);
            // Κίνηση πάνω (y1 -> y1+1) ή κάτω (y1+1 -> y1) πάνω από τον οριζόντιο τοίχο
            if ($sameColumn && (
                ($y1 === $wall['y'] && $y2 === $wall['y'] + 1) ||
                ($y1 === $wall['y'] + 1 && $y2 === $wall['y'])
            )) {
                return true;
            }
        } elseif ($wall['orientation'] === 'V') {
            $sameRow = ($y1 === $wall['y'] || $y1 === $wall['y'] + 1);
            // Κίνηση δεξιά (x1 -> x1+1) ή αριστερά (x1+1 -> x1) μέσα από τον κάθετο τοίχο
            if ($sameRow && (
                ($x1 === $wall['x'] && $x2 === $wall['x'] + 1) ||
                ($x1 === $wall['x'] + 1 && $x2 === $wall['x'])
            )) {
                return true;
            }
        }
    }

    return false;
}



//Κλείνει το αρχείο rules_of_the_game.php χωρίς να κλείσει την PHP tag για να επιτρέψει την εισαγωγή του σε άλλα αρχεία χωρίς προβλήματα.
