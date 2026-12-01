/**
 * Issue Tracker – Hinweis nach dem Login: Fenster öffnen und beim Schließen als gesehen merken.
 */
(function () {
    'use strict';

    function run() {
        var dialog = document.querySelector('dialog[data-it-announcement]');
        if (!dialog || dialog.open || typeof dialog.showModal !== 'function') { return; }
        var sent = false;

        function seen() {
            if (sent) { return Promise.resolve(); }
            sent = true;
            return fetch(dialog.getAttribute('data-it-announcement'), { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
        }

        dialog.querySelector('[data-it-ann-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('close', function () { seen(); dialog.remove(); });
        var open = dialog.querySelector('[data-it-ann-open]');
        if (open) {
            open.addEventListener('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey) { seen(); return; }
                // erst merken, dann wechseln – sonst erscheint der Hinweis auf der Zielseite noch einmal
                e.preventDefault();
                seen().then(function () { window.location.href = open.href; });
            });
        }
        dialog.showModal();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
