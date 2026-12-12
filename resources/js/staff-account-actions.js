export const initializeStaffAccountActions = (document, window) => {
    let activeMenu = null;
    const revealTemporaryPassword = async (button) => {
        const field = button.closest('[data-temporary-password-field]');
        const value = field?.querySelector('[data-temporary-password-value]');
        const status = field?.querySelector('[data-temporary-password-status]');
        if (!field || !value) return;

        if (field.dataset.temporaryPasswordLoaded === 'true') {
            const showing = value.type === 'text';
            value.type = showing ? 'password' : 'text';
            button.textContent = showing ? 'Show' : 'Hide';
            return;
        }

        button.disabled = true;
        button.textContent = 'Loading...';

        try {
            const response = await fetch(field.dataset.temporaryPasswordUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (! response.ok) throw new Error('Temporary password unavailable.');

            const payload = await response.json();
            if (! payload.available || typeof payload.password !== 'string' || payload.password === '') {
                value.type = 'text';
                value.value = 'Not available';
                status.textContent = 'No recoverable temporary password is stored.';
                button.remove();
                return;
            }

            value.value = payload.password;
            value.type = 'text';
            field.dataset.temporaryPasswordLoaded = 'true';
            button.disabled = false;
            button.textContent = 'Hide';
            status.textContent = 'Reveal only when needed. The password is cleared after it is changed.';
        } catch {
            value.type = 'text';
            value.value = 'Not available';
            status.textContent = 'Temporary password unavailable.';
            button.remove();
        }
    };
    const closeActiveMenu = () => {
        if (!activeMenu) return;

        const menu = activeMenu;
        activeMenu = null;
        menu.open = false;
        menu.querySelector(':scope > div')?.removeAttribute('style');
    };

    document.addEventListener('toggle', (event) => {
        const menu = event.target?.closest?.('[data-account-actions]');
        if (!menu) return;

        const panel = menu.querySelector(':scope > div');
        const trigger = menu.querySelector('summary');
        if (! panel || ! trigger || ! menu.open) {
            panel?.removeAttribute('style');
            if (activeMenu === menu) activeMenu = null;
            return;
        }

        if (activeMenu && activeMenu !== menu) closeActiveMenu();
        activeMenu = menu;

        const triggerRect = trigger.getBoundingClientRect();
        const panelHeight = panel.offsetHeight;
        const top = triggerRect.bottom + 4 + panelHeight > window.innerHeight
            ? Math.max(8, triggerRect.top - panelHeight - 4)
            : triggerRect.bottom + 4;
        panel.style.position = 'fixed';
        panel.style.top = `${top}px`;
        panel.style.right = `${Math.max(8, window.innerWidth - triggerRect.right)}px`;
        panel.style.marginTop = '0';
    }, true);

    document.addEventListener('click', (event) => {
        const temporaryPasswordButton = event.target?.closest?.('[data-temporary-password-toggle]');
        if (temporaryPasswordButton) {
            void revealTemporaryPassword(temporaryPasswordButton);
            return;
        }

        const target = event.target;
        const menu = target?.closest?.('[data-account-actions]');
        if (activeMenu && (menu !== activeMenu || target?.closest?.('[data-dialog-open]'))) {
            closeActiveMenu();
        }
    }, true);

    document.addEventListener('scroll', closeActiveMenu, true);
};
