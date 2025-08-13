// admin_script.js
document.addEventListener('DOMContentLoaded', event => {
    // Toggle the side navigation
    const sidebarToggle = document.body.querySelector('#sidebarToggle');
    if (sidebarToggle) {
        // Uncomment Below to persist sidebar toggle between refreshes
        // if (localStorage.getItem('sb|sidebar-toggle') === 'true') {
        //     document.body.classList.toggle('sb-sidenav-toggled'); // Bootstrap 5 uses class on body for some themes
        // }
        sidebarToggle.addEventListener('click', event => {
            event.preventDefault();
            document.getElementById('wrapper').classList.toggle('toggled');

            // Save toggle state to localStorage if needed
            // if (document.body.classList.contains('sb-sidenav-toggled')) {
            //     localStorage.setItem('sb|sidebar-toggle', 'true');
            // } else {
            //     localStorage.setItem('sb|sidebar-toggle', 'false');
            // }
        });
    }

    // Initialize Bootstrap tooltips (if you use them)
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
});