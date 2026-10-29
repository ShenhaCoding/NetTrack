// Devices page: search while typing, and the View / Delete popups.
(function () {
    // ---- Search while typing ----
    // Waits until you stop typing for a moment, then reloads the list with the results.
    const search = document.querySelector('[data-live-search]');
    if (search) {
        let timer;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                remember('nt-refocus-search', '1');
                search.form.submit();
            }, 400);
        });

        // Put the cursor back in the search box after the page reloads
        if (recall('nt-refocus-search')) {
            remember('nt-refocus-search', null);
            search.focus();
            search.setSelectionRange(search.value.length, search.value.length);
        }
    }

    // ---- View and Delete popups ----
    const viewModal = document.getElementById('view-modal');
    const deleteModal = document.getElementById('delete-modal');

    document.addEventListener('click', function (event) {
        const row = event.target.closest('tr[data-device]');
        if (!row) return;
        const device = JSON.parse(row.dataset.device);

        if (event.target.closest('[data-delete-device]')) {
            show(deleteModal, device);
        } else if (event.target.closest('[data-view-device]') || !event.target.closest('.col-actions')) {
            // "View" in the menu, or a click anywhere else on the row
            show(viewModal, device);
        }
    });

    // Fill every [data-field="..."] in the popup with the device's details, then open it.
    function show(modal, device) {
        modal.querySelectorAll('[data-field]').forEach(function (el) {
            const value = device[el.dataset.field];
            if (el.tagName === 'INPUT') {
                el.value = value;
            } else if (el.tagName === 'A') {
                el.href = value;
            } else if (el.dataset.field === 'status') {
                el.className = 'badge badge-' + value;
                el.textContent = value.charAt(0).toUpperCase() + value.slice(1);
            } else {
                el.textContent = value === '' || value === null ? '—' : value;
            }
        });
        modal.showModal();
    }

    // sessionStorage can be blocked (private windows), so never let it break the page.
    function remember(key, value) {
        try {
            if (value === null) sessionStorage.removeItem(key);
            else sessionStorage.setItem(key, value);
        } catch (e) { /* ignore */ }
    }

    function recall(key) {
        try { return sessionStorage.getItem(key); } catch (e) { return null; }
    }
})();
