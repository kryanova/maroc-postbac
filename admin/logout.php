<?php
require __DIR__ . "/../includes/bootstrap.php";
require_admin();
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit();
}
verify_csrf();
unset($_SESSION["admin"]);
session_regenerate_id(true);
redirect("admin/login.php");
