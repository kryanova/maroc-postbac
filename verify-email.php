<?php
require __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/mailer.php";

if (isset($_GET["action"])) {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    $respond = static function (int $status, array $body): void {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit();
    };
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        $respond(405, ["message" => "Méthode non autorisée."]);
    }
    $expected = (string) ($_SESSION["_csrf"] ?? "");
    $provided = (string) ($_POST["_csrf"] ?? "");
    if ($expected === "" || !hash_equals($expected, $provided)) {
        $respond(403, [
            "message" => "Votre session a expiré. Rechargez la page.",
        ]);
    }
    $userId = (int) ($_SESSION["pending_verification_user_id"] ?? 0);
    if (!$userId) {
        $respond(401, [
            "message" =>
                "Connectez-vous pour reprendre la vérification de votre adresse.",
        ]);
    }

    $action = (string) $_GET["action"];
    if ($action === "verify") {
        if (!rate_limit("email_verify_code", 10, 900)) {
            $respond(429, [
                "message" =>
                    "Trop de tentatives. Réessayez plus tard ou demandez un nouveau code.",
            ]);
        }
        $code = (string) ($_POST["code"] ?? "");
        if (!preg_match('/^[0-9]{6}$/D', $code)) {
            $respond(422, [
                "message" => "Saisissez le code à 6 chiffres reçu par e-mail.",
            ]);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare(
                "SELECT v.code_hash,v.expires_at,v.attempts,u.email,u.full_name,u.is_verified FROM email_verifications v JOIN users u ON u.id=v.user_id WHERE v.user_id=? FOR UPDATE",
            );
            $query->execute([$userId]);
            $verification = $query->fetch();
            if (!$verification || $verification["is_verified"]) {
                $pdo->rollBack();
                unset($_SESSION["pending_verification_user_id"]);
                $respond(410, [
                    "message" =>
                        "Ce code n’est plus valide. Connectez-vous pour continuer.",
                ]);
            }
            if (strtotime($verification["expires_at"] . " UTC") <= time()) {
                $pdo->commit();
                $respond(410, [
                    "message" => "Ce code a expiré. Demandez un nouveau code.",
                ]);
            }
            if ((int) $verification["attempts"] >= 5) {
                $pdo->commit();
                $respond(429, [
                    "message" =>
                        "Ce code est bloqué après trop de tentatives. Demandez un nouveau code.",
                ]);
            }
            if (!password_verify($code, $verification["code_hash"])) {
                $pdo->prepare(
                    "UPDATE email_verifications SET attempts=attempts+1 WHERE user_id=?",
                )->execute([$userId]);
                $pdo->commit();
                $remaining = 4 - (int) $verification["attempts"];
                if ($remaining <= 0) {
                    $respond(429, [
                        "message" =>
                            "Ce code est bloqué après trop de tentatives. Demandez un nouveau code.",
                    ]);
                }
                $respond(422, [
                    "message" =>
                        "Le code saisi est incorrect. Il vous reste " .
                        $remaining .
                        " tentative(s).",
                ]);
            }

            $pdo->prepare(
                "UPDATE users SET is_verified=1,is_active=1,verification_token_hash=NULL WHERE id=?",
            )->execute([$userId]);
            $pdo->prepare(
                "DELETE FROM email_verifications WHERE user_id=?",
            )->execute([$userId]);
            $welcome = json_encode(
                mpb_welcome_email($verification["full_name"]),
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );
            $pdo->prepare(
                "INSERT INTO notification_queue(user_id,channel,recipient,payload,status,available_at) VALUES(?,'email',?,?,'pending',NOW())",
            )->execute([$userId, $verification["email"], $welcome]);
            $pdo->commit();
            unset($_SESSION["pending_verification_user_id"]);
            flash(
                "success",
                "Adresse confirmée. Votre compte est activé. Vous pouvez vous connecter.",
            );
            $respond(200, [
                "message" =>
                    "Adresse confirmée. Votre compte est activé. Redirection vers la connexion…",
                "redirect" => "login.php",
            ]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    if ($action === "resend") {
        if (!rate_limit("email_verify_resend", 5, 3600)) {
            $respond(429, [
                "message" => "Trop de demandes. Réessayez plus tard.",
            ]);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare(
                "SELECT v.resend_count,v.resend_window_started_at,v.sent_at,u.email,u.full_name,u.is_verified FROM email_verifications v JOIN users u ON u.id=v.user_id WHERE v.user_id=? FOR UPDATE",
            );
            $query->execute([$userId]);
            $verification = $query->fetch();
            if (!$verification || $verification["is_verified"]) {
                $pdo->rollBack();
                unset($_SESSION["pending_verification_user_id"]);
                $respond(410, [
                    "message" =>
                        "Cette vérification n’est plus nécessaire. Connectez-vous pour continuer.",
                ]);
            }
            $wait =
                60 - (time() - strtotime($verification["sent_at"] . " UTC"));
            if ($wait > 0) {
                $pdo->rollBack();
                $respond(429, [
                    "message" =>
                        "Veuillez patienter avant de demander un autre code.",
                    "retryAfter" => $wait,
                ]);
            }
            $windowExpired =
                !$verification["resend_window_started_at"] ||
                strtotime($verification["resend_window_started_at"] . " UTC") <=
                    time() - 3600;
            $resendCount = $windowExpired
                ? 0
                : (int) $verification["resend_count"];
            if ($resendCount >= 5) {
                $pdo->rollBack();
                $respond(429, [
                    "message" =>
                        "La limite de renvois est atteinte. Réessayez dans une heure.",
                ]);
            }

            $code = str_pad(
                (string) random_int(0, 999999),
                6,
                "0",
                STR_PAD_LEFT,
            );
            $pdo->prepare(
                "UPDATE email_verifications SET code_hash=?,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),attempts=0,sent_at=UTC_TIMESTAMP(),resend_count=?,resend_window_started_at=? WHERE user_id=?",
            )->execute([
                password_hash($code, PASSWORD_DEFAULT),
                $resendCount + 1,
                $windowExpired
                    ? gmdate("Y-m-d H:i:s")
                    : $verification["resend_window_started_at"],
                $userId,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        try {
            $html =
                "<p>Bonjour <strong>" .
                e($verification["full_name"]) .
                "</strong>,</p>" .
                "<p>Votre nouveau code de vérification Maroc Post-Bac est :</p>" .
                '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#102b55">' .
                e($code) .
                "</p>" .
                "<p>Ce code expire dans 10 minutes. Ne le partagez avec personne.</p>";
            mpb_send_email(
                $verification["email"],
                "Votre code de vérification – Maroc Post-Bac",
                mpb_branded_email(
                    "Vérification de votre adresse",
                    "Vérifiez votre email",
                    $html,
                    "Ouvrir Maroc Post-Bac",
                    APP_URL . "/verify-email.php",
                ),
            );
        } catch (Throwable $exception) {
            $pdo->prepare(
                "UPDATE email_verifications SET sent_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE user_id=?",
            )->execute([$userId]);
            error_log("Verification email delivery failed.");
            $respond(503, [
                "message" =>
                    "Le courriel n’a pas pu être envoyé. Vérifiez la configuration e-mail ou réessayez plus tard.",
            ]);
        }
        $respond(200, [
            "message" => "Un nouveau code a été envoyé à votre adresse e-mail.",
            "retryAfter" => 60,
        ]);
    }
    $respond(404, ["message" => "Action inconnue."]);
}

$token = (string) ($_GET["token"] ?? "");
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $query = db()->prepare(
        "SELECT id FROM users WHERE verification_token_hash=? AND is_verified=0",
    );
    $query->execute([hash("sha256", $token)]);
    if ($id = $query->fetchColumn()) {
        db()
            ->prepare(
                "UPDATE users SET is_verified=1,is_active=1,verification_token_hash=NULL WHERE id=?",
            )
            ->execute([$id]);
        unset($_SESSION["pending_verification_user_id"]);
        flash(
            "success",
            "Adresse confirmée. Votre compte est activé. Vous pouvez vous connecter.",
        );
        redirect("login.php");
    }
}

$userId = (int) ($_SESSION["pending_verification_user_id"] ?? 0);
$query = db()->prepare("SELECT email FROM users WHERE id=? AND is_verified=0");
$query->execute([$userId]);
$email = $query->fetchColumn();
if (!$email) {
    unset($_SESSION["pending_verification_user_id"]);
    redirect("login.php");
}
$emailSent = $_SESSION["verification_email_sent"] ?? null;
unset($_SESSION["verification_email_sent"]);
$maskedEmail = "";
if ($email) {
    [$localPart, $domain] = array_pad(explode("@", $email, 2), 2, "");
    $maskedEmail =
        mb_substr($localPart, 0, 1) .
        str_repeat("*", max(2, mb_strlen($localPart) - 1)) .
        "@" .
        $domain;
}
$pageTitle = tr("auth.verify_title");
require __DIR__ . "/includes/header.php";
?>
<section class="form-section"><div class="form-card verification-page">
    <?php if ($email): ?>
        <h1><?= e(tr("auth.verify_title")) ?></h1>
        <p><?php if ($emailSent === true): ?><?= e(tr("auth.verify_sent_notice")) ?> <?= e(
    $maskedEmail,
) ?>.<?php elseif (
            $emailSent === false
        ): ?><?= e(tr("auth.verify_not_sent")) ?><?php else: ?><?= e(tr("auth.verify_prompt")) ?> <?= e(
    $maskedEmail,
) ?>. <?= e(tr("auth.verify_prompt_suffix")) ?><?php endif; ?></p>
        <button class="btn btn-primary" type="button" data-open-verification><?= e(tr("auth.verify_open")) ?></button>
        <p><a href="<?= e(
            APP_URL,
        ) ?>/login.php"><?= e(tr("auth.verify_close")) ?></a></p>
        <div class="verification-backdrop" data-verification-modal>
            <section class="verification-modal" role="dialog" aria-modal="true" aria-labelledby="verification-title">
                <button class="verification-close" type="button" aria-label="<?= e(tr("auth.close")) ?>" data-close-verification>&times;</button>
                <span class="eyebrow"><?= e(tr("auth.verify_create")) ?></span>
                <h2 id="verification-title"><?= e(tr("auth.verify_title")) ?></h2>
                <p><?php if (
                    $emailSent === true
                ): ?><?= e(tr("auth.verify_digits_sent")) ?><?php elseif (
                    $emailSent === false
                ): ?><?= e(tr("auth.verify_resend_wait")) ?><?php else: ?><?= e(tr("auth.verify_enter")) ?><?php endif; ?> <strong><?= e(
     $maskedEmail,
 ) ?></strong>.</p>
                <div class="alert alert-danger verification-message" role="alert" aria-live="polite" hidden></div>
                <div class="alert alert-success verification-success" role="status" hidden></div>
                <form class="stack-form" data-verification-form>
                    <?= csrf_field() ?>
                    <label for="verification-code"><?= e(tr("auth.verify_code")) ?></label>
                    <input id="verification-code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required>
                    <button class="btn btn-primary btn-block" type="submit"><?= e(tr("auth.verify_submit")) ?></button>
                </form>
                <button class="text-link resend-code" type="button" data-resend-verification><?= e(tr("auth.verify_resend")) ?></button>
                <p class="verification-cooldown" data-verification-cooldown></p>
                <a class="verification-login" href="<?= e(
                    APP_URL,
                ) ?>/login.php"><?= e(tr("auth.verify_close")) ?></a>
            </section>
        </div>
    <?php endif; ?>
</div></section>
<?php if ($email): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.querySelector('[data-verification-modal]');
    const form = document.querySelector('[data-verification-form]');
    const codeInput = document.querySelector('#verification-code');
    const message = document.querySelector('.verification-message');
    const success = document.querySelector('.verification-success');
    const resend = document.querySelector('[data-resend-verification]');
    const cooldown = document.querySelector('[data-verification-cooldown]');
    let remaining = <?= $emailSent === true ? 60 : 0 ?>;
    let timer;
    const show = () => { modal.hidden = false; codeInput.focus(); };
    const hide = () => { modal.hidden = true; };
    const updateCooldown = () => {
        resend.disabled = remaining > 0;
        cooldown.textContent = remaining > 0 ? <?= json_encode(tr("auth.verify_cooldown"), JSON_UNESCAPED_UNICODE) ?>.replace('{seconds}', remaining) : '';
        if (remaining > 0) remaining--;
        else clearInterval(timer);
    };
    document.querySelector('[data-open-verification]').addEventListener('click', show);
    document.querySelector('[data-close-verification]').addEventListener('click', hide);
    document.querySelector('.verification-login').addEventListener('click', hide);
    modal.addEventListener('click', event => { if (event.target === modal) hide(); });
    codeInput.addEventListener('input', () => { codeInput.value = codeInput.value.replace(/[^0-9]/g, '').slice(0, 6); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        message.hidden = true;
        try {
            const response = await fetch('verify-email.php?action=verify', {method: 'POST', body: new FormData(form), credentials: 'same-origin'});
            const result = await response.json();
            if (response.ok) {
                form.hidden = true;
                resend.hidden = true;
                cooldown.hidden = true;
                success.textContent = result.message;
                success.hidden = false;
                window.setTimeout(() => {
                    window.location.href = result.redirect || 'login.php';
                }, 1200);
            } else {
                message.textContent = result.message;
                message.hidden = false;
            }
        } catch (error) {
            message.textContent = <?= json_encode(tr("auth.verify_network_error"), JSON_UNESCAPED_UNICODE) ?>;
            message.hidden = false;
        }
    });
    resend.addEventListener('click', async () => {
        message.hidden = true;
        resend.disabled = true;
        try {
            const response = await fetch('verify-email.php?action=resend', {method: 'POST', body: new FormData(form), credentials: 'same-origin'});
            const result = await response.json();
            message.textContent = result.message;
            message.hidden = false;
            if (response.ok) codeInput.value = '';
            remaining = result.retryAfter || 0;
        } catch (error) {
            message.textContent = <?= json_encode(tr("auth.verify_network_error"), JSON_UNESCAPED_UNICODE) ?>;
            message.hidden = false;
            remaining = 0;
        }
        clearInterval(timer);
        updateCooldown();
        if (remaining > 0) timer = setInterval(updateCooldown, 1000);
    });
    updateCooldown();
    if (remaining > 0) timer = setInterval(updateCooldown, 1000);
    show();
});
</script>
<?php endif; ?>
<?php require __DIR__ . "/includes/footer.php"; ?>
