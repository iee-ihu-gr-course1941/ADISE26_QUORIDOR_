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

helpButton.addEventListener("click", () => helpDialog.showModal()); //Άνοιγμα Κανόνων
        
helpDialog.addEventListener("click", (event) => {
    if (event.target === helpDialog) helpDialog.close();    //Κλείσιμο κανόνων κάνοντας κλικ έξω από το παράθυρο
}); 



/*Η startGame(action) ζητά από το API να ξεκινήσει παρτίδα.
Το action μπορεί να είναι create, join ή create_bot. Όταν πάρει απάντηση 
με το game_id, μεταφέρει τον χρήστη στο game.html μαζί με αυτό το ID.
*/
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
/*Η loadUser() παίρνει το όνομα από το me.php.
Μετά το βάζει στα στοιχεία του χρήστη στο μενού. Αν δεν υπάρχει ενεργή σύνδεση, 
οδηγεί πίσω στο login.
*/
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
const menuSettingsButton = document.getElementById("settings-button");
const menuSettingsPanel = document.getElementById("settings-panel");
const closeSettingsButton = document.getElementById("close-settings-button");

menuSettingsButton.addEventListener("click", () => {
    document.getElementById("main-menu").hidden = true;
    document.getElementById("play-options").hidden = true;
    menuSettingsPanel.hidden = false;
});

closeSettingsButton.addEventListener("click", () => {
    menuSettingsPanel.hidden = true;
    document.getElementById("main-menu").hidden = false;
});
const menuProfileButton = document.getElementById("profile-button");
const menuProfilePanel = document.getElementById("profile-panel");
const closeProfileButton = document.getElementById("close-profile-button");
const cancelProfileButton = document.getElementById("cancel-profile-button");
const profileUsernameInput = document.getElementById("profile-username-input");

menuProfileButton.addEventListener("click", () => {
    const playerName = document.getElementById("player-name");

    profileUsernameInput.value = playerName.textContent.trim();
    document.getElementById("main-menu").hidden = true;
    document.getElementById("play-options").hidden = true;
    menuProfilePanel.hidden = false;
});

function closeMenuProfilePanel() {
    menuProfilePanel.hidden = true;
    document.getElementById("main-menu").hidden = false;
}

closeProfileButton.addEventListener("click", closeMenuProfilePanel);
cancelProfileButton.addEventListener("click", closeMenuProfilePanel);

const menuAboutButton = document.getElementById("about-button");
const menuAboutPanel = document.getElementById("about-panel");
const closeAboutButton = document.getElementById("close-about-button");

menuAboutButton.addEventListener("click", () => {
    document.getElementById("main-menu").hidden = true;
    document.getElementById("play-options").hidden = true;
    menuAboutPanel.hidden = false;
});

closeAboutButton.addEventListener("click", () => {
    menuAboutPanel.hidden = true;
    document.getElementById("main-menu").hidden = false;
});