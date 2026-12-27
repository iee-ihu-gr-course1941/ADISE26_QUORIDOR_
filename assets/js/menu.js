const playButton = document.getElementById("play-button");
const mainMenu = document.getElementById("main-menu");
const playOptions = document.getElementById("play-options");
const backButton = document.getElementById("back-to-menu");
const playMessage = document.getElementById("play-message");

const actionButtons = [
    document.getElementById("create-game-button"),
    document.getElementById("join-game-button"),
    document.getElementById("create-bot-button")
];

if (playButton && mainMenu && playOptions) {
    playButton.addEventListener("click", () => {
        mainMenu.hidden = true;
        playOptions.hidden = false;
    });
}

if (backButton && mainMenu && playOptions) {
    backButton.addEventListener("click", () => {
        playOptions.hidden = true;
        mainMenu.hidden = false;
    });
}

async function startGame(action) {
    actionButtons.forEach((button) => {
        if (button) button.disabled = true;
    });

    playMessage.textContent = "Ετοιμάζουμε το παιχνίδι...";

    try {
        const response = await fetch(`../api.php?action=${action}`, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                Accept: "application/json"
            }
        });

        if (response.status === 401) {
            window.location.href = "login.html";
            return;
        }

        const data = await response.json();

        if (!response.ok) {
            if (action === "join" && data.error === "no open game") {
                throw new Error("Δεν υπάρχει τώρα παιχνίδι που περιμένει αντίπαλο.");
            }

            throw new Error(data.error || "Δεν ήταν δυνατή η έναρξη του παιχνιδιού.");
        }

        const mode = action === "create_bot" ? "computer" : "human";
        const params = new URLSearchParams({
            game_id: String(data.game_id),
            piece_color: data.piece_color,
            mode
        });

        window.location.href = `game.html?${params.toString()}`;
    } catch (error) {
        playMessage.textContent = error.message;
    } finally {
        actionButtons.forEach((button) => {
            if (button) button.disabled = false;
        });
    }
}

document.getElementById("create-game-button")
    ?.addEventListener("click", () => startGame("create"));

document.getElementById("join-game-button")
    ?.addEventListener("click", () => startGame("join"));

document.getElementById("create-bot-button")
    ?.addEventListener("click", () => startGame("create_bot"));

async function loadUser() {
    const playerName = document.getElementById("player-name");
    const welcomeName = document.getElementById("welcome-name");
    const userAvatar = document.querySelector(".user-avatar");

    try {
        const response = await fetch("../me.php", {
            credentials: "same-origin",
            headers: {
                Accept: "application/json"
            }
        });

        if (response.status === 401) {
            window.location.href = "login.html";
            return;
        }

        if (!response.ok) {
            throw new Error("Δεν ήταν δυνατή η φόρτωση του χρήστη.");
        }

        const user = await response.json();
        const username = user.username;

        if (playerName) playerName.textContent = username;
        if (welcomeName) welcomeName.textContent = username;

        if (userAvatar && username) {
            userAvatar.textContent = [...username][0].toLocaleUpperCase("el");
        }
    } catch (error) {
        console.error("Σφάλμα φόρτωσης χρήστη:", error);
    }
}

loadUser();