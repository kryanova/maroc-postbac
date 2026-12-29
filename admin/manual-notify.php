<?php
require __DIR__ . "/../includes/bootstrap.php";
$admin = require_admin();
$message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $schoolId = (int) ($_POST["school_id"] ?? 0);
    $q = db()->prepare(
        "SELECT name,admission_requirements FROM schools WHERE id=? AND application_status='open'",
    );
    $q->execute([$schoolId]);
    if ($school = $q->fetch()) {
        $announcement = db()->prepare(
            "INSERT INTO announcements(school_id,title,body,published_at,created_by) VALUES(?,?,?,NOW(),?)",
        );
        $announcement->execute([
            $schoolId,
            "Rappel des inscriptions – " . $school["name"],
            $school["admission_requirements"],
            $admin["id"],
        ]);
        $announcementId = (int) db()->lastInsertId();
        $count = notify_school_opened($schoolId, $announcementId);
        $message =
            $count .
            " étudiant(s) correspondant(s) ont été ajoutés aux notifications pour " .
            $school["name"] .
            ". Les doublons sont ignorés.";
    } else {
        $message =
            "Choisissez un établissement dont les inscriptions sont ouvertes.";
    }
}
$schools = db()
    ->query(
        "SELECT id,name,city FROM schools WHERE application_status='open' ORDER BY name",
    )
    ->fetchAll();
$pageTitle = "Envoi manuel des alertes";
require __DIR__ . "/../includes/header.php";
?><section class="container admin-container"><nav class="admin-nav"><a href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a><a href="<?= e(
    APP_URL,
) ?>/admin/settings.php">Catégories & modèles</a><a href="<?= e(
    APP_URL,
) ?>/admin/messages.php">Messages</a></nav><section class="content-card"><span class="eyebrow">Action administrateur</span><h1>Envoyer une alerte d’ouverture</h1><p>Les étudiants vérifiés correspondant aux branches acceptées et à leurs préférences seront ciblés. Les notifications internes ne seront pas dupliquées; les canaux externes respectent les préférences et consentements.</p><?php
if ($message): ?><div class="alert alert-info"><?= e(
    $message,
) ?></div><?php endif;
if (
    !$schools
): ?><p>Aucune campagne n’est actuellement ouverte.</p><?php else: ?><form method="post" class="filter-inline"><?= csrf_field() ?><label>Établissement<select name="school_id" required><?php foreach (
    $schools
    as $school
): ?><option value="<?= (int) $school["id"] ?>"><?= e(
    $school["name"] . " — " . $school["city"],
) ?></option><?php endforeach; ?></select></label><button class="btn btn-primary">Créer les notifications</button></form><?php endif;
?><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Consulter la file de livraison →</a></section></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
