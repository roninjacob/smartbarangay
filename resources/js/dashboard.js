// Sidebar ng dashboard sa desktop at mobile.
import { Offcanvas } from 'bootstrap';

const sidebar = document.getElementById('app-sidebar');

if (sidebar) {
    // Nakapirmi ang sidebar sa desktop; nililinis ang mobile backdrop at scroll lock kapag nag-resize.
    window.matchMedia('(min-width: 992px)').addEventListener('change', (event) => {
        if (event.matches) Offcanvas.getInstance(sidebar)?.hide();
    });

    sidebar.querySelectorAll('[data-app-nav-link]').forEach((link) => {
        link.addEventListener('click', () => {
            Offcanvas.getInstance(sidebar)?.hide();
        });
    });
}
