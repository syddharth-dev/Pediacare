'use strict';

// Spec 003 §3.3: remember a hidden sidebar. This runs in <head> so the page never flashes open.
const SIDEBAR_KEY = 'pediacare.sidebar';
function readSidebarPreference() {
    try {
        return window.localStorage.getItem(SIDEBAR_KEY);
    } catch {
        return null;
    }
}
if (readSidebarPreference() === 'collapsed') {
    document.documentElement.classList.add('sidebar-collapsed');
}

document.addEventListener('DOMContentLoaded', () => {
    const navigationMenu = document.querySelector('.navigation-menu');
    const compactNavigation = window.matchMedia('(max-width: 700px)');
    const toggle = document.querySelector('.sidebar-toggle');

    function updateNavigationLayout() {
        if (navigationMenu) {
            navigationMenu.open = !compactNavigation.matches;
        }
    }

    function showToggleState() {
        const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
        const label = collapsed ? 'Show sidebar' : 'Hide sidebar';
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
    }

    updateNavigationLayout();
    compactNavigation.addEventListener('change', updateNavigationLayout);

    if (toggle) {
        toggle.hidden = false;
        showToggleState();
        toggle.addEventListener('click', () => {
            const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
            try {
                window.localStorage.setItem(SIDEBAR_KEY, collapsed ? 'collapsed' : 'open');
            } catch {
                // Private browsing can block storage; the toggle still works for this page.
            }
            showToggleState();
        });
    }
});
