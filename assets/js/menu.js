const playButton = document.getElementById("play-button");
const mainMenu = document.getElementById("main-menu");
const playOptions = document.getElementById("play-options");
const backButton = document.getElementById("back-to-menu");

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

        if (playerName) {
            playerName.textContent = username;
        }

        if (welcomeName) {
            welcomeName.textContent = username;
        }

        if (userAvatar && username) {
            userAvatar.textContent = [...username][0].toLocaleUpperCase("el");
        }
    } catch (error) {
        console.error("Σφάλμα φόρτωσης χρήστη:", error);
    }
}

loadUser();