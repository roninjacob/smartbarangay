import { Offcanvas } from 'bootstrap';

const sidebar = document.getElementById('app-sidebar');

if (sidebar) {
    // A desktop sidebar stays fixed; explicitly clear mobile backdrops and scroll locks on resize.
    window.matchMedia('(min-width: 992px)').addEventListener('change', (event) => {
        if (event.matches) Offcanvas.getInstance(sidebar)?.hide();
    });

    sidebar.querySelectorAll('[data-app-nav-link]').forEach((link) => {
        link.addEventListener('click', () => {
            Offcanvas.getInstance(sidebar)?.hide();
        });
    });
}
