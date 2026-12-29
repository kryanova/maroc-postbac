<?php
require __DIR__ . '/includes/bootstrap.php';

$auth = require_login();

$q = db()->prepare('SELECT * FROM users WHERE id=?');
$q->execute([$auth['id']]);
$student = $q->fetch();

$favQ = db()->prepare(
    'SELECT s.id,s.name,s.slug,s.city,s.application_status
     FROM favorite_schools f
     JOIN schools s ON s.id=f.school_id
     WHERE f.user_id=?
     ORDER BY f.created_at DESC'
);
$favQ->execute([$auth['id']]);
$favorites = $favQ->fetchAll();

$n = db()->prepare(
    'SELECT * FROM notifications
     WHERE user_id=?
     ORDER BY created_at DESC
     LIMIT 10'
);
$n->execute([$auth['id']]);
$notifications = $n->fetchAll();

$allCalendarSchools = db()->query(
    'SELECT s.id,s.name,s.slug,s.city,s.application_status,s.image_path FROM schools s'
)->fetchAll();
$calendarData = bacguide_public_school_data($allCalendarSchools);

$open = [];
$deadlines = [];
$todayLocal = new DateTimeImmutable('today', new DateTimeZone('Africa/Casablanca'));

foreach ($allCalendarSchools as $candidate) {
    $info = $calendarData[(int)$candidate['id']]['status'] ?? bacguide_status([]);
    $candidate['application_status'] = $info['status'];
    $candidate['application_deadline'] = $info['deadline'];
    $candidate['days_remaining'] = $info['days_remaining'];

    if ($info['status'] === 'open') {
        $open[] = $candidate;
    }

    if (
        $info['status'] === 'open'
        && $info['deadline']
        && $info['days_remaining'] >= 0
        && $info['days_remaining'] <= 30
    ) {
        $deadlines[] = $candidate;
    }
}

usort(
    $open,
    static fn($a, $b) =>
        ($a['application_deadline'] ?? '9999-12-31') <=> ($b['application_deadline'] ?? '9999-12-31')
);
usort(
    $deadlines,
    static fn($a, $b) =>
        $a['application_deadline'] <=> $b['application_deadline']
);

$open = array_slice($open, 0, 4);
$deadlines = array_slice($deadlines, 0, 6);

$rec = db()->prepare(
    'SELECT DISTINCT s.id,s.name,s.slug,s.city,s.application_status,s.image_path
     FROM schools s
     LEFT JOIN school_branches sb ON sb.school_id=s.id
     WHERE sb.branch=? OR NOT EXISTS(SELECT 1 FROM school_branches x WHERE x.school_id=s.id)
     ORDER BY FIELD(s.application_status,"open","upcoming","closed")
     LIMIT 4'
);
$rec->execute([$student['bac_branch']]);
$recommended = $rec->fetchAll();

foreach ($recommended as &$item) {
    $info = $calendarData[(int)$item['id']]['status'] ?? bacguide_status([]);
    $item['application_status'] = $info['status'];
    $item['admission_label'] = $info['label'];
}
unset($item);

$pageTitle = tr('dashboard.title');
require __DIR__ . '/includes/header.php';
?>

<section class="dashboard-hero">
    <div class="container dashboard-welcome">
        <div>
            <span class="eyebrow"><?= e(tr('dashboard.welcome')) ?></span>
            <h1><?= e(tr('dashboard.hello')) ?> <?= e(explode(' ', $student['full_name'])[0]) ?> 👋</h1>
            <p><?= e(tr('dashboard.intro')) ?></p>
        </div>

        <div class="profile-chip">
            <span class="avatar">
                <?= e(mb_strtoupper(mb_substr($student['full_name'], 0, 1))) ?>
            </span>
            <span>
                <?= e(localized_branch($student['bac_branch'])) ?>
                <small>
                    Bac <?= e((string)$student['bac_year']) ?> · <?= e($student['city']) ?>
                </small>
            </span>
        </div>
    </div>
</section>

<section class="container dashboard-grid">
    <div class="dashboard-main">
        <section class="content-card">
            <div class="section-heading">
                <div>
                    <span class="eyebrow"><?= e(tr('dashboard.personalized')) ?></span>
                    <h2><?= e(tr('dashboard.recommended')) ?></h2>
                </div>
                <a class="text-link" href="<?= e(APP_URL) ?>/ecoles"><?= e(tr('dashboard.see_all')) ?></a>
            </div>

            <div class="mini-school-grid">
                <?php foreach ($recommended as $school): ?>
                    <?php
                    if ($school['application_status'] === 'open') {
                        $statusLabel = tr('dashboard.status_open');
                    } elseif ($school['application_status'] === 'closed') {
                        $statusLabel = tr('schools.pending_label');
                    } else {
                        $statusLabel = tr('dashboard.status_upcoming');
                    }
                    ?>

                    <a class="mini-school"
                       href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                        <?= school_logo($school, 'small') ?>
                        <strong><?= e(localized_school_value($school, 'name')) ?></strong>
                        <span><?= e(localized_school_value($school, 'city')) ?> · <?= e($statusLabel) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="content-card">
            <div class="section-heading">
                <div>
                    <span class="eyebrow"><?= e(tr('dashboard.miss')) ?></span>
                    <h2><?= e(tr('dashboard.open')) ?></h2>
                </div>
            </div>

            <?php if (!$open): ?>
                <p class="muted">
                    <?= e(tr('dashboard.no_open')) ?>
                </p>
            <?php endif; ?>

            <?php foreach ($open as $school): ?>
                <div class="list-row">
                    <div>
                        <strong><?= e(localized_school_value($school, 'name')) ?></strong>
                        <small>
                            <?= e(localized_school_value($school, 'city')) ?>
                            <?php if ($school['application_deadline']): ?>
                                · <?= e(tr('dashboard.deadline')) ?> <?= e(date('d/m/Y', strtotime($school['application_deadline']))) ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    <a class="text-link"
                       href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                        <?= e(tr('dashboard.details')) ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="content-card">
            <div class="section-heading">
                <h2><?= e(tr('dashboard.saved')) ?></h2>
                <a href="<?= e(APP_URL) ?>/ecoles"><?= e(tr('dashboard.explore')) ?></a>
            </div>

            <?php if (!$favorites): ?>
                <p class="muted">
                    <?= e(tr('dashboard.no_saved')) ?>
                </p>
            <?php endif; ?>

            <?php foreach ($favorites as $school): ?>
                <div class="list-row">
                    <div>
                        <strong><?= e(localized_school_value($school, 'name')) ?></strong>
                        <small>
                            <?= e(localized_school_value($school, 'city')) ?> · <?= e($school['application_status'] === 'closed' ? tr('schools.pending_label') : ($school['application_status'] === 'open' ? tr('dashboard.status_open') : tr('dashboard.status_upcoming'))) ?>
                        </small>
                    </div>
                    <a class="text-link"
                       href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($school)) ?>">
                        <?= e(tr('dashboard.consult')) ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </section>
    </div>

    <aside class="dashboard-side">
        <section class="content-card">
            <h2><?= e(tr('dashboard.profile')) ?></h2>
            <form method="post"
                  action="<?= e(APP_URL) ?>/student/action.php"
                  class="stack-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">

                <label>
                    <?= e(tr('auth.full_name')) ?>
                    <input name="full_name" required value="<?= e($student['full_name']) ?>">
                </label>
                <label>
                    <?= e(tr('auth.phone')) ?>
                    <input name="phone" required value="<?= e($student['phone']) ?>">
                </label>
                <label>
                    <?= e(tr('auth.city')) ?>
                    <input name="city" required value="<?= e($student['city']) ?>">
                </label>
                <label>
                    <?= e(tr('auth.branch')) ?>
                    <select name="bac_branch">
                        <?php foreach (branches() as $branch): ?>
                            <option value="<?= e($branch) ?>" <?= $student['bac_branch'] === $branch ? 'selected' : '' ?>>
                                <?= e(localized_branch($branch)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <?= e(tr('auth.year')) ?>
                    <input type="number"
                           name="bac_year"
                           min="<?= date('Y') - 5 ?>"
                           max="<?= date('Y') + 1 ?>"
                           required
                           value="<?= e((string)$student['bac_year']) ?>">
                </label>

                <div class="prefs">
                    <label class="check-row">
                        <input type="checkbox"
                               name="email_notifications"
                               <?= $student['email_notifications'] ? 'checked' : '' ?>>
                        <?= e(tr('dashboard.email_alerts')) ?>
                    </label>
                    <label class="check-row">
                        <input type="checkbox"
                               name="whatsapp_notifications"
                               <?= $student['whatsapp_notifications'] ? 'checked' : '' ?>>
                        <?= e(tr('dashboard.whatsapp')) ?>
                    </label>
                    <input type="tel"
                           name="whatsapp_number"
                           placeholder="+212…"
                           value="<?= e($student['whatsapp_number']) ?>">
                    <label class="check-row">
                        <input type="checkbox"
                               name="sms_notifications"
                               <?= $student['sms_notifications'] ? 'checked' : '' ?>>
                        <?= e(tr('dashboard.sms')) ?>
                    </label>
                </div>

                <button class="btn btn-primary btn-block"><?= e(tr('dashboard.save')) ?></button>
            </form>
        </section>

        <section class="content-card">
            <div class="section-heading">
                <h2><?= e(tr('dashboard.notifications')) ?></h2>
                <span class="badge-count"><?= count($notifications) ?></span>
                <form method="post" action="<?= e(APP_URL) ?>/student/action.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mark_read">
                    <button class="text-link"><?= e(tr('dashboard.mark_read')) ?></button>
                </form>
            </div>

            <?php if (!$notifications): ?>
                <p class="muted"><?= e(tr('dashboard.no_notifications')) ?></p>
            <?php endif; ?>

            <?php foreach ($notifications as $item): ?>
                <article class="notification-item <?= $item['read_at'] ? '' : 'unread' ?>">
                    <strong><?= e($item['title']) ?></strong>
                    <p><?= e($item['message']) ?></p>
                    <small><?= e(date('d/m/Y H:i', strtotime($item['created_at']))) ?></small>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="content-card">
            <div class="section-heading">
                <h2><?= e(tr('dashboard.deadlines')) ?></h2>
            </div>

            <?php if (!$deadlines): ?>
                <p class="muted">
                    <?= e(tr('dashboard.no_deadlines')) ?>
                </p>
            <?php endif; ?>

            <?php foreach ($deadlines as $item): ?>
                <div class="list-row">
                    <div>
                        <strong><?= e(localized_school_value($item, 'name')) ?></strong>
                        <small>
                            <?= e(localized_school_value($item, 'city')) ?> ·
                            <?= e(date('d/m/Y', strtotime($item['application_deadline']))) ?>
                        </small>
                    </div>
                    <a class="text-link"
                       href="<?= e(APP_URL) ?>/ecoles/<?= rawurlencode(school_public_slug($item)) ?>">
                        <?= e(tr('dashboard.details')) ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </section>
    </aside>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
