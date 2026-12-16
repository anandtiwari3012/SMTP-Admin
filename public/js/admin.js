(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        const copyButton = event.target.closest('[data-copy]');
        if (copyButton) {
            event.preventDefault();
            const text = copyButton.getAttribute('data-copy');
            const done = function () {
                const original = copyButton.innerHTML;
                copyButton.innerHTML = '<i class="bi bi-check2"></i>';
                setTimeout(function () { copyButton.innerHTML = original; }, 1500);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                const input = document.createElement('textarea');
                input.value = text;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                document.execCommand('copy');
                document.body.removeChild(input);
                done();
            }
        }

        const toggle = event.target.closest('[data-toggle-target]');
        if (toggle) {
            event.preventDefault();
            const target = document.querySelector(toggle.getAttribute('data-toggle-target'));
            if (target) {
                target.hidden = !target.hidden;
            }
        }
    });

    document.addEventListener('submit', function (event) {
        const form = event.target;
        const message = form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    });

    const selectAll = document.querySelector('[data-select-all]');
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('input[name="activation_ids[]"]').forEach(function (checkbox) {
                checkbox.checked = selectAll.checked;
            });
        });
    }

    const sidebar = document.getElementById('lvSidebar');
    const backdrop = document.getElementById('lvBackdrop');
    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            sidebar.classList.toggle('show');
            if (backdrop) {
                backdrop.hidden = !sidebar.classList.contains('show');
            }
        });
    });
    if (backdrop) {
        backdrop.addEventListener('click', function () {
            sidebar.classList.remove('show');
            backdrop.hidden = true;
        });
    }
})();
