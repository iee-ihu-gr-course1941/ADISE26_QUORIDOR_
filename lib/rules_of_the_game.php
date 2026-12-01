<?php

declare(strict_types=1); // Ενεργοποίηση αυστηρού τύπου για τις μεταβλητές 
// και αποτρέπει σιωπηλές αλλοιώσεις δεδομένων 
/*
        #Aρχικοποίηση του παιχνιδιού
        $game = [
        'turn' => 1,
        'players' => [
        1 => ['x' => 4, 'y' => 0, 'walls' => 10, 'goal_y' => 8],
        2 => ['x' => 4, 'y' => 8, 'walls' => 10, 'goal_y' => 0],
        ],
        'walls' => [
        ['x' => 4, 'y' => 0, 'orientation' => 'H'], // Τοίχος ακριβώς κάτω από τον Παίκτη 1]];



        var_dump(validMovementSetOfPlayer($game));*/



//Κεντικές Συναρτήσεις ελέγχου παιχνιδού --------------------------------------------------------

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

    //decreaseWalls($game); // Μείωση των διαθέσιμων τοίχων του παίκτη Δεν θα μπει εδώ απλος τώρα για ομαδοποίησει.

    return true; // Η τοποθέτηση του τοίχου είναι έγκυρη
}







function IsPlayWin(array $game): ?int
{

    #Έλεγχος αν ο παίκτης έχει φτάσει στην αντίθετη πλευρά του ταμπλό
    if ($game['turn'] === 1 && $game['players'][1]['y'] === $game['players'][1]['goal_y']) {
        return 1; // Ο Παίκτης 1 κερδίζει

    } elseif ($game['turn'] === 2 && $game['players'][2]['y'] === $game['players'][2]['goal_y']) {

        return 2; // Ο Παίκτης 2 κερδίζει

    }

    return null;
}





function PlayerHasTime(array $game, int $limit = 40): bool
{

    if (array_key_exists('last_move_time', $game) && $game['last_move_time'] !== null && $game['last_move_time'] !== 0) {
        $currentTime = time();
        $elapsedTime = $currentTime - $game['last_move_time'];
        return $elapsedTime <= $limit; // Ελέγχουμε αν έχουν περάσει λιγότερα από $limit δευτερόλεπτα
    }
    // $game['turn'] = $game['turn'] === 1 ? 2 : 1; // Επαναφορά της σειράς στον παίκτη 1
    return true; // Αν δεν υπάρχει last_move_time, θεωρούμε ότι ο παίκτης έχει χρόνο

}









#Επιστρέφει ένα πίνακα με τις έγκυρες κινήσεις του παίκτη

function validMovementSetOfPlayer(array $game): array

{
    $player = $game['players'][$game['turn']];
    $walls = $game['walls'];
    #Αρχικοποίηση των κινήσεων με βάση τα όρια του ταμπλό
    $moves = [
        'up' => IsInsideBoard($player['x'], $player['y'] + 1),
        'down' => IsInsideBoard($player['x'], $player['y'] - 1),
        'left' => IsInsideBoard($player['x'] - 1, $player['y']),
        'right' => IsInsideBoard($player['x'] + 1, $player['y'])
    ];

    #Έλεγχος για τοίχους που εμποδίζουν την κίνηση
    foreach ($walls as $wall) {

        // Έλεγχος για οριζόντιους τοίχους
        if ($wall['orientation'] === 'H') {
            $sameColumn = ($player['x'] === $wall['x'] || $player['x'] === $wall['x'] + 1);
            if ($sameColumn && $player['y'] === $wall['y']) {
                $moves['up'] = false;
            }

            if ($sameColumn && $player['y'] === $wall['y'] + 1) {
                $moves['down'] = false;
            }
        // Έλεγχος για κάθετους τοίχους
        } elseif ($wall['orientation'] === 'V') {
            $sameRow = ($player['y'] === $wall['y'] || $player['y'] === $wall['y'] + 1);
            if ($sameRow && $player['x'] === $wall['x']) {
                $moves['right'] = false;
            }

            if ($sameRow && $player['x'] === $wall['x'] + 1) {
                $moves['left'] = false;
            }
        }
    }



    return $moves;
}

//Βοηθητικές Συναρτήσεις ελέγχου παιχνιδού -----------------------------------------------------





#Ελέγχει αν οι συντεταγμένες είναι εντός του ταμπλό
function IsInsideBoard(int $x, int $y): bool
{
    return ($x >= 0 && $x < 9 && $y >= 0 && $y < 9);
}



#Ελέγχει αν υπάρχει σύγκρουση με υπάρχοντες τοίχους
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


#Μειώνει τον αριθμό των διαθέσιμων τοίχων του παίκτη κατά 1
function decreaseWalls(array $game): array
{
    if ($game['players'][$game['turn']]['walls'] > 0) {
        $game['players'][$game['turn']]['walls'] -= 1;
    }
    return $game;
}


#Ελεγχει αν η θέση του τοίχου είναι έγκυρη και μέσα στο ταμπλό
function IsWallPositionValid(int $x, int $y, string $orientation): bool
{
    #Τα === τα χρησιμοποιούμε για να ελέγξουμε και τον τύπο της μεταβλητής, όχι μόνο την τιμή της
    if ($orientation === 'H' || $orientation === 'V') {
        return IsInsideBoard($x, $y) && IsInsideBoard($x + 1, $y + 1);
    }

    return false;
}


//Κλείνει το αρχείο Quoridor.php χωρίς να κλείσει την PHP tag για να επιτρέψει την εισαγωγή του σε άλλα αρχεία χωρίς προβλήματα.
