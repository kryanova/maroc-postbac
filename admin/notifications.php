<?php
require __DIR__ . "/../includes/bootstrap.php";
require_admin();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (($_POST["action"] ?? "") === "retry") {
        $id = (int) $_POST["id"];
        db()
            ->prepare(
                "UPDATE notification_queue SET status='pending',available_at=NOW(),attempts=0,last_error=NULL WHERE id=? AND status='failed'",
            )
            ->execute([$id]);
        flash("success", "Notification remise en file.");
    }
    redirect("admin/notifications.php");
}
$queue = db()
    ->query(
        "SELECT q.*,u.full_name,s.name school_name FROM notification_queue q LEFT JOIN users u ON u.id=q.user_id LEFT JOIN schools s ON s.id=q.school_id ORDER BY q.created_at DESC LIMIT 200",
    )
    ->fetchAll();
$pageTitle = "Livraison des notifications";
require __DIR__ . "/../includes/header.php";
?><section class="container admin-container"><nav class="admin-nav"><a href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a></nav><section class="content-card"><h1>File de notifications</h1><p class="muted">Le traitement d’envoi est exécuté par tâche planifiée (CLI). Les échecs sont réessayés jusqu’à 3 fois.</p><div class="table-wrap"><table><thead><tr><th>Destinataire</th><th>Canal</th><th>Établissement</th><th>Statut</th><th>Tentatives / date</th><th></th></tr></thead><tbody><?php foreach (
    $queue
    as $q
): ?><tr><td><?= e($q["full_name"] ?? $q["recipient"]) ?><small><?= e(
    $q["recipient"],
) ?></small></td><td><?= e($q["channel"]) ?></td><td><?= e(
    $q["school_name"] ?? "Compte",
) ?></td><td><span class="status status-<?= e(
    $q["status"] === "sent"
        ? "open"
        : ($q["status"] === "failed"
            ? "closed"
            : "upcoming"),
) ?>"><?= e($q["status"]) ?></span><?php if ($q["last_error"]): ?><small><?= e(
    $q["last_error"],
) ?></small><?php endif; ?></td><td><?= (int) $q["attempts"] ?> · <?= e(
     date("d/m/Y H:i", strtotime($q["created_at"])),
 ) ?></td><td><?php if (
    $q["status"] === "failed"
): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry"><input type="hidden" name="id" value="<?= (int) $q[
    "id"
] ?>"><button class="text-link">Réessayer</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
