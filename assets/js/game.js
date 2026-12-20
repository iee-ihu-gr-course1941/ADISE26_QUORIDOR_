const board = document.getElementById("game-board");
const turnLabel = document.getElementById("turn-label");
const gameMessage = document.getElementById("game-message");

const players = [
    { id: "one", x: 4, y: 0 },
    { id: "two", x: 4, y: 8 }
];

let currentPlayerId = "one";
let selected = false;

function getCurrentPlayer() {
    return players.find((player) => player.id === currentPlayerId);
}

function getPossibleMoves(player) {
    const opponent = players.find((item) => item.id !== player.id);
    const directions = [
        { x: 0, y: 1 },
        { x: 0, y: -1 },
        { x: -1, y: 0 },
        { x: 1, y: 0 }
    ];

    const moves = [];

    function isInsideBoard(x, y) {
        return x >= 0 && x < 9 && y >= 0 && y < 9;
    }

    for (const direction of directions) {
        const nextX = player.x + direction.x;
        const nextY = player.y + direction.y;

        if (!isInsideBoard(nextX, nextY)) {
            continue;
        }

        const nextIsOpponent =
            opponent.x === nextX && opponent.y === nextY;

        if (!nextIsOpponent) {
            moves.push({ x: nextX, y: nextY });
            continue;
        }

        const jumpX = opponent.x + direction.x;
        const jumpY = opponent.y + direction.y;

        if (isInsideBoard(jumpX, jumpY)) {
            moves.push({ x: jumpX, y: jumpY });
            continue;
        }

        const diagonalDirections = direction.x === 0
            ? [{ x: -1, y: 0 }, { x: 1, y: 0 }]
            : [{ x: 0, y: -1 }, { x: 0, y: 1 }];

        for (const diagonal of diagonalDirections) {
            const diagonalX = opponent.x + diagonal.x;
            const diagonalY = opponent.y + diagonal.y;

            if (isInsideBoard(diagonalX, diagonalY)) {
                moves.push({ x: diagonalX, y: diagonalY });
            }
        }
    }

    return moves;
}

function drawBoard() {
    const cells = document.createDocumentFragment();
    const currentPlayer = getCurrentPlayer();
    const possibleMoves = selected
        ? getPossibleMoves(currentPlayer)
        : [];

    for (let y = 0; y < 9; y++) {
        for (let x = 0; x < 9; x++) {
            const cell = document.createElement("div");

            cell.classList.add("board-cell");
            cell.setAttribute("role", "gridcell");
            cell.setAttribute("aria-label", `Θέση ${x + 1}, ${y + 1}`);
            cell.dataset.x = x;
            cell.dataset.y = y;
            cell.style.gridColumn = String(x * 2 + 1);
            cell.style.gridRow = String((8 - y) * 2 + 1);

            const playerOnCell = players.find(
                (player) => player.x === x && player.y === y
            );

            if (playerOnCell) {
                cell.classList.add(`player-${playerOnCell.id}`);

                if (playerOnCell.id === currentPlayerId && selected) {
                    cell.classList.add("selected");
                }
            }

            const isPossibleMove = possibleMoves.some(
                (position) => position.x === x && position.y === y
            );

            if (isPossibleMove) {
                cell.classList.add("possible");
            }

            cells.appendChild(cell);
        }
    }

    board.replaceChildren(cells);
    turnLabel.textContent = `Παίκτης ${currentPlayerId === "one" ? "1" : "2"}`;
}

board.addEventListener("click", (event) => {
    const cell = event.target.closest(".board-cell");

    if (!cell) {
        return;
    }

    const x = Number(cell.dataset.x);
    const y = Number(cell.dataset.y);
    const currentPlayer = getCurrentPlayer();

    if (x === currentPlayer.x && y === currentPlayer.y) {
        selected = !selected;
        gameMessage.textContent = selected
            ? "Διάλεξε ένα από τα πράσινα τετράγωνα."
            : "Κάνε κλικ στο πιόνι σου για να δεις τις κινήσεις.";
        drawBoard();
        return;
    }

    if (!selected) {
        gameMessage.textContent = "Πρώτα επίλεξε το πιόνι σου.";
        return;
    }

    const moveIsPossible = getPossibleMoves(currentPlayer).some(
        (position) => position.x === x && position.y === y
    );

    if (!moveIsPossible) {
        gameMessage.textContent = "Επίλεξε ένα πράσινο τετράγωνο.";
        return;
    }

    currentPlayer.x = x;
    currentPlayer.y = y;
    currentPlayerId = currentPlayerId === "one" ? "two" : "one";
    selected = false;

    turnLabel.textContent = `Παίκτης ${currentPlayerId === "one" ? "1" : "2"}`;
    gameMessage.textContent = `Σειρά του Παίκτη ${currentPlayerId === "one" ? "1" : "2"}.`;
    drawBoard();
});

drawBoard();