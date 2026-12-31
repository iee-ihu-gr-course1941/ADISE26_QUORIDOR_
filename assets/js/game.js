const board = document.getElementById("game-board");
const gameId = new URLSearchParams(window.location.search).get("game_id");

let currentState = null;
let refreshTimer = null;
let submittingMove = false;

const turnLabel = document.getElementById("turn-label");
const gameStatus = document.getElementById("game-status");
const actionTitle = document.getElementById("action-title");
const gameMessage = document.getElementById("game-message");

const moveModeButton = document.getElementById("move-mode");
const wallModeButton = document.getElementById("wall-mode");

const horizontalButton = document.getElementById("horizontal-wall");
const verticalButton = document.getElementById("vertical-wall");

horizontalButton.addEventListener("click", () => {
    if (wallModeButton.classList.contains("active")) {
        horizontalButton.classList.add("active");
        verticalButton.classList.remove("active");
        horizontalButton.setAttribute("aria-pressed", "true");
        verticalButton.setAttribute("aria-pressed", "false");
    }
});

verticalButton.addEventListener("click", () => {
    if (wallModeButton.classList.contains("active")) {
        verticalButton.classList.add("active");
        horizontalButton.classList.remove("active");
        verticalButton.setAttribute("aria-pressed", "true");
        horizontalButton.setAttribute("aria-pressed", "false");
    }
});

const surrenderButton = document.getElementById("surrender-button");
const surrenderDialog = document.getElementById("surrender-dialog");
const confirmSurrenderButton = document.getElementById("confirm-surrender");
const cancelSurrenderButton = document.getElementById("cancel-surrender");

surrenderButton.addEventListener("click", () => {
    surrenderDialog.showModal();
});

/*confirmSurrender() εδώ*/

cancelSurrenderButton.addEventListener("click", () => {
    surrenderDialog.close();
});

const soundButton = document.getElementById("sound-button");
const helpButton = document.getElementById("help-button");
const helpDialog = document.getElementById("help-dialog");
let isOn = true;
soundButton.classList.toggle("is-on", isOn);

soundButton.addEventListener("click", () => {
    isOn = !isOn;
    soundButton.classList.toggle("is-on", isOn);
    soundButton.setAttribute("aria-pressed", String(isOn));
    soundButton.setAttribute("aria-label", isOn ? "Turn sound off" : "Turn sound on");
    console.log("sound is now " + (isOn ? "on" : "off"));


});




let currentMode = "move";

function playerName(players, color) {
    const player = players.find((item) => item.piece_color === color);
    return player?.username || (color === "W" ? "Παίκτης 1" : "Παίκτης 2");
}



/*Η renderBoard(state) σχεδιάζει το ταμπλό.
Φτιάχνει τα 81 τετράγωνα του ταμπλό 9×9, βάζει τα πιόνια στις σωστές θέσεις και 
μαρκάρει τις νόμιμες κινήσεις. Όταν είσαι σε λειτουργία τοίχου και είναι η σειρά σου, 
δημιουργεί και τις θέσεις όπου μπορείς να δοκιμάσεις να βάλεις τοίχο. Στο τέλος 
αντικαθιστά το περιεχόμενο του ταμπλό με το καινούργιο.
*/
function renderBoard(state) {
    const elements = document.createDocumentFragment();
    const pieces = state.board || [];
    const validMoves = state.valid_moves || [];
    const canPlaceWall =
    currentMode === "wall" &&
    state.games?.[0]?.status === "started" &&
    state.my_color === state.turn?.[0]?.p_turn;

    board.classList.toggle("wall-mode", canPlaceWall);

    for (let y = 0; y < 9; y++) {
        for (let x = 0; x < 9; x++) {
            const cell = document.createElement("div");
            cell.className = "board-cell";
            cell.dataset.x = String(x);
            cell.dataset.y = String(y);
            cell.setAttribute("role", "gridcell");
            cell.style.gridColumn = String(x * 2 + 1);
            cell.style.gridRow = String((8 - y) * 2 + 1);

            const piece = pieces.find(
                (item) => Number(item.x) === x && Number(item.y) === y
            );

            if (piece) {
                cell.classList.add(
                    piece.piece_color === "W" ? "player-one" : "player-two"
                );
            }

            const isValidMove = currentMode === "move" && validMoves.some(
                (move) => Number(move.x) === x && Number(move.y) === y
            );

            if (isValidMove) {
                cell.classList.add("possible");
            }

            elements.appendChild(cell);
        }
    }
    if (canPlaceWall) {
    for (let y = 0; y < 8; y++) {
        for (let x = 0; x < 8; x++) {
            for (const orientation of ["H", "V"]) {
                const slot = document.createElement("button");
                slot.type = "button";
                slot.className = "wall-slot";
                slot.dataset.x = String(x);
                slot.dataset.y = String(y);
                slot.dataset.orientation = orientation;
                slot.setAttribute("aria-label", "Θέση τοίχου");

                if (orientation === "H") {
                    slot.style.gridColumn = `${x * 2 + 1} / span 3`;
                    slot.style.gridRow = String(2 * (8 - y));
                } else {
                    slot.style.gridColumn = String(x * 2 + 2);
                    slot.style.gridRow = `${2 * (7 - y) + 1} / span 3`;
                }

                elements.appendChild(slot);
            }
        }
    }
}

    for (const wall of state.walls || []) {
        const piece = document.createElement("div");
        piece.className = "placed-wall";

        const x = Number(wall.x);
        const y = Number(wall.y);

        if (wall.orientation === "H") {
            piece.style.gridColumn = `${x * 2 + 1} / span 3`;
            piece.style.gridRow = String(2 * (8 - y));
        } else {
            piece.style.gridColumn = String(x * 2 + 2);
            piece.style.gridRow = `${2 * (7 - y) + 1} / span 3`;
        }

        elements.appendChild(piece);
    }

    board.replaceChildren(elements);
}
/*Η showGameState(state) ενημερώνει τα κείμενα.
Βάζει τα ονόματα των παικτών, τους τοίχους που τους απομένουν και μηνύματα 
όπως «Η σειρά σου» ή «Περιμένουμε αντίπαλο». Έπειτα καλεί τη renderBoard για να 
ανανεώσει το ταμπλό.
*/
function showGameState(state) {
    currentState = state;
    const game = state.games?.[0];

    if (!game) {
        throw new Error("Δεν βρέθηκε αυτή η παρτίδα.");
    }

    const players = state.players || [];
    const turnColor = state.turn?.[0]?.p_turn;

    document.getElementById("player-one-name").textContent =
        playerName(players, "W");
    document.getElementById("player-two-name").textContent =
        playerName(players, "B");

    const white = players.find((player) => player.piece_color === "W");
    const black = players.find((player) => player.piece_color === "B");

    document.getElementById("player-one-walls").textContent =
        `${white?.walls_left ?? 10} τοίχοι`;
    document.getElementById("player-two-walls").textContent =
        `${black?.walls_left ?? 10} τοίχοι`;

    const myPlayer = players.find(
        (player) => player.piece_color === state.my_color
    );

    if (myPlayer) {
        document.getElementById("player-name").textContent = myPlayer.username;
    }

    if (game.status === "initialized") {
        gameStatus.textContent = "Περιμένουμε αντίπαλο";
        actionTitle.textContent = "Η παρτίδα δημιουργήθηκε";
        gameMessage.textContent = "Περιμένουμε να συμμετάσχει άλλος παίκτης.";
    } else if (game.status === "started") {
        const myTurn = state.my_color === turnColor;

        gameStatus.textContent = "Σε εξέλιξη";
        turnLabel.textContent = playerName(players, turnColor);
        actionTitle.textContent = myTurn ? "Η σειρά σου" : "Σειρά αντιπάλου";
        gameMessage.textContent = myTurn
            ? "Οι νόμιμες κινήσεις εμφανίζονται με πράσινο."
            : "Περίμενε να ολοκληρώσει την κίνησή του ο αντίπαλος.";
    } else {
        gameStatus.textContent = "Ολοκληρώθηκε";
        actionTitle.textContent = "Η παρτίδα τελείωσε";
        gameMessage.textContent = `Κατάσταση: ${game.status}`;
    }

    renderBoard(state);
}
moveModeButton.addEventListener("click", () => {
    currentMode = "move";
    moveModeButton.classList.add("active");
    wallModeButton.classList.remove("active");

    if (currentState) {
        gameMessage.textContent = "Οι νόμιμες κινήσεις εμφανίζονται με πράσινο.";
        renderBoard(currentState);
    }
});





wallModeButton.addEventListener("click", () => {
    currentMode = "wall";
    wallModeButton.classList.add("active");
    moveModeButton.classList.remove("active");

    if (currentState) {
        gameMessage.textContent = "Επίλεξε θέση για τον τοίχο.";
        renderBoard(currentState);
    }
});
//φτιάχνει ένα άδειο ταμπλό για προεπισκόπηση. Όταν έρθει πραγματική κατάσταση από το API, το ταμπλό ξανασχεδιάζεται με τα δεδομένα της παρτίδας.
renderBoard({ board: [], valid_moves: [], walls: [] });
/*Η loadGame() ζητά την κατάσταση από το backend.
Κάνει αίτημα στο api.php?action=status. Αν πάρει απάντηση, εμφανίζει την 
παρτίδα. Όσο το παιχνίδι είναι ενεργό, ξαναρωτά το API κάθε 3 δευτερόλεπτα 
ώστε να βλέπεις και τις αλλαγές του αντιπάλου.
*/
async function loadGame() {
    if (refreshTimer) {
        clearTimeout(refreshTimer);
        refreshTimer = null;
    }

    if (!gameId) {
        gameStatus.textContent = "Δεν βρέθηκε παιχνίδι";
        gameMessage.textContent = "Άνοιξε την παρτίδα από το μενού.";
        return;
    }

    try {
        const response = await fetch(
            `../api.php?action=status&game_id=${encodeURIComponent(gameId)}`,
            {
                credentials: "same-origin",
                headers: { Accept: "application/json" }
            }
        );

        if (response.status === 401) {
            window.location.href = "login.html";
            return;
        }

        const state = await response.json();

        if (!response.ok) {
            throw new Error(state.error || "Δεν φορτώθηκε η παρτίδα.");
        }

        showGameState(state);

        const status = state.games?.[0]?.status;
        if (status === "initialized" || status === "started") {
            refreshTimer = setTimeout(loadGame, 3000);
        }
    } catch (error) {
        gameStatus.textContent = "Σφάλμα";
        gameMessage.textContent = error.message;
    }
}
/*Οι submitMove και submitWall στέλνουν τις κινήσεις.
Η submitMove ελέγχει πρώτα αν το τετράγωνο είναι μέσα στις νόμιμες κινήσεις και 
μετά στέλνει την κίνηση στο API. Η submitWall στέλνει τις συντεταγμένες και 
τον προσανατολισμό του τοίχου.
*/
async function submitMove(x, y) {
    if (submittingMove || !currentState) {
        return;
    }
//Ο έλεγχος των νόμιμων κινήσεων στο JavaScript βοηθά την εμφάνιση. Το backend πρέπει επίσης να ελέγχει την κίνηση πριν την αποθηκεύσει.
    const isValidMove = (currentState.valid_moves || []).some(
        (move) => Number(move.x) === x && Number(move.y) === y
    );

    if (!isValidMove) {
        gameMessage.textContent = "Επίλεξε ένα πράσινο τετράγωνο.";
        return;
    }

    submittingMove = true;
    gameMessage.textContent = "Καταχωρούμε την κίνηση...";

    try {
        const response = await fetch("../api.php?action=move", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                game_id: Number(gameId),
                to_x: x,
                to_y: y
            })
        });

        if (response.status === 401) {
            window.location.href = "login.html";
            return;
        }

        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.error || "Η κίνηση δεν έγινε δεκτή.");
        }

        await loadGame();
    } catch (error) {
        gameMessage.textContent = error.message;
    } finally {
        submittingMove = false;
    }
}
async function submitWall(x, y, orientation) {
    if (submittingMove || !currentState) {
        return;
    }

    submittingMove = true;
    gameMessage.textContent = "Καταχωρούμε τον τοίχο...";

    try {
        const response = await fetch("../api.php?action=wall", {
            method: "POST",
            credentials: "same-origin",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                game_id: Number(gameId),
                x: x,
                y: y,
                orientation: orientation
            })
        });

        if (response.status === 401) {
            window.location.href = "login.html";
            return;
        }

        const result = await response.json();

        if (!response.ok) {
            throw new Error(result.error || "Ο τοίχος δεν τοποθετήθηκε.");
        }

        await loadGame();
    } catch (error) {
        gameMessage.textContent = error.message;
    } finally {
        submittingMove = false;
    }
}
/*Το click listener ξεχωρίζει τι πάτησες.
Αν πάτησες θέση τοίχου, καλεί submitWall. Αν πάτησες τετράγωνο, καλεί submitMove
*/
board.addEventListener("click", (event) => {
    const wallSlot = event.target.closest(".wall-slot");

    if (wallSlot) {
        submitWall(
            Number(wallSlot.dataset.x),
            Number(wallSlot.dataset.y),
            wallSlot.dataset.orientation
        );
        return;
    }

    const cell = event.target.closest(".board-cell");

    if (cell) {
        submitMove(Number(cell.dataset.x), Number(cell.dataset.y));
    }
});
loadGame();