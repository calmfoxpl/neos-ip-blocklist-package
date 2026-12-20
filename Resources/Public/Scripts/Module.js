/*
 * The blocklist module in the browser. The forms work without it; this only asks before a
 * line is taken off the list, in words the server translated.
 */
(() => {
    if (window.CalmfoxIpBlocklist) {
        return;
    }
    window.CalmfoxIpBlocklist = true;

    const wire = () => {
        document.querySelectorAll('.cfip-module form[data-confirm]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                if (!window.confirm(form.dataset.confirm)) {
                    event.preventDefault();
                }
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wire);
    } else {
        wire();
    }
})();
