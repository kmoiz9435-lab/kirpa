(function () {
    'use strict';

    const DESKTOP_BREAKPOINT = 1024;
    const SIDEBAR_STORAGE_KEY = 'bms_sidebar_collapsed';

    const appShell = document.getElementById('appShell');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarCloseBtn = document.getElementById('sidebarCloseBtn');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    const toastRegion = document.getElementById('toastRegion');
    const searchForm = document.getElementById('topbarSearchForm');
    const searchInput = document.getElementById('topbarSearchInput');

    if (!appShell) {
        return;
    }

    const isDesktop = () => window.innerWidth >= DESKTOP_BREAKPOINT;

    /* ----------------------------------------------------------------------
       Toast Helper
       ---------------------------------------------------------------------- */
    function showToast(message) {
        if (!toastRegion) {
            return;
        }

        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.setAttribute('role', 'status');

        const text = document.createElement('span');
        text.textContent = message;

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'toast-close';
        closeBtn.setAttribute('aria-label', 'Dismiss notice');
        closeBtn.innerHTML = '&times;';

        const dismiss = () => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        };

        closeBtn.addEventListener('click', dismiss);

        toast.appendChild(text);
        toast.appendChild(closeBtn);
        toastRegion.appendChild(toast);

        while (toastRegion.children.length > 3) {
            toastRegion.removeChild(toastRegion.firstElementChild);
        }

        window.setTimeout(dismiss, 3200);
    }

    /* ----------------------------------------------------------------------
       Sidebar Responsive & Collapse Controls
       ---------------------------------------------------------------------- */
    function syncToggleAria() {
        if (!sidebarToggle) {
            return;
        }

        const expanded = isDesktop()
            ? !appShell.classList.contains('is-collapsed')
            : appShell.classList.contains('is-mobile-open');

        sidebarToggle.setAttribute('aria-expanded', String(expanded));
    }

    function openMobileDrawer() {
        appShell.classList.add('is-mobile-open');
        document.body.classList.add('drawer-open');
        syncToggleAria();
    }

    function closeMobileDrawer() {
        appShell.classList.remove('is-mobile-open');
        document.body.classList.remove('drawer-open');
        syncToggleAria();
    }

    function restoreSidebarPreference() {
        try {
            if (window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'true') {
                appShell.classList.add('is-collapsed');
            }
        } catch (err) {
            // Ignore storage errors in restricted browsing modes.
        }
        syncToggleAria();
    }

    function handleSidebarToggle() {
        if (isDesktop()) {
            const collapsed = appShell.classList.toggle('is-collapsed');
            try {
                window.localStorage.setItem(SIDEBAR_STORAGE_KEY, String(collapsed));
            } catch (err) {
                // Ignore storage errors.
            }
            syncToggleAria();
            return;
        }

        if (appShell.classList.contains('is-mobile-open')) {
            closeMobileDrawer();
        } else {
            openMobileDrawer();
        }
    }

    restoreSidebarPreference();

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', handleSidebarToggle);
    }

    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener('click', closeMobileDrawer);
    }

    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener('click', closeMobileDrawer);
    }

    window.addEventListener('resize', () => {
        if (isDesktop() && appShell.classList.contains('is-mobile-open')) {
            closeMobileDrawer();
        } else {
            syncToggleAria();
        }
    });

    /* ----------------------------------------------------------------------
       Topbar Dropdown Menus
       ---------------------------------------------------------------------- */
    const dropdownContainers = Array.from(document.querySelectorAll('[data-dropdown]'));

    function closeAllDropdowns(exceptContainer = null) {
        dropdownContainers.forEach((container) => {
            if (container === exceptContainer) {
                return;
            }
            const trigger = container.querySelector('.dropdown-trigger');
            const menu = container.querySelector('.dropdown-menu');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
            if (menu) {
                menu.hidden = true;
            }
        });
    }

    dropdownContainers.forEach((container) => {
        const trigger = container.querySelector('.dropdown-trigger');
        const menu = container.querySelector('.dropdown-menu');

        if (!trigger || !menu) {
            return;
        }

        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            const willOpen = menu.hidden;
            closeAllDropdowns(container);
            menu.hidden = !willOpen;
            trigger.setAttribute('aria-expanded', String(willOpen));
        });
    });

    document.addEventListener('click', (event) => {
        const clickedInside = dropdownContainers.some((container) => container.contains(event.target));
        if (!clickedInside) {
            closeAllDropdowns();
        }
    });

    /* ----------------------------------------------------------------------
       Placeholder Navigation Feedback
       ---------------------------------------------------------------------- */
    const placeholderLinks = document.querySelectorAll('[data-nav-placeholder]');

    placeholderLinks.forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const label = link.getAttribute('data-nav-placeholder') || 'This module';
            closeAllDropdowns();
            if (!isDesktop()) {
                closeMobileDrawer();
            }
            showToast(`${label} is a placeholder and will be built in an upcoming step.`);
        });
    });

    /* ----------------------------------------------------------------------
       Quick Search Shortcut & Placeholder Submit
       ---------------------------------------------------------------------- */
    if (searchForm && searchInput) {
        searchForm.addEventListener('submit', (event) => {
            event.preventDefault();
            const query = searchInput.value.trim();
            if (query) {
                showToast(`Global search ("${query}") will be connected once modules are implemented.`);
            } else {
                showToast('Global search is a placeholder in the base layout.');
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAllDropdowns();
            if (!isDesktop() && appShell.classList.contains('is-mobile-open')) {
                closeMobileDrawer();
            }
            return;
        }

        if (event.key === '/' && searchInput) {
            const target = event.target;
            const isTypingField = target && (
                target.tagName === 'INPUT' ||
                target.tagName === 'TEXTAREA' ||
                target.tagName === 'SELECT' ||
                target.isContentEditable
            );

            if (!isTypingField) {
                event.preventDefault();
                searchInput.focus();
            }
        }
    });

    window.TradeAxisUI = {
        showToast,
    };

    /* Surface urgent due-payment reminder toast once per new urgent state */
    const notifToggle = document.getElementById('notificationsToggle');
    if (notifToggle) {
        const urgentKey = notifToggle.getAttribute('data-urgent-key') || '';
        const urgentMessage = notifToggle.getAttribute('data-urgent-message') || '';
        if (urgentKey && urgentMessage) {
            try {
                const seen = window.sessionStorage.getItem('bms_last_due_toast');
                if (seen !== urgentKey) {
                    window.sessionStorage.setItem('bms_last_due_toast', urgentKey);
                    showToast(urgentMessage);
                }
            } catch (err) {
                showToast(urgentMessage);
            }
        }
    }
})();
