// The ⋯ actions menu in table rows:
//
//   <button data-menu-toggle aria-expanded="false">⋯</button>
//   <div class="menu" role="menu" hidden> ...buttons and links... </div>
//
// The menu is placed with position: fixed so the table's scroll area can't cut it off.

let openMenu = null;
let started = false;

// Close the open menu, e.g. before the table is drawn again.
export function closeMenu() {
    if (!openMenu) return;
    openMenu.hidden = true;
    openMenu.previousElementSibling.setAttribute('aria-expanded', 'false');
    openMenu = null;
}

export function startMenus() {
    if (started) return;
    started = true;

    document.addEventListener('click', (event) => {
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
        menu.style.top = `${fitsBelow ? below : button.top - menu.offsetHeight - 4}px`;
        menu.style.left = `${Math.max(8, button.right - menu.offsetWidth)}px`;
        toggle.setAttribute('aria-expanded', 'true');
        openMenu = menu;
        menu.querySelector('a, button').focus({ preventScroll: true });
    });

    window.addEventListener('scroll', closeMenu, true);
    window.addEventListener('resize', closeMenu);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && openMenu) {
            const toggle = openMenu.previousElementSibling;
            closeMenu();
            toggle.focus();
        }
    });
}
