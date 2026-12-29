<?php
require __DIR__ . "/includes/bootstrap.php";
$sent = false;
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("contact", 4, 3600)) {
        $sent = "rate";
    } else {
        $name = trim($_POST["name"] ?? "");
        $email = filter_var(trim($_POST["email"] ?? ""), FILTER_VALIDATE_EMAIL);
        $message = trim($_POST["message"] ?? "");
        if (!$email || mb_strlen($name) < 2 || mb_strlen($message) < 10) {
            $error =
                "Vérifiez les champs. Le message doit contenir au moins 10 caractères.";
        } else {
            db()
                ->prepare(
                    "INSERT INTO contact_messages(full_name,email,message) VALUES(?,?,?)",
                )
                ->execute([$name, $email, $message]);
            $sent = true;
        }
    }
}
$pageTitle = tr("footer.contact");
require __DIR__ . "/includes/header.php";
?><section class="form-section"><div class="form-card"><span class="eyebrow"><?= e(tr("footer.contact")) ?></span><h1><?= e(tr("contact.title")) ?></h1><p class="muted"><?= e(tr("contact.intro")) ?></p><?php if (
    $sent === true
): ?><div class="alert alert-success"><?= e(tr("contact.sent")) ?></div><?php elseif (
    $sent === "rate"
): ?><div class="alert alert-warning"><?= e(tr("contact.rate")) ?></div><?php else:if (
        $error
    ): ?><div class="alert alert-danger"><?= e(
    $error,
) ?></div><?php endif; ?><form method="post" class="stack-form"><?= csrf_field() ?><label><?= e(tr("contact.name")) ?><input name="name" required></label><label><?= e(tr("auth.email")) ?><input type="email" name="email" required></label><label><?= e(tr("contact.message")) ?><textarea name="message" rows="5" required minlength="10"></textarea></label><button class="btn btn-primary"><?= e(tr("contact.send")) ?></button></form><?php endif; ?></div></section><?php require __DIR__ .
    "/includes/footer.php"; ?>
