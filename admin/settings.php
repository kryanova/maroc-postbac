<?php
require __DIR__ . "/../includes/bootstrap.php";
$admin = require_admin();
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    if (($_POST["action"] ?? "") === "category") {
        $name = trim($_POST["name"] ?? "");
        $slug = trim(
            preg_replace(
                "/[^a-z0-9]+/",
                "-",
                iconv("UTF-8", "ASCII//TRANSLIT", mb_strtolower($name)),
            ),
            "-",
        );
        if (mb_strlen($name) < 3) {
            $error = "Nom de catégorie trop court.";
        } else {
            try {
                db()
                    ->prepare("INSERT INTO categories(name,slug) VALUES(?,?)")
                    ->execute([$name, $slug]);
                flash("success", "Catégorie créée.");
                redirect("admin/settings.php");
            } catch (PDOException $e) {
                $error = "Nom/slug déjà utilisé ou impossible à enregistrer.";
            }
        }
    } elseif (($_POST["action"] ?? "") === "delete_category") {
        try {
            db()
                ->prepare("DELETE FROM categories WHERE id=?")
                ->execute([(int) $_POST["id"]]);
            flash("success", "Catégorie supprimée.");
            redirect("admin/settings.php");
        } catch (PDOException $e) {
            $error =
                "Cette catégorie est utilisée par des établissements et ne peut pas être supprimée.";
        }
    } elseif (($_POST["action"] ?? "") === "template") {
        $key = (string) ($_POST["template_key"] ?? "");
        $subject = trim($_POST["subject"] ?? "");
        $html = trim($_POST["body_html"] ?? "");
        if (
            $key !== "application_open" ||
            mb_strlen($subject) < 3 ||
            mb_strlen($html) < 10
        ) {
            $error = "Modèle incomplet.";
        } else {
            db()
                ->prepare(
                    "UPDATE notification_templates SET subject=?,body_html=?,updated_by=? WHERE template_key=?",
                )
                ->execute([$subject, $html, $admin["id"], $key]);
            flash("success", "Modèle e-mail enregistré.");
            redirect("admin/settings.php");
        }
    }
}
$cats = db()
    ->query(
        "SELECT c.id,c.name,c.slug,COUNT(s.id) schools FROM categories c LEFT JOIN schools s ON s.category_id=c.id GROUP BY c.id ORDER BY c.name",
    )
    ->fetchAll();
$template = db()
    ->query(
        "SELECT * FROM notification_templates WHERE template_key='application_open'",
    )
    ->fetch();
$pageTitle = "Paramètres admin";
require __DIR__ . "/../includes/header.php";
?><section class="container admin-container"><nav class="admin-nav"><a href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/settings.php">Catégories & modèles</a><a href="<?= e(
    APP_URL,
) ?>/admin/messages.php">Messages</a></nav><?php if (
    $error
): ?><div class="alert alert-danger"><?= e(
    $error,
) ?></div><?php endif; ?><div class="admin-columns"><section class="content-card"><h1>Catégories du catalogue</h1><form method="post" class="filter-inline"><?= csrf_field() ?><input type="hidden" name="action" value="category"><label>Nouvelle catégorie<input name="name" required minlength="3"></label><button class="btn btn-primary">Ajouter</button></form><div class="table-wrap"><table><thead><tr><th>Catégorie</th><th>Établissements</th><th>Action</th></tr></thead><tbody><?php foreach (
    $cats
    as $c
): ?><tr><td><?= e($c["name"]) ?><small><?= e(
    $c["slug"],
) ?></small></td><td><?= (int) $c["schools"] ?></td><td><?php if (
    !$c["schools"]
): ?><form method="post" onsubmit="return confirm('Supprimer cette catégorie ?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= (int) $c[
    "id"
] ?>"><button class="danger-link">Supprimer</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><section class="content-card"><h1>Modèle : ouverture d’inscription</h1><p class="muted">Variables autorisées : {{name}}, {{school}}, {{city}}, {{deadline}}, {{requirements}}, {{url}}.</p><form method="post" class="stack-form"><?= csrf_field() ?><input type="hidden" name="action" value="template"><input type="hidden" name="template_key" value="application_open"><label>Objet<input name="subject" required value="<?= e(
    $template["subject"] ?? "",
) ?>"></label><label>Corps HTML<textarea name="body_html" rows="12" required><?= e(
    $template["body_html"] ?? "",
) ?></textarea></label><button class="btn btn-primary">Enregistrer le modèle</button></form></section></div></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
