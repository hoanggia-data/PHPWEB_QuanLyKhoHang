<?php // manager/includes/footer_manager.php ?>
            </div> <!-- /.container-fluid p-4 -->
        </div> <!-- /#page-content-wrapper-manager -->
    </div> <!-- /#wrapperManager (d-flex) -->

    <footer class="py-3 bg-dark text-white text-center mt-auto">
        <div class="container">
            <small>Bản quyền © <?php echo date("Y"); ?>. Web Quản Lý Kho Hàng - Manager Panel.</small>
        </div>
    </footer>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom Manager JS (nếu có) -->
    <script src="assets/js/manager_script.js"></script> <!-- Điều chỉnh đường dẫn nếu cần -->
    <?php
    if (isset($page_scripts_manager) && is_array($page_scripts_manager)) {
        foreach ($page_scripts_manager as $script_url) {
            echo '<script src="' . htmlspecialchars($script_url) . '"></script>' . "\n";
        }
    }
    ?>
</body>
</html>