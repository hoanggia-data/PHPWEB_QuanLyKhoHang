<?php // footer.php ?>
            </div> <!-- /.container-fluid p-4 -->
        </div> <!-- /#page-content-wrapper -->
    </div> <!-- /#wrapper (d-flex) -->

    <footer class="py-3 bg-dark text-white text-center mt-auto">
        <div class="container">
            <small>Bản quyền © <?php echo date("Y"); ?>. Web Quản Lý Kho Hàng.</small>
        </div>
    </footer>

    <!-- Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>
    <!-- Custom Admin JS -->
    <script src="assets/js/admin_script.js"></script>
    <?php
    // Nơi để thêm các script JS cụ thể cho từng trang nếu cần
    if (isset($page_scripts) && is_array($page_scripts)) {
        foreach ($page_scripts as $script_url) {
            echo '<script src="' . htmlspecialchars($script_url) . '"></script>' . "\n";
        }
    }
    ?>
</body>
</html>