<x-indeform::switcher :module="$module" />
<script>
    (function () {
        if (window.__ifMenus) return; window.__ifMenus = true;
        var close = function (except) { document.querySelectorAll('[data-if-menu][open]').forEach(function (d) { if (d !== except) d.removeAttribute('open'); }); };
        document.addEventListener('click', function (e) { close(e.target.closest('[data-if-menu]')); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(null); });
    })();
</script>
