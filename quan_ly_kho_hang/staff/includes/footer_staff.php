<?php // staff/includes/footer_staff.php ?>
            </div>
        </div>
    </div>
    <footer class="py-3 bg-dark text-white text-center mt-auto">
        <div class="container"><small>Bản quyền © <?php echo date("Y"); ?>. Web Quản Lý Kho Hàng - Staff Panel.</small></div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/staff_script.js"></script> <!-- Hoặc dùng chung admin_script.js -->
    <?php
    if (isset($page_scripts_staff) && is_array($page_scripts_staff)) {
        foreach ($page_scripts_staff as $script_url) {
            echo '<script src="' . htmlspecialchars($script_url) . '"></script>' . "\n";
        }
    }
    ?>
</body>
</html>