<?php
require __DIR__ . "/../includes/bootstrap.php";
$admin = require_admin();
$message = null;
$result = null;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (!rate_limit("bacguide_manual_sync", 3, 300)) {
        $message = "Veuillez patienter avant de relancer une synchronisation.";
    } else {
        try {
            $result = bacguide_sync_run();
            $message =
                $result["status"] === "failed"
                    ? "Synchronisation échouée. Consultez le journal."
                    : "Synchronisation terminée : " .
                        $result["schools_imported"] .
                        " ajout(s), " .
                        $result["schools_updated"] .
                        " mise(s) à jour.";
        } catch (Throwable $exception) {
            error_log("[BacGuide admin] " . $exception->getMessage());
            $message =
                "Erreur pendant la synchronisation. Les détails sont conservés dans le journal serveur.";
        }
    }
}
$latest = db()
    ->query("SELECT * FROM bacguide_sync_runs ORDER BY id DESC LIMIT 1")
    ->fetch();
$assets = db()
    ->query(
        "SELECT image_type,COUNT(*) total FROM school_assets GROUP BY image_type",
    )
    ->fetchAll();
$assetCounts = [];
foreach ($assets as $asset) {
    $assetCounts[$asset["image_type"]] = (int) $asset["total"];
}
$catalogCount = (int) db()
    ->query(
        "SELECT COUNT(*) FROM school_external_sources WHERE provider='bacguide'",
    )
    ->fetchColumn();
$assetRows = db()
    ->query("SELECT school_id,image_path FROM school_assets")
    ->fetchAll();
$validAssetIds = [];
foreach ($assetRows as $asset) {
    if (
        $asset["image_path"] &&
        is_file(dirname(__DIR__) . "/" . $asset["image_path"])
    ) {
        $validAssetIds[(int) $asset["school_id"]] = true;
    }
}
$totalSchools = (int) db()
    ->query("SELECT COUNT(*) FROM schools")
    ->fetchColumn();
$invalidCount = max(0, $totalSchools - count($validAssetIds));
$generatedIconFiles =
    glob(dirname(__DIR__) . "/assets/images/schools/generated/*.svg") ?: [];
$pageTitle = "Synchronisation BacGuide";
require __DIR__ . "/../includes/header.php";
?>
<section class="container admin-container">
    <nav class="admin-nav">
        <a href="<?= e(APP_URL) ?>/admin/index.php">Vue d’ensemble</a>
        <a href="<?= e(APP_URL) ?>/admin/schools.php">Établissements</a>
        <a class="active" href="<?= e(
            APP_URL,
        ) ?>/admin/bacguide.php">BacGuide</a>
        <a href="<?= e(APP_URL) ?>/admin/students.php">Étudiants</a>
        <a href="<?= e(APP_URL) ?>/admin/notifications.php">Notifications</a>
        <a href="<?= e(APP_URL) ?>/admin/manual-notify.php">Alerte manuelle</a>
        <a href="<?= e(APP_URL) ?>/admin/settings.php">Catégories & modèles</a>
        <a href="<?= e(APP_URL) ?>/admin/messages.php">Messages</a>
    </nav>
    <section class="content-card sync-panel">
        <div class="section-heading"><div><span class="eyebrow">Catalogue externe</span><h1>Synchronisation BacGuide</h1></div>
            <form method="post"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Synchroniser maintenant</button></form>
        </div>
        <p>Les données BacGuide sont indicatives. Confirmez toujours les admissions sur le site officiel de l’établissement. La synchronisation quotidienne s’exécute par tâche planifiée, jamais sur une requête de page.</p>
        <?php if ($message): ?><div class="alert alert-<?= ($result["status"] ??
    "") ===
"failed"
    ? "danger"
    : "info" ?>"><?= e($message) ?></div><?php endif; ?>
        <div class="stats-grid sync-stats">
            <div class="stat-card"><span>Dernière synchronisation réussie</span><strong class="sync-date"><?= !empty(
                $latest["completed_at"]
            ) && $latest["status"] !== "failed"
                ? e($latest["completed_at"])
                : "Jamais" ?></strong></div>
            <div class="stat-card"><span>Établissements BacGuide</span><strong><?= $catalogCount ?></strong></div>
            <div class="stat-card"><span>Images manquantes / invalides</span><strong><?= $invalidCount ?></strong></div>
            <div class="stat-card"><span>État API / dernière exécution</span><strong><?= e(
                strtoupper((string) ($latest["status"] ?? "INCONNU")),
            ) ?></strong></div>
        </div>
        <?php if ($latest): ?>
        <div class="sync-results-grid">
            <div class="list-row"><strong>Établissements reçus</strong><span><?= (int) $latest[
                "schools_received"
            ] ?></span></div>
            <div class="list-row"><strong>Nouveaux établissements</strong><span><?= (int) $latest[
                "schools_imported"
            ] ?></span></div>
            <div class="list-row"><strong>Établissements mis à jour</strong><span><?= (int) $latest[
                "schools_updated"
            ] ?></span></div>
            <div class="list-row"><strong>Logos officiels / BacGuide téléchargés</strong><span><?= (int) $latest[
                "logos_downloaded"
            ] ?></span></div>
            <div class="list-row"><strong>Photographies officielles</strong><span><?= (int) $latest[
                "photos_downloaded"
            ] ?></span></div>
            <div class="list-row"><strong>Icônes SVG générées</strong><span><?= count(
                $generatedIconFiles,
            ) ?> personnalisées (<?= (int) ($assetCounts["generated_icon"] ??
     0) ?> utilisées)</span></div>
            <div class="list-row"><strong>Images invalides détectées</strong><span><?= (int) $latest[
                "invalid_images"
            ] ?></span></div>
            <div class="list-row"><strong>Réponses API créées</strong><span><?= e(
                (string) ($latest["source_generated_at"] ?? "Non communiquée"),
            ) ?></span></div>
        </div>
        <?php if (
            !empty($latest["errors"])
        ): ?><details class="sync-errors"><summary>Erreurs de synchronisation</summary><pre><?= e(
    $latest["errors"],
) ?></pre></details><?php endif; ?>
        <?php endif; ?>
        <h2>Images enregistrées</h2>
        <div class="sync-results-grid">
            <?php foreach (
                [
                    "bacguide_logo" => "Images BacGuide",
                    "official_logo" => "Logos officiels",
                    "official_photo" => "Photos officielles",
                    "generated_icon" => "Icônes générées utilisées",
                    "legacy_upload" => "Images manuelles",
                    "fallback" => "Fichiers de secours",
                ]
                as $type => $label
            ): ?>
                <div class="list-row"><strong><?= e(
                    $label,
                ) ?></strong><span><?= (int) ($assetCounts[$type] ??
    0) ?></span></div>
            <?php endforeach; ?>
            <div class="list-row"><strong>Icônes SVG personnalisées stockées</strong><span><?= count(
                $generatedIconFiles,
            ) ?></span></div>
        </div>
        <p class="muted">Année scolaire actuelle : <?= e(
            bacguide_current_academic_year(),
        ) ?> · Fuseau : Africa/Casablanca · Les dates absentes ne sont pas estimées.</p>
        <p class="muted">Calendrier Linux : <code>0 3 * * * /usr/bin/php /path/to/project/scripts/sync_bacguide.php</code>. Sous Windows, utilisez le Planificateur de tâches et <code>C:\xampp\php\php.exe</code> avec l’argument <code>C:\xampp\htdocs\maroc-postbac\scripts\sync_bacguide.php</code>.</p>
    </section>
</section>
<?php require __DIR__ . "/../includes/footer.php"; ?>
