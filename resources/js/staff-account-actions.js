export const initializeStaffAccountActions = (document, window) => {
    let activeMenu = null;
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
        const target = event.target;
        const menu = target?.closest?.('[data-account-actions]');
        if (activeMenu && (menu !== activeMenu || target?.closest?.('[data-dialog-open]'))) {
            closeActiveMenu();
        }
    }, true);

    document.addEventListener('scroll', closeActiveMenu, true);
};
