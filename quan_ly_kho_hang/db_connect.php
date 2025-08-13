<?php
// db_connect.php
$servername = "localhost"; // Hoặc 127.0.0.1
$username_db = "root";     // Username MySQL của bạn (mặc định XAMPP là root)
$password_db = "1234";         // Password MySQL của bạn (mặc định XAMPP là rỗng)
$dbname = "quan_ly_kho";     // Tên CSDL bạn đã tạo

// Tạo kết nối
$conn = new mysqli($servername, $username_db, $password_db, $dbname);

// Kiểm tra kết nối
if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}

// Thiết lập charset UTF-8 để hiển thị tiếng Việt đúng
$conn->set_charset("utf8mb4");
?>