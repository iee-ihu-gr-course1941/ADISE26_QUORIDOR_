const playButton = document.getElementById("play-button");
const mainMenu = document.getElementById("main-menu");
const playOptions = document.getElementById("play-options");
const backButton = document.getElementById("back-to-menu");

playButton.addEventListener("click", () => {
    mainMenu.hidden = true;
    playOptions.hidden = false;
});

backButton.addEventListener("click", () => {
    playOptions.hidden = true;
    mainMenu.hidden = false;
});