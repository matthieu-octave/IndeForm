/*
 * Compte Indé’Form · jauge de robustesse des mots de passe.
 *
 * S’accroche à chaque champ <input name="password" autocomplete="new-password"> (invitation « Bienvenue »,
 * création de compte, réinitialisation, changement de mot de passe) et affiche, sous le champ, une jauge et un
 * conseil. La jauge ne bloque rien : la seule règle imposée par le serveur est la longueur (12 caractères) et,
 * en production, le refus des mots de passe connus dans des fuites. Pas de règle de composition (NIST / ANSSI) :
 * la jauge pousse plutôt vers la longueur et les phrases de passe.
 *
 * Estimation volontairement simple (pas de bibliothèque externe) : longueur × variété des caractères, en
 * neutralisant ce qui se devine (mots courants, suites, répétitions, années, e-mail ou nom saisis sur la page).
 * Fichier servi par l’application (compatible avec une CSP script-src 'self').
 */
(function () {
    'use strict';
    if (window.__ifPasswordStrength) return;
    window.__ifPasswordStrength = true;

    var MIN = 12;

    // Mots et motifs parmi les plus essayés (en minuscules, sans accents).
    var COMMON = [
        'motdepasse', 'password', 'passwort', 'azerty', 'qwerty', 'qwertz', 'azertyuiop', 'qwertyuiop', 'soleil',
        'bonjour', 'coucou', 'doudou', 'loulou', 'chouchou', 'marseille', 'paris', 'lyon', 'france', 'iloveyou',
        'jetaime', 'admin', 'administrateur', 'welcome', 'bienvenue', 'secret', 'login', 'connexion', 'utilisateur',
        'indeform', 'formpilot', 'formstudio', 'formation', 'formateur', 'compte', 'mowd', 'nicolas', 'julien',
        'camille', 'marie', 'thomas', 'princesse', 'football', 'dragon', 'monkey', 'master', 'shadow', 'sunshine',
        'superman', 'batman', 'pokemon', 'chocolat', 'licorne', 'abcdef', 'abc123', 'letmein', 'trustno1'
    ];
    var ROWS = ['azertyuiop', 'qsdfghjklm', 'wxcvbn', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', '1234567890', 'abcdefghijklmnopqrstuvwxyz'];

    var LEVELS = [
        { cls: 'is-short', label: 'Trop court' },
        { cls: 'is-weak', label: 'Faible', tip: 'Facile à deviner. Allongez-le, ou évitez les mots courants, les suites (123, azerty) et les répétitions.' },
        { cls: 'is-fair', label: 'Moyen', tip: 'Acceptable. Quelques caractères de plus le rendraient nettement plus sûr.' },
        { cls: 'is-good', label: 'Bon', tip: 'Bon mot de passe.' },
        { cls: 'is-strong', label: 'Excellent', tip: 'Très robuste.' }
    ];

    function normalize(s) {
        return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/0/g, 'o').replace(/[1!|]/g, 'i').replace(/3/g, 'e').replace(/4|@/g, 'a').replace(/5|\$/g, 's').replace(/7/g, 't');
    }

    function poolSize(pw) {
        var pool = 0;
        if (/[a-z]/.test(pw)) pool += 26;
        if (/[A-Z]/.test(pw)) pool += 26;
        if (/[0-9]/.test(pw)) pool += 10;
        if (/[ -\/:-@\[-`{-~]/.test(pw)) pool += 33;
        if (/[^\x00-\x7f]/.test(pw)) pool += 40;
        return Math.max(pool, 10);
    }

    // Nombre de caractères « utiles » une fois retirées les répétitions et les suites (aaaa, 1234, azer, cba).
    function effectiveLength(chars) {
        var n = 0, i = 0;
        while (i < chars.length) {
            var j = i + 1;
            while (j < chars.length && chars[j] === chars[i]) j++;
            if (j - i >= 3) { n += 1; i = j; continue; }
            var k = i + 1, step = null;
            while (k < chars.length) {
                var d = adjacent(chars[k - 1], chars[k]);
                if (d === 0 || (step !== null && d !== step)) break;
                step = d; k++;
            }
            if (k - i >= 3) { n += 1.5; i = k; continue; }
            n += 1; i++;
        }
        return n;
    }

    function adjacent(a, b) {
        a = a.toLowerCase(); b = b.toLowerCase();
        for (var r = 0; r < ROWS.length; r++) {
            var ia = ROWS[r].indexOf(a), ib = ROWS[r].indexOf(b);
            if (ia !== -1 && ib !== -1 && Math.abs(ia - ib) === 1) return ib - ia;
        }
        return 0;
    }

    // Renvoie { level: 0..4, missing: n }.
    function evaluate(pw, context) {
        var chars = Array.from(pw);
        if (chars.length < MIN) return { level: 0, missing: MIN - chars.length };

        var bitsPerChar = Math.log(poolSize(pw)) / Math.LN2;
        var bonus = 0;
        var words = COMMON.concat(context);

        // Années (1950 à 2039) : environ 7 bits. Repérées avant la conversion 0 → o, 1 → i…
        var masked = pw.replace(/(19[5-9]\d|20[0-3]\d)/g, function () { bonus += 7; return '\u0001'; });
        masked = normalize(masked);

        // Chaque mot deviné ne compte plus que comme un « symbole » d’environ 10 bits.
        words.forEach(function (w) {
            if (w.length < 4) return;
            while (masked.indexOf(w) !== -1) {
                masked = masked.replace(w, '\u0001');
                bonus += 10;
            }
        });

        var rest = Array.from(masked).filter(function (c) { return c !== '\u0001'; });
        var bits = effectiveLength(rest) * bitsPerChar + bonus;

        // Peu de caractères différents (ex. « abababababab ») : plafonné.
        var distinct = new Set(chars.map(function (c) { return c.toLowerCase(); })).size;
        bits = Math.min(bits, distinct * 6 + 8);

        var level = bits < 45 ? 1 : bits < 60 ? 2 : bits < 80 ? 3 : 4;
        return { level: level, missing: 0 };
    }

    function contextWords(form) {
        var out = [];
        form.querySelectorAll('input[type="email"], input[name="name"]').forEach(function (el) {
            var v = normalize(el.value || '');
            v.split(/[@.\s_\-+]+/).forEach(function (part) { if (part.length >= 4) out.push(part); });
        });
        (form.getAttribute('data-pw-context') || '').split(',').forEach(function (part) {
            part = normalize(part.trim());
            if (part.length >= 4) out.push(part);
        });
        return out;
    }

    function attach(input) {
        if (input.__ifStrength) return;
        input.__ifStrength = true;
        var form = input.form || document;

        var box = document.createElement('div');
        box.className = 'pw-strength';
        box.hidden = true;
        box.innerHTML = '<div class="pw-meter" aria-hidden="true"><span></span><span></span><span></span><span></span></div>'
            + '<p class="pw-text" aria-live="polite"></p>';
        var tipLine = document.createElement('p');
        tipLine.className = 'form-help pw-tip';
        tipLine.textContent = 'Astuce : une phrase de plusieurs mots, facile à retenir (par exemple «\u00a0cafe-velo-orage-lundi\u00a0»), est plus robuste qu’un mot court compliqué.';
        input.insertAdjacentElement('afterend', box);
        box.insertAdjacentElement('afterend', tipLine);

        var text = box.querySelector('.pw-text');
        var confirm = form.querySelector('input[name="password_confirmation"]');
        var match = null;
        if (confirm) {
            match = document.createElement('p');
            match.className = 'pw-match';
            match.setAttribute('aria-live', 'polite');
            match.hidden = true;
            confirm.insertAdjacentElement('afterend', match);
        }

        function update() {
            var pw = input.value;
            if (!pw) {
                box.hidden = true;
            } else {
                var r = evaluate(pw, contextWords(form));
                var lvl = LEVELS[r.level];
                box.hidden = false;
                box.className = 'pw-strength ' + lvl.cls;
                text.innerHTML = '';
                var strong = document.createElement('strong');
                strong.textContent = lvl.label;
                text.appendChild(strong);
                text.appendChild(document.createTextNode(' · ' + (r.level === 0
                    ? 'encore ' + r.missing + ' caractère' + (r.missing > 1 ? 's' : '') + ' (12 minimum).'
                    : lvl.tip)));
            }
            updateMatch();
        }

        function updateMatch() {
            if (!match) return;
            if (!confirm.value) { match.hidden = true; return; }
            var ok = confirm.value === input.value;
            match.hidden = false;
            match.className = 'pw-match ' + (ok ? 'is-ok' : 'is-ko');
            match.textContent = ok ? '✓ Les deux mots de passe correspondent.' : 'Les deux mots de passe ne correspondent pas encore.';
        }

        input.addEventListener('input', update);
        if (confirm) confirm.addEventListener('input', updateMatch);
        form.querySelectorAll('input[type="email"], input[name="name"]').forEach(function (el) {
            el.addEventListener('input', function () { if (input.value) update(); });
        });
        if (input.value) update();
    }

    function init() {
        document.querySelectorAll('input[name="password"][autocomplete="new-password"]').forEach(attach);
    }

    window.IndeformPasswordStrength = { evaluate: evaluate };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
