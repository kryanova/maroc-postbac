<?php
require __DIR__ . "/../includes/bootstrap.php";
if (!empty($_SESSION["admin"])) {
    redirect("admin/index.php");
}
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("admin_login", 5, 900)) {
        $error = "Trop de tentatives.";
    } else {
        $q = db()->prepare("SELECT * FROM admins WHERE email=?");
        $q->execute([strtolower(trim($_POST["email"] ?? ""))]);
        $admin = $q->fetch();
        if (
            $admin &&
            password_verify(
                (string) ($_POST["password"] ?? ""),
                $admin["password_hash"],
            )
        ) {
            session_regenerate_id(true);
            $_SESSION["admin"] = [
                "id" => (int) $admin["id"],
                "name" => $admin["full_name"],
            ];
            redirect("admin/index.php");
        }
        $error = "Identifiants incorrects.";
    }
}
$pageTitle = "Administration";
require __DIR__ . "/../includes/header.php";
?><section class="form-section"><div class="form-card"><span class="eyebrow">Espace sécurisé</span><h1>Administration</h1><?php if (
    $error
): ?><div class="alert alert-danger"><?= e(
    $error,
) ?></div><?php endif; ?><form method="post" class="stack-form"><?= csrf_field() ?><label>E-mail<input type="email" name="email" required></label><label>Mot de passe<input type="password" name="password" required></label><button class="btn btn-primary">Se connecter</button></form></div></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
