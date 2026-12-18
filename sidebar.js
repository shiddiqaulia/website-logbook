const mobileNav = matchMedia('(max-width: 760px)');
const navOpener = document.querySelector('#open-nav');
const sidebar = document.querySelector('#logbook-sidebar');
const closeNav = sidebar.querySelector('.sidebar-close');
function showMenu(open) {
    document.body.classList.toggle('nav-open', open);
    navOpener?.setAttribute('aria-expanded', String(open));
    navOpener?.setAttribute('aria-label', open ? 'Tutup sidebar' : 'Buka sidebar');
    if (mobileNav.matches) {
        document.querySelector('.workspace').inert = open;
        (open ? closeNav : navOpener)?.focus();
    }
}
function toggleSidebar() {
    if (mobileNav.matches) {
        showMenu(!document.body.classList.contains('nav-open'));
        return;
    }
    const collapsed = document.body.classList.toggle('sidebar-collapsed');
    navOpener?.setAttribute('aria-expanded', String(!collapsed));
    navOpener?.setAttribute('aria-label', collapsed ? 'Perluas sidebar' : 'Ringkas sidebar');
    try { localStorage.setItem('logbook.sidebar.compact', String(collapsed)); } catch {}
}
navOpener?.addEventListener('click', toggleSidebar);
document.querySelector('.nav-shade')?.addEventListener('click', () => showMenu(false));
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && document.body.classList.contains('nav-open')) showMenu(false);
});
function resetNavigation() {
    document.body.classList.remove('sidebar-collapsed','nav-open');
    document.querySelector('.workspace').inert = false;
    let compact = false;
    try { compact = !mobileNav.matches && localStorage.getItem('logbook.sidebar.compact') === 'true'; } catch {}
    document.body.classList.toggle('sidebar-collapsed', compact);
    navOpener.setAttribute('aria-expanded', String(!mobileNav.matches && !compact));
    navOpener.setAttribute('aria-label', mobileNav.matches ? 'Buka sidebar' : (compact ? 'Perluas sidebar' : 'Ringkas sidebar'));
}
resetNavigation();
mobileNav.addEventListener('change', resetNavigation);
closeNav.addEventListener('click', () => showMenu(false));
sidebar.querySelectorAll('.nav-item').forEach(item => item.title = item.textContent.trim());

document.querySelectorAll('[data-nav-toggle]').forEach((toggle) => {
    const group = toggle.closest('[data-nav-group]');
    const key = 'logbook.sidebar.' + toggle.getAttribute('aria-controls');

    function setExpanded(expanded) {
        group.classList.toggle('expanded', expanded);
        toggle.setAttribute('aria-expanded', String(expanded));
        const chevron = toggle.querySelector('.nav-chevron');
        if (chevron) {
            chevron.className = 'bi ' + (expanded ? 'bi-chevron-down' : 'bi-chevron-right') + ' nav-chevron';
        }
        try {
            localStorage.setItem(key, String(expanded));
        } catch {
            // The toggle still works when browser storage is disabled.
        }
    }

    function restore() {
        try {
            const saved = localStorage.getItem(key);
            if (saved !== null) setExpanded(saved === 'true');
            else if (group.classList.contains('expanded')) setExpanded(true);
        } catch {
            // Keep the server-rendered state.
        }
    }

    restore();
    window.addEventListener('pageshow', event => {
        if (event.persisted) restore();
    });
    toggle.addEventListener('click', () => {
        setExpanded(!group.classList.contains('expanded'));
    });
});
