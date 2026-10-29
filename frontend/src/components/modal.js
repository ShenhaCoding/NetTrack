// Popups (<dialog>).
// <button data-open-modal="profile-modal"> opens a popup, [data-close-modal] closes it,
// and clicking the dark area around a popup closes it too.

let started = false;

export function startModals() {
    if (started) return;
    started = true;

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-open-modal]');
        if (opener) {
            document.getElementById(opener.dataset.openModal)?.showModal();
            return;
        }

        const closer = event.target.closest('[data-close-modal]');
        if (closer) {
            closer.closest('dialog').close();
            return;
        }

        // A click on the <dialog> itself (not on what's inside it) outside its box = the backdrop
        const dialog = event.target;
        if (dialog instanceof HTMLDialogElement && dialog.open) {
            const box = dialog.getBoundingClientRect();
            const inside = event.clientX >= box.left && event.clientX <= box.right
                && event.clientY >= box.top && event.clientY <= box.bottom;
            if (!inside) dialog.close();
        }
    });
}
