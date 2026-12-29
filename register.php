<?php
require __DIR__ . "/includes/bootstrap.php";
require_once __DIR__ . "/includes/mailer.php";
if (current_user()) {
    redirect("dashboard.php");
}

$errors = [];
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("register", 5, 3600)) {
        $errors[] = "Trop de tentatives. Réessayez plus tard.";
    }
    $data = [
        "massar_id" => trim($_POST["massar_id"] ?? ""),
        "full_name" => trim($_POST["full_name"] ?? ""),
        "email" => strtolower(trim($_POST["email"] ?? "")),
        "phone" => trim($_POST["phone"] ?? ""),
        "bac_year" => (int) ($_POST["bac_year"] ?? 0),
        "bac_branch" => trim($_POST["bac_branch"] ?? ""),
        "city" => trim($_POST["city"] ?? ""),
        "password" => (string) ($_POST["password"] ?? ""),
    ];
    if (!preg_match('/^[A-Za-z0-9-]{4,32}$/', $data["massar_id"])) {
        $errors[] = "Identifiant CNE/Code Massar invalide.";
    }
    if (mb_strlen($data["full_name"]) < 3) {
        $errors[] = "Veuillez saisir votre nom complet.";
    }
    if (!filter_var($data["email"], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Adresse e-mail invalide.";
    }
    if (!preg_match('/^[+0-9 ()-]{8,20}$/', $data["phone"])) {
        $errors[] = "Numéro de téléphone invalide.";
    }
    if (
        $data["bac_year"] < date("Y") - 5 ||
        $data["bac_year"] > date("Y") + 1
    ) {
        $errors[] = "Année du baccalauréat invalide.";
    }
    if (!in_array($data["bac_branch"], branches(), true)) {
        $errors[] = "Choisissez une branche valide.";
    }
    if (empty($_POST["consent"])) {
        $errors[] =
            "Vous devez accepter l’utilisation des données pour créer un compte.";
    }
    if (
        mb_strlen($data["city"]) < 2 ||
        strlen($data["password"]) < 10 ||
        strlen($data["password"]) > 72
    ) {
        $errors[] =
            "La ville est requise et le mot de passe doit contenir de 10 à 72 octets.";
    }

    if (!$errors) {
        $check = db()->prepare(
            "SELECT id FROM users WHERE email=? OR massar_id=?",
        );
        $check->execute([$data["email"], $data["massar_id"]]);
        if ($check->fetch()) {
            $errors[] =
                "Cette adresse e-mail ou cet identifiant est déjà utilisé.";
        }
    }

    if (!$errors) {
        $code = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
        db()->beginTransaction();
        try {
            $stmt = db()->prepare(
                "INSERT INTO users(massar_id,full_name,email,phone,bac_year,bac_branch,city,password_hash,is_verified,is_active) VALUES(?,?,?,?,?,?,?,?,0,0)",
            );
            $stmt->execute([
                $data["massar_id"],
                $data["full_name"],
                $data["email"],
                $data["phone"],
                $data["bac_year"],
                $data["bac_branch"],
                $data["city"],
                password_hash($data["password"], PASSWORD_DEFAULT),
            ]);
            $id = (int) db()->lastInsertId();
            db()
                ->prepare(
                    "INSERT INTO student_preferences(user_id,preference_type,preference_value) VALUES(?, 'branch', ?),(?, 'city', ?)",
                )
                ->execute([$id, $data["bac_branch"], $id, $data["city"]]);
            db()
                ->prepare(
                    "INSERT INTO email_verifications(user_id,code_hash,expires_at,attempts,sent_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),0,UTC_TIMESTAMP())",
                )
                ->execute([$id, password_hash($code, PASSWORD_DEFAULT)]);
            db()->commit();
        } catch (Throwable $exception) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            if (
                $exception instanceof PDOException &&
                $exception->getCode() === "23000"
            ) {
                $errors[] =
                    "Cette adresse e-mail ou cet identifiant est déjà utilisé.";
            } else {
                throw $exception;
            }
        }

        if (!$errors) {
            $_SESSION["pending_verification_user_id"] = $id;
            try {
                $html =
                    "<p>Bonjour <strong>" .
                    e($data["full_name"]) .
                    "</strong>,</p>" .
                    "<p>Votre code de vérification Maroc Post-Bac est :</p>" .
                    '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#102b55">' .
                    e($code) .
                    "</p>" .
                    "<p>Ce code expire dans 10 minutes. Ne le partagez avec personne.</p>";
                mpb_send_email(
                    $data["email"],
                    "Votre code de vérification – Maroc Post-Bac",
                    mpb_branded_email(
                        "Vérification de votre adresse",
                        "Vérifiez votre email",
                        $html,
                        "Ouvrir Maroc Post-Bac",
                        APP_URL . "/verify-email.php",
                    ),
                );
                $_SESSION["verification_email_sent"] = true;
            } catch (Throwable $exception) {
                db()
                    ->prepare(
                        "UPDATE email_verifications SET sent_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 60 SECOND) WHERE user_id=?",
                    )
                    ->execute([$id]);
                error_log("Verification email delivery failed.");
                $_SESSION["verification_email_sent"] = false;
            }
            redirect("verify-email.php");
        }
    }
}

$pageTitle = tr("nav.register");
require __DIR__ . "/includes/header.php";
?>
<section class="form-section">
    <div class="form-card wide">
        <span class="eyebrow"><?= e(tr("auth.join")) ?></span>
        <h1><?= e(tr("auth.register_title")) ?></h1>
        <p class="muted"><?= e(tr("auth.register_intro")) ?></p>
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <label>
                <?= e(tr("auth.cne")) ?>
                <input name="massar_id" required maxlength="32" autocomplete="off" value="<?= e($_POST["massar_id"] ?? "") ?>">
                <small><?= e(tr("auth.cne_hint")) ?></small>
            </label>
            <label>
                <?= e(tr("auth.full_name")) ?>
                <input name="full_name" required value="<?= e($_POST["full_name"] ?? "") ?>">
            </label>
            <label>
                <?= e(tr("auth.email")) ?>
                <input type="email" name="email" required autocomplete="email" value="<?= e($_POST["email"] ?? "") ?>">
            </label>
            <label>
                <?= e(tr("auth.phone")) ?>
                <input type="tel" name="phone" required value="<?= e($_POST["phone"] ?? "") ?>">
            </label>
            <label>
                <?= e(tr("auth.year")) ?>
                <input type="number" name="bac_year" min="<?= date("Y") - 5 ?>" max="<?= date("Y") + 1 ?>" required value="<?= e($_POST["bac_year"] ?? date("Y")) ?>">
            </label>
            <label>
                <?= e(tr("auth.branch")) ?>
                <select name="bac_branch" required>
                    <option value=""><?= e(tr("auth.select")) ?></option>
                    <?php foreach (branches() as $branch): ?>
                        <option value="<?= e($branch) ?>" <?= ($_POST["bac_branch"] ?? "") === $branch ? "selected" : "" ?>>
                            <?= e(localized_branch($branch)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <?= e(tr("auth.city")) ?>
                <input name="city" required value="<?= e($_POST["city"] ?? "") ?>">
            </label>
            <label>
                <?= e(tr("auth.password")) ?>
                <input type="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password">
                <small><?= e(tr("auth.password_hint")) ?></small>
            </label>
            <label class="check-row full">
                <input type="checkbox" name="consent" value="1" required>
                <?= e(tr("auth.consent")) ?>
            </label>
            <div class="full">
                <button class="btn btn-primary" type="submit"><?= e(tr("auth.create")) ?></button>
                <a href="<?= e(APP_URL) ?>/login.php"><?= e(tr("auth.already_account")) ?></a>
            </div>
        </form>
    </div>
</section>
<?php require __DIR__ . "/includes/footer.php"; ?>
