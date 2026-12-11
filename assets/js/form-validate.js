/**
 * Inline form validation.
 * Add data-fv to a <form>, then data-fv="rule rule ..." on each field.
 * Rules: required, name, email, phone, password, match:#otherFieldId
 * Optional: data-fv-min="12" (password length). Server-side checks still apply.
 */
(function () {
    if (window.__fvLoaded) { return; }
    window.__fvLoaded = true;

    var css = '.fv-error{color:#B4423A;font-size:12px;margin-top:5px;line-height:1.35}' +
              'input.fv-invalid,select.fv-invalid,textarea.fv-invalid{border-color:#B4423A!important;box-shadow:0 0 0 3px rgba(180,66,58,.12)!important}';
    var style = document.createElement('style');
    style.textContent = css;
    document.head.appendChild(style);

    var COMMON = ['password', 'password1', 'passw0rd', 'qwerty', 'qwerty123', 'iloveyou', 'welcome', 'welcome1',
                  'admin', 'admin123', 'letmein', 'abc123', 'abcd1234', 'lemery', 'lemery123', 'incident', 'incident123',
                  'changeme', '12345678', '123456789', '1234567890'];

    function checkRule(rule, field, form) {
        var v = field.value;
        var name = rule.split(':')[0];
        switch (name) {
            case 'required':
                return v.trim() === '' ? 'This field is required.' : '';
            case 'name':
                if (v.trim() === '') { return ''; }
                return /^[\p{L}\p{M}]+\.?(?:[ '-][\p{L}\p{M}]+\.?)*$/u.test(v.trim())
                    ? '' : 'Use letters, spaces, periods, apostrophes, and hyphens only.';
            case 'email':
                if (v.trim() === '') { return ''; }
                return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? '' : 'Enter a valid email address.';
            case 'phone':
                if (v.trim() === '') { return ''; }
                return /^(09\d{9}|\+639\d{9})$/.test(v.replace(/[\s()-]/g, ''))
                    ? '' : 'Enter a valid mobile number (09XXXXXXXXX or +639XXXXXXXXX).';
            case 'password':
                if (v === '') { return ''; }
                var min = parseInt(field.getAttribute('data-fv-min') || '10', 10);
                if (v.length < min) { return 'Use at least ' + min + ' characters.'; }
                if (!/[a-z]/.test(v) || !/[A-Z]/.test(v)) { return 'Include an uppercase and a lowercase letter.'; }
                if (!/[0-9]/.test(v)) { return 'Include at least one number.'; }
                var stripped = v.toLowerCase().replace(/[0-9!@#$%^&*._-]+$/, '');
                if (COMMON.indexOf(v.toLowerCase()) !== -1 || COMMON.indexOf(stripped) !== -1) {
                    return 'That password is too common.';
                }
                return '';
            case 'match':
                var other = form.querySelector(rule.slice(rule.indexOf(':') + 1));
                if (!other || v === '') { return ''; }
                return v === other.value ? '' : 'Passwords do not match.';
        }
        return '';
    }

    function errorBox(field) {
        var id = (field.id || field.name) + '-fv-error';
        var box = document.getElementById(id);
        if (!box) {
            box = document.createElement('div');
            box.className = 'fv-error';
            box.id = id;
            box.setAttribute('role', 'alert');
            var anchor = field.parentNode;
            if (!/rp-pw|input-group/.test(anchor.className)) { anchor = field; }
            anchor.parentNode.insertBefore(box, anchor.nextSibling);
        }
        return box;
    }

    function validateField(field, form) {
        var rules = (field.getAttribute('data-fv') || '').split(/\s+/).filter(Boolean);
        var message = '';
        for (var i = 0; i < rules.length && !message; i++) {
            message = checkRule(rules[i], field, form);
        }
        var box = errorBox(field);
        box.textContent = message;
        field.classList.toggle('fv-invalid', message !== '');
        field.setAttribute('aria-invalid', message !== '' ? 'true' : 'false');
        field.setAttribute('aria-describedby', box.id);
        return message === '';
    }

    function setup(form) {
        var fields = form.querySelectorAll('[data-fv]');
        form.setAttribute('novalidate', 'novalidate');

        Array.prototype.forEach.call(fields, function (field) {
            field.addEventListener('blur', function () { validateField(field, form); });
            field.addEventListener('input', function () {
                if (field.classList.contains('fv-invalid')) { validateField(field, form); }
                // Re-check a dependent confirm field when the first one changes.
                Array.prototype.forEach.call(fields, function (other) {
                    if (other !== field && other.value !== '' && /(^|\s)match:/.test(other.getAttribute('data-fv'))) {
                        validateField(other, form);
                    }
                });
            });
        });

        form.addEventListener('submit', function (event) {
            var firstBad = null;
            Array.prototype.forEach.call(fields, function (field) {
                if (!validateField(field, form) && !firstBad) { firstBad = field; }
            });
            if (firstBad) {
                event.preventDefault();
                firstBad.focus();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-fv-form]'), setup);
    });
})();
