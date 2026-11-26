<?php
/**
 * My Profile, in three tabs (?tab=details|notifications|signin). The details are read-only on purpose: they
 * are the identity verified against the uploaded government ID, and a silent self-edit would undermine that.
 * If self-service edits are wanted, make them a change request that goes through staff review, like Document
 * Request and Survey. All notify_* preferences default to 1 (opted in) and each gates one SMS or email trigger.
 */

require_once __DIR__ . '/../../../includes/init.php';
require_once __DIR__ . '/../../../includes/sms-helper.php';
require_once __DIR__ . '/../../../includes/account-recovery.php';

require_resident_login();

$stmt = $pdo->prepare(
    'SELECT firstname, midname, lastname, email, username, contact_no, dob, gender,
            civil_status, religion, nationality, pob_city, pob_province, national_id_no, sitio, house_no,
            occupation, voter_status, precinct_no, vaccination_status, vaccine_date, vaccine_brand, image,
            verification_status, residency_status, date_added,
            notify_document_requests, notify_court_reservations, notify_announcements, notify_announcements_email
     FROM resident_records WHERE id = ? AND archive IS NULL'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$resident = $stmt->fetch();

if (!$resident) {
    http_response_code(404);
    die('We could not load your profile. Please log in again.');
}

// vaccination_status is a plain INT with no lookup table in the schema (same placeholder mapping as
// modules/admin/residents/_form.php; confirm the real category set with the adviser before defense).
$vaccination_labels = ['0' => 'Not Vaccinated', '1' => 'Partially Vaccinated', '2' => 'Fully Vaccinated', '3' => 'Fully Vaccinated + Booster'];
$resident['vaccination_status_label'] = $vaccination_labels[(string) $resident['vaccination_status']] ?? null;

$tab = $_GET['tab'] ?? 'details';
if (!in_array($tab, ['details', 'notifications', 'signin'], true)) {
    $tab = 'details';
}
$self = BASE_URL . '/modules/resident/profile/index.php';

$status = (string) ($resident['verification_status'] ?? '');
$status_class = [
    VERIFICATION_VERIFIED => 'ok',
    VERIFICATION_PENDING  => 'warn',
    VERIFICATION_REJECTED => 'bad',
][$status] ?? 'muted';
$full_name = trim(preg_replace('/\s+/', ' ', $resident['firstname'] . ' ' . $resident['midname'] . ' ' . $resident['lastname']));

$message = get_message();

$initials = mb_strtoupper(mb_substr((string) $resident['firstname'], 0, 1) . mb_substr((string) $resident['lastname'], 0, 1));

require_once __DIR__ . '/../../../includes/profile-ui.php';
$render_group = static fn (string $title, array $fields, bool $sensitive = false, array $links = []) => render_profile_group($title, $fields, $sensitive, $links);

$page_title = 'My Profile | ' . BARANGAY_NAME;
$active = 'profile';
require __DIR__ . '/../portal/partials/header.php';
?>

<link rel="stylesheet" href="<?= esc(BASE_URL) ?>/assets/css/profile.css">

<div class="profile-wrap">

    <div class="page-header">
        <h1>My Profile</h1>
    </div>

    <div class="profile-head">
        <?php if ($own_photo = resident_photo_data_uri($resident['image'] ?? null)): ?>
            <img class="profile-photo" src="<?= esc($own_photo) ?>" alt="">
        <?php else: ?>
            <div class="profile-initials" aria-hidden="true"><?= esc($initials) ?></div>
        <?php endif; ?>
        <div>
            <h2><?= esc($full_name) ?></h2>
            <div class="profile-head-line">
                <span class="profile-chip profile-chip--<?= esc($status_class) ?>"><?= esc($status !== '' ? $status : 'Unknown') ?></span>
                <span class="profile-dot">@<?= esc($resident['username'] ?? '') ?></span>
                <?php if ($resident['date_added']): ?>
                    <span class="profile-dot">Member since <?= esc(format_date($resident['date_added'], 'F Y')) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <nav class="page-tabs" aria-label="My Profile">
        <a href="<?= esc($self) ?>?tab=details" class="page-tab<?= $tab === 'details' ? ' is-active" aria-current="page' : '' ?>">My Details</a>
        <a href="<?= esc($self) ?>?tab=notifications" class="page-tab<?= $tab === 'notifications' ? ' is-active" aria-current="page' : '' ?>">Notifications</a>
        <a href="<?= esc($self) ?>?tab=signin" class="page-tab<?= $tab === 'signin' ? ' is-active" aria-current="page' : '' ?>">Security</a>
    </nav>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'error' ?>"><?= esc($message['text']) ?></div>
    <?php endif; ?>

    <?php if ($tab === 'details'): ?>

        <?php
        $render_group('Contact', [
            'Email' => $resident['email'] ?? '',
            'Phone number' => $resident['contact_no'] ?? '',
        ], false, [
            'Email' => $self . '?tab=signin#change-email',
            'Phone number' => $self . '?tab=signin#change-phone',
        ]);
        $render_group('Personal information', [
            'Date of birth' => $resident['dob'] ? format_date($resident['dob'], 'M d, Y') : '',
            'Gender' => $resident['gender'] ?? '',
            'Civil status' => $resident['civil_status'] ?? '',
            'Religion' => $resident['religion'] ?? '',
            'Nationality' => $resident['nationality'] ?? '',
            'Place of birth' => pob_format($resident['pob_city'] ?? null, $resident['pob_province'] ?? null),
        ]);
        $render_group('Residency', [
            'Sitio' => $resident['sitio'] ?? '',
            'House number' => $resident['house_no'] ?? '',
            'Residency status' => $resident['residency_status'] ?? '',
            'Occupation' => $resident['occupation'] ?? '',
        ]);
        $render_group('Government ID and voting', [
            'National ID number' => $resident['national_id_no'] ?? '',
            'Voter status' => $resident['voter_status'] ?? '',
            'Precinct number' => $resident['precinct_no'] ?? '',
        ], true);
        $render_group('Health', [
            'Vaccination status' => $resident['vaccination_status_label'] ?? '',
            'Latest dose' => !empty($resident['vaccine_date']) ? format_date($resident['vaccine_date']) : '',
            'Vaccine brand' => $resident['vaccine_brand'] ?? '',
        ], true);
        ?>

        <script>
            (function () {
                var MASK = '••••••••';
                document.querySelectorAll('[data-reveal]').forEach(function (btn) {
                    var group = btn.closest('.profile-group');
                    var values = group.querySelectorAll('[data-real]');
                    var timer = null;
                    function hide() {
                        clearTimeout(timer);
                        values.forEach(function (v) { v.textContent = MASK; });
                        btn.textContent = 'Show details';
                        btn.setAttribute('aria-pressed', 'false');
                    }
                    btn.addEventListener('click', function () {
                        if (btn.getAttribute('aria-pressed') === 'true') { hide(); return; }
                        values.forEach(function (v) { v.textContent = v.dataset.real; });
                        btn.textContent = 'Hide details';
                        btn.setAttribute('aria-pressed', 'true');
                        timer = setTimeout(hide, 15000);
                    });
                });
            })();
        </script>

    <?php elseif ($tab === 'notifications'): ?>

        <section class="profile-card">
            <div class="profile-card-head">Notification preferences</div>
            <div class="profile-card-body">
            <p class="profile-card-intro">Choose how you would like to be notified. Announcements and updates always appear on this portal.</p>
            <?php if (!sms_enabled()): ?>
                <p class="alert alert-info">SMS notifications are currently turned off by the barangay. Your choices below are saved and apply once they're back on.</p>
            <?php endif; ?>
            <form method="post" action="controller.php" id="prefs-form" data-warn-unsaved>
                <?= csrf_input() ?>

                <div class="prefs-title">Text messages (SMS)</div>
                <div class="prefs-group">
                    <label class="toggle-wrapper" for="notify_document_requests">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_document_requests" name="notify_document_requests" value="1" <?= $resident['notify_document_requests'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Document requests</strong>
                            <small>Text me about my document requests</small>
                        </span>
                        <span class="toggle-state" aria-hidden="true"></span>
                    </label>
                    <label class="toggle-wrapper" for="notify_court_reservations">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_court_reservations" name="notify_court_reservations" value="1" <?= $resident['notify_court_reservations'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Court reservations</strong>
                            <small>Text me when my reservation is changed or cancelled</small>
                        </span>
                        <span class="toggle-state" aria-hidden="true"></span>
                    </label>
                    <label class="toggle-wrapper" for="notify_announcements">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_announcements" name="notify_announcements" value="1" <?= $resident['notify_announcements'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Announcements</strong>
                            <small>Text me urgent announcements only</small>
                        </span>
                        <span class="toggle-state" aria-hidden="true"></span>
                    </label>
                </div>

                <div class="prefs-title">Email</div>
                <div class="prefs-group">
                    <label class="toggle-wrapper" for="notify_announcements_email">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_announcements_email" name="notify_announcements_email" value="1" <?= $resident['notify_announcements_email'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Announcements</strong>
                            <small>Email me announcements the barangay chooses to send out</small>
                        </span>
                        <span class="toggle-state" aria-hidden="true"></span>
                    </label>
                </div>

                <div class="prefs-save">
                    <button type="submit" class="btn btn-primary" id="prefs-save" disabled>Save preferences</button>
                    <span class="prefs-hint" id="prefs-hint" aria-live="polite">No changes yet.</span>
                </div>
            </form>
            <script>
                (function () {
                    var form = document.getElementById('prefs-form');
                    var save = document.getElementById('prefs-save');
                    var hint = document.getElementById('prefs-hint');
                    var boxes = form.querySelectorAll('input[type="checkbox"]');
                    var start = Array.prototype.map.call(boxes, function (b) { return b.checked; });
                    function sync() {
                        var changed = false;
                        boxes.forEach(function (b, i) {
                            if (b.checked !== start[i]) { changed = true; }
                            b.closest('.toggle-wrapper').querySelector('.toggle-state').textContent = b.checked ? 'On' : 'Off';
                        });
                        save.disabled = !changed;
                        hint.textContent = changed ? 'You have unsaved changes.' : 'No changes yet.';
                    }
                    boxes.forEach(function (b) { b.addEventListener('change', sync); });
                    sync();
                })();
            </script>
            </div>
        </section>

    <?php else: ?>

        <?php render_profile_security($resident['email'] ?? '', $resident['contact_no'] ?? '', 'Barangay text messages and login codes by SMS go to this number.'); ?>

        <?php render_trusted_devices_section($pdo, 'resident', (int) $_SESSION['user_id'], 'controller.php'); ?>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
