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
        // Knopf zum Thema und Links im Text: erst merken, dann wechseln – sonst erscheint der Hinweis auf der Zielseite noch einmal
        dialog.addEventListener('click', function (e) {
            var link = e.target.closest('a[href]');
            if (!link || !dialog.contains(link)) { return; }
            if (e.metaKey || e.ctrlKey || e.shiftKey || '_blank' === link.target) { seen(); return; }
            e.preventDefault();
            seen().then(function () { window.location.href = link.href; });
        });
        dialog.showModal();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
})();
