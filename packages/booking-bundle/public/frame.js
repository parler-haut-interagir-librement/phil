/*
 * Tells the page that frames this one how tall it is, so that the frame never scrolls by itself. It sends a number and
 * nothing else, and does nothing outside a frame.
 */
(() => {
    if (window.parent === window) {
        return;
    }

    const send = () => {
        const height = Math.ceil(document.documentElement.getBoundingClientRect().height);
        window.parent.postMessage({ type: 'phil-booking:height', height }, '*');
    };

    new ResizeObserver(send).observe(document.documentElement);
    send();
})();
