<?php
require __DIR__ . "/../includes/bootstrap.php";
require_admin();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $status = in_array($_POST["status"] ?? "", ["read", "closed"], true)
        ? $_POST["status"]
        : "read";
    db()
        ->prepare("UPDATE contact_messages SET status=? WHERE id=?")
        ->execute([$status, (int) $_POST["id"]]);
    flash("success", "Statut du message mis à jour.");
    redirect("admin/messages.php");
}
$rows = db()
    ->query(
        'SELECT * FROM contact_messages ORDER BY FIELD(status,"new","read","closed"),created_at DESC LIMIT 300',
    )
    ->fetchAll();
$pageTitle = "Messages de contact";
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
) ?>/admin/settings.php">Catégories & modèles</a><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/messages.php">Messages</a></nav><section class="content-card"><h1>Messages reçus</h1><?php
if (!$rows): ?><p class="muted">Aucun message.</p><?php endif;
foreach (
    $rows
    as $m
): ?><article class="notification-item"><div class="section-heading"><strong><?= e(
    $m["full_name"],
) ?> · <?= e($m["email"]) ?></strong><span class="status status-<?= $m[
    "status"
] === "new"
    ? "upcoming"
    : ($m["status"] === "closed"
        ? "closed"
        : "open") ?>"><?= e($m["status"]) ?></span></div><p><?= nl2br(
    e($m["message"]),
) ?></p><small><?= e(
    date("d/m/Y H:i", strtotime($m["created_at"])),
) ?></small><?php if (
    $m["status"] !== "closed"
): ?><form method="post" class="filter-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $m[
    "id"
] ?>"><select name="status"><option value="read">Marquer lu</option><option value="closed">Clôturer</option></select><button class="btn btn-ghost">Mettre à jour</button></form><?php endif; ?></article><?php endforeach;
?></section></section><?php require __DIR__ . "/../includes/footer.php"; ?>
