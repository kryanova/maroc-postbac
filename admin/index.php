<?php
declare(strict_types=1);
require __DIR__ . "/../includes/bootstrap.php";
require_once __DIR__ . "/../includes/mailer.php";
$admin = require_admin();
$smtpResult = null;
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "smtp_test"
) {
    verify_csrf();
    $recipient = filter_var(
        trim((string) ($_POST["recipient"] ?? "")),
        FILTER_VALIDATE_EMAIL,
    );
    if (!$recipient) {
        $smtpResult = [
            "ok" => false,
            "message" => "Saisissez une adresse e-mail valide.",
        ];
    } elseif (!rate_limit("admin_smtp_test", 3, 600)) {
        $smtpResult = [
            "ok" => false,
            "message" => "Trop de tests SMTP. Réessayez dans quelques minutes.",
        ];
    } else {
        try {
            $mailer = mpb_configure_mailer(
                new \PHPMailer\PHPMailer\PHPMailer(true),
            );
            $mailer->addAddress($recipient);
            $mailer->Subject = "Test SMTP – Maroc Post-Bac";
            $mailer->isHTML(true);
            $mailer->Body = mpb_branded_email(
                "Test de configuration",
                "Votre serveur SMTP fonctionne",
                "<p>Ce message confirme que Maroc Post-Bac a pu envoyer un e-mail via la configuration SMTP actuelle.</p>",
                "Ouvrir le site",
                APP_URL,
            );
            $mailer->AltBody =
                "Test SMTP Maroc Post-Bac : si vous recevez cet e-mail, l’envoi SMTP fonctionne.";
            $mailer->send();
            $smtpResult = [
                "ok" => true,
                "message" => "E-mail de test envoyé à " . $recipient . ".",
            ];
        } catch (Throwable $exception) {
            error_log("[SMTP admin test] " . $exception->getMessage());
            $smtpResult = [
                "ok" => false,
                "message" =>
                    "Échec de l’envoi. Vérifiez les paramètres SMTP et les journaux du serveur.",
            ];
        }
    }
}
$counts = db()
    ->query(
        "SELECT (SELECT COUNT(*) FROM users) students,(SELECT COUNT(*) FROM schools) schools,(SELECT COUNT(*) FROM schools WHERE application_status='open') open_schools,(SELECT COUNT(*) FROM notification_queue WHERE status='pending') pending,(SELECT COUNT(*) FROM notification_logs WHERE status='sent') sent",
    )
    ->fetch();
$students = db()
    ->query(
        "SELECT id,full_name,email,city,bac_branch,created_at FROM users ORDER BY created_at DESC LIMIT 12",
    )
    ->fetchAll();
$logs = db()
    ->query(
        "SELECT channel,status,COUNT(*) total FROM notification_logs GROUP BY channel,status",
    )
    ->fetchAll();
$pageTitle = "Tableau de bord admin";
require __DIR__ . "/../includes/header.php";
?>
<section class="dashboard-hero"><div class="container dashboard-welcome"><div><span class="eyebrow">Administration</span><h1>Bonjour <?= e(
    $admin["name"],
) ?></h1><p>Gérez le catalogue et suivez les campagnes d’information.</p></div><form method="post" action="<?= e(
    APP_URL,
) ?>/admin/logout.php"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Quitter</button></form></div></section>
<section class="container admin-container">
<nav class="admin-nav"><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a><a href="<?= e(
    APP_URL,
) ?>/admin/manual-notify.php">Alerte manuelle</a><a href="<?= e(
    APP_URL,
) ?>/admin/settings.php">Catégories & modèles</a><a href="<?= e(
    APP_URL,
) ?>/admin/messages.php">Messages</a><a href="<?= e(
    APP_URL,
) ?>/admin/bacguide.php">Synchronisation BacGuide</a></nav>
<div class="stats-grid"><div class="stat-card"><span>Étudiants</span><strong><?= (int) $counts[
    "students"
] ?></strong></div><div class="stat-card"><span>Établissements</span><strong><?= (int) $counts[
    "schools"
] ?></strong></div><div class="stat-card"><span>Campagnes ouvertes</span><strong><?= (int) $counts[
    "open_schools"
] ?></strong></div><div class="stat-card"><span>E-mails en attente</span><strong><?= (int) $counts[
    "pending"
] ?></strong></div></div>
<section class="content-card"><h2>Tester l’envoi SMTP</h2><p>Envoyez un vrai e-mail de test à une adresse que vous contrôlez pour vérifier la configuration actuelle.</p>
<?php if ($smtpResult): ?><div class="alert alert-<?= $smtpResult["ok"]
    ? "success"
    : "danger" ?>"><?= e($smtpResult["message"]) ?></div><?php endif; ?>
<form method="post" class="filter-inline"><?= csrf_field() ?><input type="hidden" name="action" value="smtp_test"><label>Adresse destinataire<input type="email" name="recipient" required maxlength="190" autocomplete="email"></label><button class="btn btn-primary" type="submit">Envoyer l’e-mail de test</button></form></section>
<div class="admin-columns"><section class="content-card"><div class="section-heading"><h2>Étudiants récents</h2><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Voir tous →</a></div><div class="table-wrap"><table><thead><tr><th>Nom</th><th>Ville</th><th>Baccalauréat</th><th>Inscription</th></tr></thead><tbody><?php foreach (
    $students
    as $student
): ?><tr><td><?= e($student["full_name"]) ?><small><?= e(
    $student["email"],
) ?></small></td><td><?= e($student["city"]) ?></td><td><?= e(
    $student["bac_branch"],
) ?></td><td><?= e(
    date("d/m/Y", strtotime($student["created_at"])),
) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="content-card"><h2>Livraisons</h2><p><?= (int) $counts[
    "sent"
] ?> notifications envoyées au total.</p><?php foreach (
     $logs
     as $log
 ): ?><div class="list-row"><strong><?= e(
    strtoupper($log["channel"]),
) ?> · <?= e($log["status"]) ?></strong><span><?= (int) $log[
    "total"
] ?></span></div><?php endforeach; ?><a class="btn btn-primary btn-block" href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Voir la file d’envoi</a></section></div>
</section>
<?php require __DIR__ . "/../includes/footer.php"; ?>
