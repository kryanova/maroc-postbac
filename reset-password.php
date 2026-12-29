<?php
require __DIR__ . "/includes/bootstrap.php";

$token = (string) ($_GET["token"] ?? ($_POST["token"] ?? ""));
$user = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $query = db()->prepare(
        "SELECT id FROM users WHERE reset_token_hash=? AND reset_expires_at>NOW()",
    );
    $query->execute([hash("sha256", $token)]);
    $user = $query->fetch();
}

$done = false;
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $password = (string) ($_POST["password"] ?? "");
    if (!$user) {
        $error = tr("auth.reset_invalid");
    } elseif (strlen($password) < 10 || strlen($password) > 72) {
        $error = tr("auth.reset_length");
    } else {
        $update = db()->prepare(
            "UPDATE users SET password_hash=?,reset_token_hash=NULL,reset_expires_at=NULL,session_version=session_version+1 WHERE id=? AND reset_token_hash=? AND reset_expires_at>NOW()",
        );
        $update->execute([
            password_hash($password, PASSWORD_DEFAULT),
            $user["id"],
            hash("sha256", $token),
        ]);
        if ($update->rowCount() === 1) {
            $done = true;
        } else {
            $error = tr("auth.reset_invalid");
        }
    }
}

$pageTitle = tr("auth.reset_title");
require __DIR__ . "/includes/header.php";
?>
<section class="form-section"><div class="form-card"><h1><?= e(tr("auth.reset_title")) ?></h1><?php if (
    $done
): ?><div class="alert alert-success"><?= e(tr("auth.reset_done")) ?></div><a class="btn btn-primary" href="<?= e(
    APP_URL,
) ?>/login.php"><?= e(tr("auth.reset_login")) ?></a><?php elseif ($user):
    if ($error): ?><div class="alert alert-danger"><?= e(
    $error,
) ?></div><?php endif; ?><form method="post" class="stack-form"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e(
    $token,
) ?>"><label><?= e(tr("auth.password")) ?><input type="password" name="password" minlength="10" maxlength="72" required></label><button class="btn btn-primary"><?= e(tr("dashboard.save")) ?></button></form><?php
else:
     ?><p><?= e(tr("auth.reset_invalid")) ?> <a href="<?= e(
    APP_URL,
) ?>/forgot-password.php"><?= e(tr("auth.reset_request")) ?></a>.</p><?php
endif; ?></div></section>
<?php require __DIR__ . "/includes/footer.php"; ?>
