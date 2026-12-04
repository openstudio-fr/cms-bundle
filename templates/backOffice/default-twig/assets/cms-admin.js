/*
 * The few behaviours of Bootstrap the screens rely on, for the minimal layout of a Symfony host
 * (templates/admin/default/base.html.twig), which loads no framework: a `.modal` opened by a button that names it
 * (`data-bs-toggle="modal"` and `data-bs-target`), closed by a button inside it (`data-bs-dismiss="modal"`), by Escape
 * or by a click on its backdrop. The focus goes into the dialog and back to its button. The back office of Thelia
 * never loads this file: Bootstrap does the same there.
 */
(function () {
    'use strict';

    var opener = null;

    function open(modal, trigger) {
        opener = trigger;
        modal.classList.add('show');
        modal.removeAttribute('aria-hidden');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('role', 'dialog');
        document.body.classList.add('modal-open');

        var first = modal.querySelector('input, select, textarea, button, [href], [tabindex]:not([tabindex="-1"])');
        (first || modal).focus();
    }

    function close(modal) {
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
        modal.removeAttribute('aria-modal');
        modal.removeAttribute('role');
        document.body.classList.remove('modal-open');

        if (opener && document.body.contains(opener)) {
            opener.focus();
        }
        opener = null;
    }

    // A tab bar (`data-bs-toggle="tab"`): one panel of the `.tab-content` shows, the tab that names it is marked active.
    function showTab(tab) {
        var panel = document.querySelector(tab.getAttribute('data-bs-target'));

        if (!panel || !panel.parentElement) {
            return;
        }

        var bar = tab.closest('.nav');

        (bar || document).querySelectorAll('[data-bs-toggle="tab"]').forEach(function (other) {
            other.classList.toggle('active', other === tab);
            other.setAttribute('aria-selected', other === tab ? 'true' : 'false');
        });
        Array.prototype.forEach.call(panel.parentElement.children, function (sibling) {
            if (sibling.classList.contains('tab-pane')) {
                sibling.classList.toggle('active', sibling === panel);
                sibling.classList.toggle('show', sibling === panel);
            }
        });
    }

    document.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-bs-toggle="tab"][data-bs-target]');

        if (tab) {
            event.preventDefault();
            showTab(tab);

            return;
        }

        var trigger = event.target.closest('[data-bs-toggle="modal"][data-bs-target]');

        if (trigger) {
            var modal = document.querySelector(trigger.getAttribute('data-bs-target'));

            if (modal && modal.classList.contains('modal')) {
                event.preventDefault();
                open(modal, trigger);
            }

            return;
        }

        var dismiss = event.target.closest('[data-bs-dismiss="modal"]');

        if (dismiss && dismiss.closest('.modal.show')) {
            event.preventDefault();
            close(dismiss.closest('.modal.show'));

            return;
        }

        // The backdrop is the modal itself, around its dialog.
        if (event.target.classList && event.target.classList.contains('modal') && event.target.classList.contains('show')) {
            close(event.target);
        }
    });

    document.addEventListener('keydown', function (event) {
        if ('Escape' !== event.key) {
            return;
        }

        var shown = document.querySelector('.modal.show');

        if (shown) {
            close(shown);
        }
    });
})();
