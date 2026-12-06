window.addEventListener('DOMContentLoaded', () => {
    // Toggle the side navigation
    const sidebarToggle = document.body.querySelector('#sidebarToggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', event => {
            event.preventDefault();
            document.body.classList.toggle('sb-sidenav-toggled');
            localStorage.setItem('sb|sidebar-toggle', document.body.classList.contains('sb-sidenav-toggled'));
        });
    }

    // Mantener visible el módulo activo dentro del menú lateral
    const activeLink = document.querySelector('#sidenavAccordion .nav-link.active');
    if (activeLink) {
        activeLink.scrollIntoView({ block: 'nearest', behavior: 'auto' });
    }
});
