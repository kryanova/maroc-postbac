<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? "", ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
function redirect(string $path): void
{
    header("Location: " . APP_URL . "/" . ltrim($path, "/"));
    exit();
}
function school_public_slug_map(): array
{
    static $slugs;
    if ($slugs !== null) {
        return $slugs;
    }

    $schools = db()->query("SELECT id,slug,city FROM schools")->fetchAll();
    $candidates = [];
    $counts = [];
    foreach ($schools as $school) {
        $id = (int) $school["id"];
        $slug = strtolower(
            preg_replace(
                '/-bg[0-9a-f]{8}$/i',
                "",
                (string) $school["slug"],
            ),
        );
        $city = mb_strtolower(trim((string) $school["city"]));
        $city = strtr($city, [
            "à" => "a", "á" => "a", "â" => "a", "ä" => "a",
            "ç" => "c",
            "è" => "e", "é" => "e", "ê" => "e", "ë" => "e",
            "ì" => "i", "í" => "i", "î" => "i", "ï" => "i",
            "ñ" => "n",
            "ò" => "o", "ó" => "o", "ô" => "o", "ö" => "o",
            "ù" => "u", "ú" => "u", "û" => "u", "ü" => "u",
            "ý" => "y", "ÿ" => "y",
            "œ" => "oe", "æ" => "ae",
        ]);
        $citySlug = trim(
            preg_replace('/[^a-z0-9]+/', "-", $city),
            "-",
        );
        if (
            $citySlug !== "" &&
            $slug !== $citySlug &&
            !str_ends_with($slug, "-" . $citySlug)
        ) {
            $slug .= "-" . $citySlug;
        }
        $slug = trim(preg_replace('/-+/', "-", $slug), "-");
        if ($slug === "") {
            $slug = "ecole";
        }
        $candidates[$id] = $slug;
        $counts[$slug] = ($counts[$slug] ?? 0) + 1;
    }

    $slugs = [];
    foreach ($candidates as $id => $slug) {
        $slugs[$id] = $counts[$slug] > 1 ? $slug . "-" . $id : $slug;
    }
    return $slugs;
}
function school_public_slug(array $school): string
{
    $id = (int) ($school["id"] ?? 0);
    $slug = school_public_slug_map()[$id] ?? "";
    return $slug !== "" ? $slug : (string) ($school["slug"] ?? "");
}
function csrf_token(): string
{
    if (empty($_SESSION["_csrf"])) {
        $_SESSION["_csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["_csrf"];
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}
function verify_csrf(): void
{
    $expected = (string) ($_SESSION["_csrf"] ?? "");
    $provided = (string) ($_POST["_csrf"] ?? "");
    if ($expected === "" || !hash_equals($expected, $provided)) {
        http_response_code(403);
        exit("Session expirée. Rechargez la page et réessayez.");
    }
}
function flash(string $type, string $message): void
{
    $_SESSION["_flash"][] = ["type" => $type, "message" => $message];
}
function take_flashes(): array
{
    $items = $_SESSION["_flash"] ?? [];
    unset($_SESSION["_flash"]);
    return $items;
}
function current_user(): ?array
{
    return $_SESSION["user"] ?? null;
}
function require_login(): array
{
    if (!current_user()) {
        flash("warning", "Connectez-vous pour continuer.");
        redirect("login.php");
    }
    $q = db()->prepare(
        "SELECT is_active,is_verified,session_version FROM users WHERE id=?",
    );
    $q->execute([current_user()["id"]]);
    $status = $q->fetch();
    $sessionVersion = $_SESSION["user"]["session_version"] ?? null;
    if (
        !$status ||
        !(bool) $status["is_active"] ||
        !(bool) $status["is_verified"] ||
        $sessionVersion === null ||
        (int) $status["session_version"] !== (int) $sessionVersion
    ) {
        unset($_SESSION["user"]);
        session_regenerate_id(true);
        flash(
            "warning",
            "Votre session n’est plus valide. Connectez-vous de nouveau.",
        );
        redirect("login.php");
    }
    return current_user();
}
function require_admin(): array
{
    $admin = $_SESSION["admin"] ?? null;
    if (!is_array($admin) || empty($admin["id"])) {
        unset($_SESSION["admin"]);
        flash("warning", "Accès réservé à l’administration.");
        redirect("admin/login.php");
    }

    $query = db()->prepare("SELECT full_name FROM admins WHERE id=?");
    $query->execute([(int) $admin["id"]]);
    $name = $query->fetchColumn();
    if ($name === false) {
        unset($_SESSION["admin"]);
        session_regenerate_id(true);
        flash(
            "warning",
            "Votre session administrateur n’est plus valide. Connectez-vous de nouveau.",
        );
        redirect("admin/login.php");
    }

    $_SESSION["admin"]["name"] = (string) $name;
    return $_SESSION["admin"];
}
function rate_limit(string $key, int $max = 8, int $window = 900): bool
{
    $bucket = hash("sha256", (string) ($_SERVER["REMOTE_ADDR"] ?? "unknown"));
    try {
        $count = db()->prepare(
            "SELECT COUNT(*) FROM rate_limits WHERE bucket=? AND action_name=? AND attempted_at>=?",
        );
        $count->execute([$bucket, $key, date("Y-m-d H:i:s", time() - $window)]);
        if ((int) $count->fetchColumn() >= $max) {
            return false;
        }
        db()
            ->prepare(
                "INSERT INTO rate_limits(bucket,action_name,attempted_at) VALUES(?,?,NOW())",
            )
            ->execute([$bucket, $key]);
        if (random_int(1, 100) === 1) {
            db()->exec(
                "DELETE FROM rate_limits WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 2 DAY)",
            );
        }
        return true;
    } catch (Throwable $e) {
        $now = time();
        $_SESSION["_limits"][$key] = array_values(
            array_filter(
                $_SESSION["_limits"][$key] ?? [],
                fn($t) => $t > $now - $window,
            ),
        );
        if (count($_SESSION["_limits"][$key]) >= $max) {
            return false;
        }
        $_SESSION["_limits"][$key][] = $now;
        return true;
    }
}
function categories(): array
{
    return db()
        ->query("SELECT id,name,slug FROM categories ORDER BY name")
        ->fetchAll();
}
function branches(): array
{
    return [
        "Sciences Mathématiques",
        "Sciences Physiques",
        "Sciences de la Vie et de la Terre",
        "Sciences et Technologies",
        "Sciences Économiques",
        "Gestion Comptable",
        "Lettres",
        "Sciences Humaines",
        "Arts",
    ];
}
function school_logo(array $school, string $class = ""): string
{
    $className = trim("school-logo " . $class);
    $schoolId = (int) ($school["id"] ?? 0);
    $schoolFolderIcons = [
        1 => "ENSA Maroc-vector.ma.png",
        2 => "New_LOGO_ENSAM.png",
        3 => "fsts_logo_origin.png",
        4 => "logo_iav_Hassan2.png",
        5 => "ENCG Casablanca-vector.ma.png",
        7 => "logo-EST-Agadir.jpg",
        8 => "logo-CPEG.png",
        10 => "logo_ENIAD.webp",
        17 => "ofppt logo-vector.ma.png",
        18 => "cmc-logo.png",
        19 => "ESEF.jpeg",
        20 => "cropped-ISIC.png",
        21 => "logo-isitt.jpg",
        12 => "logo-ena-rabat.png",
        67 => "New_LOGO_ENSAM.png",
    ];
    $folderIcon = $schoolFolderIcons[$schoolId] ?? null;
    if ($folderIcon !== null) {
        $relativePath = "school-image/" . $folderIcon;
        $fallback =
            APP_URL . "/assets/images/schools/fallback/" . $schoolId . ".svg";
        $acronym = e(mb_substr((string) ($school["name"] ?? "École"), 0, 2));
        $onError =
            'this.onerror=null;if(this.dataset.fallback){this.src=this.dataset.fallback;this.dataset.fallback="";}else{const s=document.createElement("span");s.className=this.className+" school-logo-fallback";s.textContent=this.dataset.initials||"É";this.replaceWith(s);}';
        $iconFile = dirname(__DIR__) . "/" . $relativePath;
        if (is_file($iconFile)) {
            $src = APP_URL . "/school-image/" . rawurlencode($folderIcon);
            $alt = "Logo de " . (string) ($school["name"] ?? "établissement");
            return '<img class="' .
                e($className) .
                ' school-logo-image" src="' .
                e($src) .
                '" data-fallback="' .
                e($fallback) .
                '" data-initials="' .
                $acronym .
                '" alt="' .
                e($alt) .
                '" title="Logo officiel" onerror="' .
                e($onError) .
                '">';
        }
    }
    static $assets = null;
    if ($assets === null) {
        $assets = [];
        try {
            foreach (
                db()
                    ->query(
                        "SELECT school_id,image_path,image_type FROM school_assets",
                    )
                    ->fetchAll()
                as $row
            ) {
                $assets[(int) $row["school_id"]] = $row;
            }
        } catch (Throwable) {
            $assets = [];
        }
    }
    $visual = $assets[(int) ($school["id"] ?? 0)] ?? null;
    $relativePath = $visual["image_path"] ?? "";
    if (
        !$relativePath &&
        !empty($school["image_path"]) &&
        preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp)$/', $school["image_path"])
    ) {
        $relativePath = "uploads/" . $school["image_path"];
        $visual = ["image_type" => "legacy_upload"];
    }
    $schoolId = (int) ($school["id"] ?? 0);
    $fallback =
        APP_URL . "/assets/images/schools/fallback/" . $schoolId . ".svg";
    $acronym = e(mb_substr((string) ($school["name"] ?? "École"), 0, 2));
    $onError =
        'this.onerror=null;if(this.dataset.fallback){this.src=this.dataset.fallback;this.dataset.fallback="";}else{const s=document.createElement("span");s.className=this.className+" school-logo-fallback";s.textContent=this.dataset.initials||"É";this.replaceWith(s);}';
    $pathIsSafe =
        preg_match(
            '#^(assets/images/schools/(bacguide|official|photos|generated|fallback)/[A-Za-z0-9._-]+\\.(svg|webp|png|jpe?g)|uploads/[a-f0-9]{32}\\.(jpg|png|webp))$#D',
            $relativePath,
        ) === 1;
    if ($pathIsSafe && is_file(dirname(__DIR__) . "/" . $relativePath)) {
        $src =
            APP_URL .
            "/" .
            implode(
                "/",
                array_map("rawurlencode", explode("/", $relativePath)),
            );
        $alt =
            "Identité visuelle de " .
            (string) ($school["name"] ?? "établissement");
        $kind = function_exists("bacguide_image_type_label")
            ? bacguide_image_type_label((string) ($visual["image_type"] ?? ""))
            : "Identité visuelle";
        return '<img class="' .
            e($className) .
            ' school-logo-image" src="' .
            e($src) .
            '" data-fallback="' .
            e($fallback) .
            '" data-initials="' .
            $acronym .
            '" alt="' .
            e($alt) .
            '" title="' .
            e($kind) .
            '" onerror="' .
            e($onError) .
            '">';
    }
    return '<img class="' .
        e($className) .
        ' school-logo-image" src="' .
        e($fallback) .
        '" data-fallback="" data-initials="' .
        $acronym .
        '" alt="Identité générée de ' .
        e((string) ($school["name"] ?? "établissement")) .
        '" onerror="' .
        e($onError) .
        '">';
}
function notify_school_opened(int $schoolId, ?int $announcementId = null): int
{
    $stmt = db()->prepare(
        "SELECT s.name,s.city,s.admission_requirements,s.registration_url,s.application_deadline,s.category_id FROM schools s WHERE s.id=?",
    );
    $stmt->execute([$schoolId]);
    $school = $stmt->fetch();
    if (!$school) {
        return 0;
    }
    if (!$announcementId) {
        $announcement = db()->prepare(
            "SELECT id FROM announcements WHERE school_id=? ORDER BY published_at DESC,id DESC LIMIT 1",
        );
        $announcement->execute([$schoolId]);
        $announcementId = (int) $announcement->fetchColumn();
        if (!$announcementId) {
            return 0;
        }
    }
    $branches = db()->prepare(
        "SELECT branch FROM school_branches WHERE school_id=?",
    );
    $branches->execute([$schoolId]);
    $accepted = $branches->fetchAll(PDO::FETCH_COLUMN);
    $sql =
        "SELECT u.id,u.email,u.full_name,u.phone,u.whatsapp_number,u.email_notifications,u.whatsapp_notifications,u.sms_notifications,u.whatsapp_consent_at,u.sms_consent_at
            FROM users u WHERE u.is_verified=1 AND (
                NOT EXISTS (SELECT 1 FROM school_branches sb WHERE sb.school_id=?)
                OR u.bac_branch IN (" .
        ($accepted
            ? implode(",", array_fill(0, count($accepted), "?"))
            : "''") .
        ")
            ) AND (
                NOT EXISTS (SELECT 1 FROM student_preferences p WHERE p.user_id=u.id AND p.preference_type='category')
                OR EXISTS (SELECT 1 FROM student_preferences p WHERE p.user_id=u.id AND p.preference_type='category' AND p.preference_value=?)
            )";
    $category = db()->prepare("SELECT slug FROM categories WHERE id=?");
    $category->execute([$school["category_id"]]);
    $students = db()->prepare($sql);
    $students->execute(
        array_merge([$schoolId], $accepted, [$category->fetchColumn()]),
    );
    $count = 0;
    foreach ($students->fetchAll() as $student) {
        db()->beginTransaction();
        $message =
            "Les inscriptions à " .
            $school["name"] .
            " (" .
            $school["city"] .
            ") sont ouvertes. Date limite : " .
            ($school["application_deadline"] ?: "à confirmer") .
            ".";
        $inSite = db()->prepare(
            "INSERT IGNORE INTO notifications (user_id,school_id,announcement_id,type,title,message,created_at) VALUES (?,?,?,?,?,?,NOW())",
        );
        $inSite->execute([
            $student["id"],
            $schoolId,
            $announcementId,
            "application_open",
            "Nouvelle ouverture – " . $school["name"],
            $message,
        ]);
        if ($inSite->rowCount() === 0) {
            db()->commit();
            continue;
        }
        $payload = json_encode(
            [
                "name" => $student["full_name"],
                "school" => $school["name"],
                "city" => $school["city"],
                "deadline" => $school["application_deadline"],
                "requirements" => $school["admission_requirements"],
                "url" => $school["registration_url"],
            ],
            JSON_UNESCAPED_UNICODE,
        );
        $enqueue = db()->prepare(
            "INSERT INTO notification_queue (user_id,school_id,channel,recipient,payload,status,available_at,created_at) VALUES (?,?,?,?,?,'pending',NOW(),NOW())",
        );
        if ($student["email_notifications"]) {
            $enqueue->execute([
                $student["id"],
                $schoolId,
                "email",
                $student["email"],
                $payload,
            ]);
        }
        if (
            $student["whatsapp_notifications"] &&
            $student["whatsapp_consent_at"] &&
            $student["whatsapp_number"]
        ) {
            $enqueue->execute([
                $student["id"],
                $schoolId,
                "whatsapp",
                $student["whatsapp_number"],
                $payload,
            ]);
        }
        if (
            $student["sms_notifications"] &&
            $student["sms_consent_at"] &&
            $student["phone"]
        ) {
            $enqueue->execute([
                $student["id"],
                $schoolId,
                "sms",
                $student["phone"],
                $payload,
            ]);
        }
        db()->commit();
        $count++;
    }
    return $count;
}
