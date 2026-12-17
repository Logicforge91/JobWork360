// Compatibility entry point for older cached layouts. New layouts load app.js directly.
if (!document.querySelector('script[src$="/marketing/app.js"]')) {
    const sharedUi = document.createElement("script");
    sharedUi.src = "/marketing/app.js";
    sharedUi.defer = true;
    document.head.appendChild(sharedUi);
}
