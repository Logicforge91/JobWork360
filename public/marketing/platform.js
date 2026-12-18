// Compatibility entry point for older cached layouts. New layouts load app.css and app.js directly.
if (!document.querySelector('link[href$="/marketing/app.css"]')) {
    const sharedStyles = document.createElement("link");
    sharedStyles.rel = "stylesheet";
    sharedStyles.href = "/marketing/app.css";
    document.head.appendChild(sharedStyles);
}

if (!document.querySelector('script[src$="/marketing/app.js"]')) {
    const sharedUi = document.createElement("script");
    sharedUi.src = "/marketing/app.js";
    sharedUi.defer = true;
    document.head.appendChild(sharedUi);
}
