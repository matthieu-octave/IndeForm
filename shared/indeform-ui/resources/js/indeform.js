/*
 * Indé’Form · menus de l’en-tête (sélecteur de modules, menu utilisateur).
 * Ferme les menus <details data-if-menu> au clic extérieur ou avec la touche Échap.
 * Fichier servi par l’application (compatible avec une CSP script-src 'self').
 */
(function () {
    if (window.__ifMenus) return;
    window.__ifMenus = true;
    var close = function (except) {
        document.querySelectorAll('[data-if-menu][open]').forEach(function (d) {
            if (d !== except) d.removeAttribute('open');
        });
    };
    document.addEventListener('click', function (e) { close(e.target.closest('[data-if-menu]')); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(null); });
})();
