// manager/assets/js/manager_script.js
document.addEventListener('DOMContentLoaded', event => {
    const sidebarToggleManager = document.body.querySelector('#sidebarToggleManager');
    if (sidebarToggleManager) {
        sidebarToggleManager.addEventListener('click', event => {
            event.preventDefault();
            document.getElementById('wrapperManager').classList.toggle('toggled');
        });
    }
    // ... (khởi tạo tooltips nếu dùng)
});