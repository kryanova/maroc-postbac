<?php
require __DIR__ . "/../includes/bootstrap.php";
$user = require_login();
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit();
}
verify_csrf();
$action = $_POST["action"] ?? "";
if ($action === "favorite") {
    $schoolId = (int) ($_POST["school_id"] ?? 0);
    $check = db()->prepare("SELECT slug FROM schools WHERE id=?");
    $check->execute([$schoolId]);
    $slug = $check->fetchColumn();
    if ($slug === false) {
        redirect("ecoles");
    }

    $exists = db()->prepare(
        "SELECT 1 FROM favorite_schools WHERE user_id=? AND school_id=?",
    );
    $exists->execute([$user["id"], $schoolId]);
    if ($exists->fetchColumn()) {
        db()
            ->prepare(
                "DELETE FROM favorite_schools WHERE user_id=? AND school_id=?",
            )
            ->execute([$user["id"], $schoolId]);
    } else {
        db()
            ->prepare(
                "INSERT IGNORE INTO favorite_schools(user_id,school_id) VALUES(?,?)",
            )
            ->execute([$user["id"], $schoolId]);
    }
    redirect(
        "ecoles/" .
            rawurlencode(
                school_public_slug([
                    "id" => $schoolId,
                    "slug" => (string) $slug,
                ]),
            ),
    );
}
if ($action === "profile") {
    $name = trim($_POST["full_name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $city = trim($_POST["city"] ?? "");
    $branch = trim($_POST["bac_branch"] ?? "");
    $year = (int) ($_POST["bac_year"] ?? 0);
    if (
        mb_strlen($name) < 3 ||
        !preg_match('/^[+0-9 ()-]{8,20}$/', $phone) ||
        mb_strlen($city) < 2 ||
        !in_array($branch, branches(), true) ||
        $year < date("Y") - 5 ||
        $year > date("Y") + 1
    ) {
        flash("danger", "Informations invalides. Vérifiez le formulaire.");
        redirect("dashboard.php");
    }
    $wa = isset($_POST["whatsapp_notifications"]);
    $sms = isset($_POST["sms_notifications"]);
    $waNumber = preg_match(
        '/^\+[1-9][0-9]{7,14}$/',
        trim($_POST["whatsapp_number"] ?? ""),
    )
        ? trim($_POST["whatsapp_number"])
        : null;
    if ($wa && !$waNumber) {
        flash(
            "danger",
            "Pour activer WhatsApp, saisissez un numéro au format international (+212…).",
        );
        redirect("dashboard.php");
    }
    $old = db()->prepare(
        "SELECT whatsapp_consent_at,sms_consent_at FROM users WHERE id=?",
    );
    $old->execute([$user["id"]]);
    $consent = $old->fetch();
    db()
        ->prepare(
            "UPDATE users SET full_name=?,phone=?,city=?,bac_branch=?,bac_year=?,email_notifications=?,whatsapp_number=?,whatsapp_notifications=?,whatsapp_consent_at=?,sms_notifications=?,sms_consent_at=? WHERE id=?",
        )
        ->execute([
            $name,
            $phone,
            $city,
            $branch,
            $year,
            isset($_POST["email_notifications"]) ? 1 : 0,
            $waNumber,
            $wa ? 1 : 0,
            $wa
                ? ($consent["whatsapp_consent_at"] ?:
                date("Y-m-d H:i:s"))
                : null,
            $sms ? 1 : 0,
            $sms ? ($consent["sms_consent_at"] ?: date("Y-m-d H:i:s")) : null,
            $user["id"],
        ]);
    db()
        ->prepare(
            "DELETE FROM student_preferences WHERE user_id=? AND preference_type IN ('branch','city')",
        )
        ->execute([$user["id"]]);
    db()
        ->prepare(
            "INSERT INTO student_preferences(user_id,preference_type,preference_value) VALUES(?, 'branch', ?),(?, 'city', ?)",
        )
        ->execute([$user["id"], $branch, $user["id"], $city]);
    db()
        ->prepare("UPDATE users SET full_name=? WHERE id=?")
        ->execute([$name, $user["id"]]);
    $_SESSION["user"]["name"] = $name;
    flash("success", "Profil et préférences mis à jour.");
    redirect("dashboard.php");
}
if ($action === "mark_read") {
    db()
        ->prepare(
            "UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL",
        )
        ->execute([$user["id"]]);
    flash("success", "Notifications marquées comme lues.");
    redirect("dashboard.php");
}
http_response_code(400);
exit("Action inconnue");
