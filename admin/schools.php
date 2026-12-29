<?php
require __DIR__ . "/../includes/bootstrap.php";
$admin = require_admin();
$errors = [];
$editId = (int) ($_GET["edit"] ?? 0);
$current = null;
if ($editId) {
    $q = db()->prepare("SELECT * FROM schools WHERE id=?");
    $q->execute([$editId]);
    $current = $q->fetch();
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
    $action = $_POST["action"] ?? "";
    if ($action === "delete") {
        $id = (int) $_POST["id"];
        db()
            ->prepare("DELETE FROM schools WHERE id=?")
            ->execute([$id]);
        flash("success", "Établissement supprimé.");
        redirect("admin/schools.php");
    }
    $name = trim($_POST["name"] ?? "");
    $category = (int) ($_POST["category_id"] ?? 0);
    $city = trim($_POST["city"] ?? "");
    $duration = trim($_POST["duration"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $requirements = trim($_POST["admission_requirements"] ?? "");
    $official = trim($_POST["official_url"] ?? "");
    $registration = trim($_POST["registration_url"] ?? "");
    $status = $_POST["application_status"] ?? "upcoming";
    $opening = $_POST["application_opening"] ?: null;
    $deadline = $_POST["application_deadline"] ?: null;
    $programs = array_filter(
        array_map("trim", explode(",", $_POST["programs"] ?? "")),
    );
    $accepted = array_values(
        array_intersect((array) ($_POST["branches"] ?? []), branches()),
    );
    $id = (int) ($_POST["id"] ?? 0);
    if (
        mb_strlen($name) < 3 ||
        !$category ||
        mb_strlen($city) < 2 ||
        !in_array($status, ["open", "closed", "upcoming"], true)
    ) {
        $errors[] =
            "Les champs établissement, catégorie, ville et statut sont obligatoires.";
    }
    foreach ([$official, $registration] as $url) {
        if ($url !== "" && !filter_var($url, FILTER_VALIDATE_URL)) {
            $errors[] = "Les liens doivent être des URL valides.";
        }
    }
    if ($deadline && $opening && $deadline < $opening) {
        $errors[] =
            "La date limite doit être postérieure à la date d’ouverture.";
    }
    $image = $current["image_path"] ?? null;
    if (!empty($_FILES["image"]["name"])) {
        if (
            $_FILES["image"]["error"] !== UPLOAD_ERR_OK ||
            $_FILES["image"]["size"] > 2 * 1024 * 1024
        ) {
            $errors[] = "Image invalide (maximum 2 Mo).";
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file(
                $_FILES["image"]["tmp_name"],
            );
            $extensions = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp",
            ];
            if (!isset($extensions[$mime])) {
                $errors[] = "Formats autorisés : JPG, PNG ou WEBP.";
            } else {
                $file = bin2hex(random_bytes(16)) . "." . $extensions[$mime];
                if (
                    !move_uploaded_file(
                        $_FILES["image"]["tmp_name"],
                        UPLOAD_DIR . "/" . $file,
                    )
                ) {
                    $errors[] = "Échec du téléversement.";
                } else {
                    $image = $file;
                }
            }
        }
    }
    if (!$errors) {
        $wasOpen = false;
        if ($id) {
            $q = db()->prepare(
                "SELECT application_status FROM schools WHERE id=?",
            );
            $q->execute([$id]);
            $wasOpen = $q->fetchColumn() === "open";
            $slug =
                trim(
                    preg_replace(
                        "/[^a-z0-9]+/",
                        "-",
                        iconv("UTF-8", "ASCII//TRANSLIT", $name),
                    ),
                    "-",
                ) .
                "-" .
                $id;
            db()
                ->prepare(
                    "UPDATE schools SET category_id=?,name=?,slug=?,description=?,city=?,duration=?,admission_requirements=?,official_url=?,registration_url=?,application_opening=?,application_deadline=?,application_status=?,image_path=? WHERE id=?",
                )
                ->execute([
                    $category,
                    $name,
                    $slug,
                    $description,
                    $city,
                    $duration,
                    $requirements,
                    $official ?: null,
                    $registration ?: null,
                    $opening,
                    $deadline,
                    $status,
                    $image,
                    $id,
                ]);
            db()
                ->prepare(
                    "UPDATE school_external_sources SET manually_verified_at=NOW() WHERE school_id=? AND provider='bacguide'",
                )
                ->execute([$id]);
            if (
                $image &&
                preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp)$/', $image) &&
                is_file(UPLOAD_DIR . "/" . $image)
            ) {
                bacguide_set_asset($id, [
                    "path" => "uploads/" . $image,
                    "type" => "legacy_upload",
                    "source_url" => "Manuel — fichier téléversé",
                    "sha256" => hash_file("sha256", UPLOAD_DIR . "/" . $image),
                ]);
            } else {
                $aq = db()->prepare(
                    "SELECT image_path FROM school_assets WHERE school_id=?",
                );
                $aq->execute([$id]);
                $ap = (string) $aq->fetchColumn();
                if ($ap === "" || !is_file(dirname(__DIR__) . "/" . $ap)) {
                    $visualPath = bacguide_save_icon(
                        ["name_fr" => $name, "diploma" => $description],
                        "local-school-" . $id,
                        $id,
                    );
                    bacguide_set_asset($id, [
                        "path" => $visualPath,
                        "type" => "generated_icon",
                        "source_url" => null,
                        "sha256" => hash_file(
                            "sha256",
                            dirname(__DIR__) . "/" . $visualPath,
                        ),
                    ]);
                    db()
                        ->prepare("UPDATE schools SET image_path=? WHERE id=?")
                        ->execute([$visualPath, $id]);
                }
            }
        } else {
            $slug =
                trim(
                    preg_replace(
                        "/[^a-z0-9]+/",
                        "-",
                        iconv("UTF-8", "ASCII//TRANSLIT", $name),
                    ),
                    "-",
                ) .
                "-" .
                bin2hex(random_bytes(3));
            db()
                ->prepare(
                    "INSERT INTO schools(category_id,name,slug,description,city,duration,admission_requirements,official_url,registration_url,application_opening,application_deadline,application_status,image_path) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)",
                )
                ->execute([
                    $category,
                    $name,
                    $slug,
                    $description,
                    $city,
                    $duration,
                    $requirements,
                    $official ?: null,
                    $registration ?: null,
                    $opening,
                    $deadline,
                    $status,
                    $image,
                ]);
            $id = (int) db()->lastInsertId();
        }
        $del = db()->prepare("DELETE FROM programs WHERE school_id=?");
        $del->execute([$id]);
        $ins = db()->prepare(
            "INSERT INTO programs(school_id,name) VALUES(?,?)",
        );
        foreach ($programs as $program) {
            $ins->execute([$id, $program]);
        }
        db()
            ->prepare("DELETE FROM school_branches WHERE school_id=?")
            ->execute([$id]);
        $bi = db()->prepare(
            "INSERT INTO school_branches(school_id,branch) VALUES(?,?)",
        );
        foreach ($accepted as $branch) {
            $bi->execute([$id, $branch]);
        }
        if (
            $image &&
            preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp)$/', $image) &&
            is_file(UPLOAD_DIR . "/" . $image)
        ) {
            bacguide_set_asset($id, [
                "path" => "uploads/" . $image,
                "type" => "legacy_upload",
                "source_url" => "Manuel — fichier téléversé",
                "sha256" => hash_file("sha256", UPLOAD_DIR . "/" . $image),
            ]);
        } else {
            $aq = db()->prepare(
                "SELECT image_path FROM school_assets WHERE school_id=?",
            );
            $aq->execute([$id]);
            $ap = (string) $aq->fetchColumn();
            if ($ap === "" || !is_file(dirname(__DIR__) . "/" . $ap)) {
                $visualPath = bacguide_save_icon(
                    ["name_fr" => $name, "diploma" => $description],
                    "local-school-" . $id,
                    $id,
                );
                bacguide_set_asset($id, [
                    "path" => $visualPath,
                    "type" => "generated_icon",
                    "source_url" => null,
                    "sha256" => hash_file(
                        "sha256",
                        dirname(__DIR__) . "/" . $visualPath,
                    ),
                ]);
                db()
                    ->prepare("UPDATE schools SET image_path=? WHERE id=?")
                    ->execute([$visualPath, $id]);
            }
        }
        if ($status === "open" && !$wasOpen) {
            $announcement = db()->prepare(
                "INSERT INTO announcements(school_id,title,body,published_at,created_by) VALUES(?,?,?,NOW(),?)",
            );
            $announcement->execute([
                $id,
                "Ouverture des inscriptions – " . $name,
                $requirements,
                $admin["id"],
            ]);
            $n = notify_school_opened($id);
            flash(
                "success",
                "Établissement publié. " .
                    $n .
                    " étudiant(s) correspondant(s) notifié(s) / placé(s) en file.",
            );
        } else {
            flash("success", "Établissement enregistré.");
        }
        redirect("admin/schools.php");
    }
}
$categories = categories();
$schools = db()
    ->query(
        "SELECT s.*,c.name category FROM schools s JOIN categories c ON c.id=s.category_id ORDER BY s.updated_at DESC",
    )
    ->fetchAll();
$selectedBranches = [];
if ($current) {
    $b = db()->prepare("SELECT branch FROM school_branches WHERE school_id=?");
    $b->execute([$editId]);
    $selectedBranches = $b->fetchAll(PDO::FETCH_COLUMN);
    $p = db()->prepare("SELECT name FROM programs WHERE school_id=?");
    $p->execute([$editId]);
    $current["program_text"] = implode(", ", $p->fetchAll(PDO::FETCH_COLUMN));
}
$pageTitle = "Gérer les établissements";
require __DIR__ . "/../includes/header.php";
?><section class="container admin-container"><nav class="admin-nav"><a href="<?= e(
    APP_URL,
) ?>/admin/index.php">Vue d’ensemble</a><a class="active" href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Établissements</a><a href="<?= e(
    APP_URL,
) ?>/admin/students.php">Étudiants</a><a href="<?= e(
    APP_URL,
) ?>/admin/notifications.php">Notifications</a></nav><div class="admin-columns"><section class="content-card"><h1><?= $current
    ? "Modifier"
    : "Ajouter" ?> un établissement</h1><?php if (
     $errors
 ): ?><div class="alert alert-danger"><ul><?php foreach (
    $errors
    as $er
): ?><li><?= e(
    $er,
) ?></li><?php endforeach; ?></ul></div><?php endif; ?><form method="post" enctype="multipart/form-data" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($current[
    "id"
] ?? 0) ?>"><label class="full">Nom<input name="name" required value="<?= e(
    $current["name"] ?? "",
) ?>"></label><label>Catégorie<select name="category_id" required><?php foreach (
    $categories
    as $c
): ?><option value="<?= (int) $c["id"] ?>" <?= (int) ($current["category_id"] ??
    0) === (int) $c["id"]
    ? "selected"
    : "" ?>><?= e(
    $c["name"],
) ?></option><?php endforeach; ?></select></label><label>Ville<input name="city" required value="<?= e(
    $current["city"] ?? "",
) ?>"></label><label>Durée<input name="duration" required value="<?= e(
    $current["duration"] ?? "",
) ?>"></label><label>Statut<select name="application_status"><option value="upcoming" <?= ($current[
    "application_status"
] ??
    "") ===
"upcoming"
    ? "selected"
    : "" ?>>À venir</option><option value="open" <?= ($current[
    "application_status"
] ??
    "") ===
"open"
    ? "selected"
    : "" ?>>Ouvert</option><option value="closed" <?= ($current[
    "application_status"
] ??
    "") ===
"closed"
    ? "selected"
    : "" ?>>Clôturé</option></select></label><label>Ouverture<input type="date" name="application_opening" value="<?= e(
    $current["application_opening"] ?? "",
) ?>"></label><label>Date limite<input type="date" name="application_deadline" value="<?= e(
    $current["application_deadline"] ?? "",
) ?>"></label><label class="full">Description<textarea name="description" rows="3" required><?= e(
    $current["description"] ?? "",
) ?></textarea></label><label class="full">Conditions d’admission<textarea name="admission_requirements" rows="3" required><?= e(
    $current["admission_requirements"] ?? "",
) ?></textarea></label><label>Site officiel<input type="url" name="official_url" value="<?= e(
    $current["official_url"] ?? "",
) ?>"></label><label>Site d’inscription<input type="url" name="registration_url" value="<?= e(
    $current["registration_url"] ?? "",
) ?>"></label><label class="full">Formations (séparées par des virgules)<input name="programs" value="<?= e(
    $current["program_text"] ?? "",
) ?>"></label><fieldset class="full branch-options"><legend>Baccalauréats acceptés</legend><?php foreach (
    branches()
    as $branch
): ?><label class="check-row"><input type="checkbox" name="branches[]" value="<?= e(
    $branch,
) ?>" <?= in_array($branch, $selectedBranches, true) ? "checked" : "" ?>><?= e(
    $branch,
) ?></label><?php endforeach; ?></fieldset><label class="full">Logo (JPG, PNG, WEBP, 2 Mo max)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><div class="full"><button class="btn btn-primary">Enregistrer</button> <?php if (
    $current
): ?><a href="<?= e(
    APP_URL,
) ?>/admin/schools.php">Annuler</a><?php endif; ?></div></form></section><section class="content-card"><h2>Établissements (<?= count(
    $schools,
) ?>)</h2><div class="table-wrap"><table><thead><tr><th>Nom / ville</th><th>Statut</th><th>Action</th></tr></thead><tbody><?php foreach (
    $schools
    as $s
): ?><tr><td><strong><?= e($s["name"]) ?></strong><small><?= e(
    $s["city"],
) ?> · <?= e($s["category"]) ?></small></td><td><?= e(
    $s["application_status"],
) ?></td><td><a href="<?= e(APP_URL) ?>/admin/schools.php?edit=<?= (int) $s[
    "id"
] ?>">Modifier</a><form method="post" class="inline-form" onsubmit="return confirm('Supprimer cet établissement ?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $s[
    "id"
] ?>"><button class="danger-link">Supprimer</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></div></section><?php require __DIR__ .
    "/../includes/footer.php"; ?>
