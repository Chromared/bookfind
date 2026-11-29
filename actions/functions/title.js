//Copyright (C) 2026 Coding Artist (Mitali Jadhavro)

// Optional title flashing helper — no longer auto-started so tab titles stay stable.
// Call startPageTitleFlashing() from a page to alternate between its title and "BookFind".
let pageTitle = document.title;
let pageTitleTimeout;

const startPageTitleFlashing = () => {
    pageTitleTimeout = setInterval(function () {
        document.title = document.title === pageTitle ? "BookFind" : pageTitle;
    }, 1500);
};