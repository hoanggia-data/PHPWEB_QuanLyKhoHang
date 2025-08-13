// staff/assets/js/staff_script.js
document.addEventListener('DOMContentLoaded', event => {
    const sidebarToggleStaff = document.body.querySelector('#sidebarToggleStaff');
    if (sidebarToggleStaff) {
        sidebarToggleStaff.addEventListener('click', event => {
            event.preventDefault();
            document.getElementById('wrapperStaff').classList.toggle('toggled');
        });
    }
});