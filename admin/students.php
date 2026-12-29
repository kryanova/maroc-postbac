<?php
require __DIR__ . "/../includes/bootstrap.php";
require_admin();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $id = (int) ($_POST["id"] ?? 0);
    db()
        ->prepare("UPDATE users SET is_active=? WHERE id=?")
        ->execute([($_POST["active"] ?? "0") === "1" ? 1 : 0, $id]);
    flash("success", "Statut du compte modifié.");
    redirect("admin/students.php");
}
$branch = trim($_GET["branch"] ?? "");
$city = trim($_GET["city"] ?? "");
$where = [];
$params = [];
if ($branch !== "") {
    $where[] = "bac_branch=?";
    $params[] = $branch;
}
if ($city !== "") {
    $where[] = "city LIKE ?";
    $params[] = "%" . $city . "%";
}
$sql =
    "SELECT id,full_name,email,phone,city,bac_branch,bac_year,is_verified,email_notifications,created_at,is_active FROM users" .
    ($where ? " WHERE " . implode(" AND ", $where) : "") .
    " ORDER BY created_at DESC LIMIT 500";
$q = db()->prepare($sql);
$q->execute($params);
$rows = $q->fetchAll();
$pageTitle = "Gestion des étudiants";
require __DIR__ . "/../includes/header.php";
?><section class="container admin-container"><nav class="admin-nav"><a href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a></nav><section class="content-card"><h1>Étudiants</h1><form method="get" class="filter-inline"><label>Branche<select name="branch"><option value="">Toutes</option><?php foreach (
    branches()
    as $b
): ?><option <?= $branch === $b ? "selected" : "" ?>><?= e(
    $b,
) ?></option><?php endforeach; ?></select></label><label>Ville<input name="city" value="<?= e(
    $city,
) ?>"></label><button class="btn btn-primary">Filtrer</button></form><p class="muted"><?= count(
    $rows,
) ?> résultat(s). Données visibles uniquement aux administrateurs autorisés.</p><div class="table-wrap"><table><thead><tr><th>Étudiant</th><th>Ville</th><th>Bac</th><th>Vérifié</th><th>Alertes e-mail</th><th>Statut</th><th>Action</th></tr></thead><tbody><?php foreach (
     $rows
     as $s
 ): ?><tr><td><strong><?= e($s["full_name"]) ?></strong><small><?= e(
    $s["email"],
) ?> · <?= e($s["phone"]) ?></small></td><td><?= e($s["city"]) ?></td><td><?= e(
    $s["bac_branch"],
) ?> (<?= e((string) $s["bac_year"]) ?>)</td><td><?= $s["is_verified"]
    ? "Oui"
    : "Non" ?></td><td><?= $s["email_notifications"]
    ? "Actives"
    : "Désactivées" ?></td><td><?= $s["is_active"]
    ? "Actif"
    : "Désactivé" ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s[
    "id"
] ?>"><input type="hidden" name="active" value="<?= $s["is_active"]
    ? 0
    : 1 ?>"><button class="text-link"><?= $s["is_active"]
    ? "Désactiver"
    : "Réactiver" ?></button></form></td></tr><?php endforeach; ?></tbody></table></div></section></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
