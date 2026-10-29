// Shared behaviour for every page: popups, the ⋯ actions menu, messages,
// show/hide password, the mobile menu and small form helpers.
(function () {
    // ---- Popups (<dialog>) ----
    // <button data-open-modal="profile-modal"> opens a popup, [data-close-modal] closes it.
    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-open-modal]');
        if (opener) {
            const modal = document.getElementById(opener.dataset.openModal);
            if (modal) modal.showModal();
            return;
        }
        const closer = event.target.closest('[data-close-modal]');
        if (closer) {
            closer.closest('dialog').close();
        }
    });

    // Clicking the dark area around a popup closes it
    document.querySelectorAll('dialog').forEach(function (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target !== dialog) return;
            const box = dialog.getBoundingClientRect();
            const inside = event.clientX >= box.left && event.clientX <= box.right &&
                event.clientY >= box.top && event.clientY <= box.bottom;
            if (!inside) dialog.close();
        });
    });

    // ---- Actions menu (⋯) ----
    // The menu is placed with position: fixed so the table's scroll area can't cut it off.
    let openMenu = null;

    function closeMenu() {
        if (!openMenu) return;
        openMenu.hidden = true;
        openMenu.previousElementSibling.setAttribute('aria-expanded', 'false');
        openMenu = null;
    }

    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-menu-toggle]');
        if (!toggle) {
            closeMenu();
            return;
        }
        const menu = toggle.nextElementSibling;
        const wasOpen = menu === openMenu;
        closeMenu();
        if (wasOpen) return;

        menu.hidden = false;
        const button = toggle.getBoundingClientRect();
        const below = button.bottom + 4;
        const fitsBelow = below + menu.offsetHeight < window.innerHeight;
        menu.style.top = (fitsBelow ? below : button.top - menu.offsetHeight - 4) + 'px';
        menu.style.left = Math.max(8, button.right - menu.offsetWidth) + 'px';
        toggle.setAttribute('aria-expanded', 'true');
        openMenu = menu;
        menu.querySelector('a, button').focus({ preventScroll: true });
    });

    window.addEventListener('scroll', closeMenu, true);
    window.addEventListener('resize', closeMenu);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && openMenu) {
            const toggle = openMenu.previousElementSibling;
            closeMenu();
            toggle.focus();
        }
    });

    // ---- Messages (toasts) disappear after 5 seconds ----
    document.querySelectorAll('[data-toast]').forEach(function (toast) {
        function hide() {
            toast.classList.add('is-hiding');
            setTimeout(function () { toast.remove(); }, 300);
        }
        setTimeout(hide, 5000);
        toast.querySelector('[data-dismiss-toast]').addEventListener('click', hide);
    });

    // ---- Show / hide password ----
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.parentElement.querySelector('input');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.classList.toggle('is-on', show);
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    });

    // ---- Mobile menu ----
    const navToggle = document.querySelector('[data-nav-toggle]');
    if (navToggle) {
        navToggle.addEventListener('click', function () {
            const open = document.getElementById('sidebar').classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', String(open));
        });
    }

    // ---- Forms that apply as soon as a dropdown changes (device filters) ----
    document.querySelectorAll('[data-auto-submit] select').forEach(function (select) {
        select.addEventListener('change', function () { select.form.submit(); });
    });

    // ---- Type to filter a list (Settings "Find a setting...") ----
    document.querySelectorAll('[data-filter-input]').forEach(function (input) {
        const items = document.querySelectorAll(input.dataset.filterInput);
        input.addEventListener('input', function () {
            const query = input.value.trim().toLowerCase();
            items.forEach(function (item) {
                const text = (item.textContent + ' ' + (item.dataset.keywords || '')).toLowerCase();
                item.hidden = query !== '' && !text.includes(query);
            });
        });
    });

    // ---- Print button (Reports) ----
    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () { window.print(); });
    });
})();
