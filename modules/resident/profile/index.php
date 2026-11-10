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

/**
 * One titled group. Fields with no value are not shown, they are listed in one line at the end. $sensitive
 * masks every value until the group's own button is pressed. $links maps a label to a "Change" link.
 *
 * @param array<string, ?string> $fields label => value
 * @param array<string, string>  $links
 */
$render_group = static function (string $title, array $fields, bool $sensitive = false, array $links = []): void {
    $filled = [];
    $missing = [];
    foreach ($fields as $label => $value) {
        $value = trim((string) $value);
        if ($value === '') {
            $missing[] = $label;
        } else {
            $filled[$label] = $value;
        }
    }
    $masked = $sensitive && $filled;
    ?>
    <details class="profile-group" open>
        <summary>
            <span class="profile-chevron" aria-hidden="true"></span>
            <?php if ($sensitive): ?>
                <svg class="profile-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <?php endif; ?>
            <?= esc($title) ?>
        </summary>
        <div class="profile-group-body">
            <?php if ($masked): ?>
                <div class="profile-reveal">
                    <button type="button" class="pv-toggle" data-reveal aria-pressed="false">Show details</button>
                    <span>Hidden so others nearby cannot read them. They hide again after 15 seconds.</span>
                </div>
            <?php endif; ?>
            <?php if ($filled): ?>
                <div class="profile-info-grid">
                    <?php foreach ($filled as $label => $value): ?>
                        <div class="profile-info-item">
                            <div class="profile-info-label"><?= esc($label) ?></div>
                            <div class="profile-info-value">
                                <?php if ($masked): ?>
                                    <span data-real="<?= esc($value) ?>">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                                <?php else: ?>
                                    <?= esc($value) ?>
                                <?php endif; ?>
                                <?php if (isset($links[$label])): ?><a href="<?= esc($links[$label]) ?>">Change</a><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($missing): ?>
                <p class="profile-missing">
                    Not on record: <?= esc(implode(', ', $missing)) ?>.
                    Ask at the Barangay Hall to add <?= count($missing) > 1 ? 'them' : 'it' ?>.
                </p>
            <?php endif; ?>
        </div>
    </details>
    <?php
};

$page_title = 'My Profile | ' . BARANGAY_NAME;
$active = 'profile';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .profile-wrap {
        --p-link: var(--color-primary);
        --p-btn: #047857;
        --p-border: #bcc5d3;
        --p-avatar-bg: #dbeafe;
        --p-avatar-fg: #1e3a8a;
        --p-shadow: 0 1px 3px rgba(15, 23, 42, 0.10), 0 1px 2px rgba(15, 23, 42, 0.06);
        max-width: 920px;
        margin: 0 auto;
    }
    :root[data-theme="dark"] .profile-wrap {
        --p-link: #7db4fb;
        --p-border: #3d5073;
        --p-avatar-bg: #1b3366;
        --p-avatar-fg: #bcd3ff;
        --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
    }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .profile-wrap {
            --p-link: #7db4fb;
            --p-border: #3d5073;
            --p-avatar-bg: #1b3366;
            --p-avatar-fg: #bcd3ff;
            --p-shadow: 0 1px 3px rgba(0, 0, 0, 0.5);
        }
    }

    .profile-head {
        display: flex;
        align-items: center;
        gap: var(--spacing-16);
        margin-bottom: var(--spacing-24);
        padding: var(--spacing-16) var(--spacing-24);
        background: var(--color-surface);
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--p-shadow);
    }
    .profile-head .profile-photo { width: 72px; height: 72px; margin: 0; flex: 0 0 auto; }
    .profile-initials {
        flex: 0 0 auto;
        display: grid;
        place-items: center;
        width: 72px;
        height: 72px;
        border-radius: 999px;
        background: var(--p-avatar-bg);
        color: var(--p-avatar-fg);
        font-size: 26px;
        font-weight: var(--font-weight-bold);
        letter-spacing: 0.5px;
    }
    .profile-head h2 { margin: 0; font-size: 20px; line-height: 1.25; }
    .profile-head-line { display: flex; align-items: center; flex-wrap: wrap; gap: var(--spacing-8); margin-top: 6px; color: var(--color-text-light); font-size: 14px; }
    .profile-head-line .profile-dot::before { content: ''; display: inline-block; width: 3px; height: 3px; margin-right: var(--spacing-8); border-radius: 50%; background: currentColor; vertical-align: middle; }
    .profile-chip {
        display: inline-flex;
        align-items: center;
        padding: 2px 10px;
        border: 1px solid transparent;
        border-radius: 999px;
        font-size: 13px;
        font-weight: var(--font-weight-bold);
        background: var(--color-surface-2);
        color: var(--color-text-light);
    }
    .profile-chip--ok { background: var(--alert-success-bg); color: var(--alert-success-text); border-color: var(--color-success); }
    .profile-chip--warn { background: var(--alert-warning-bg); color: var(--alert-warning-text); }
    .profile-chip--bad { background: var(--alert-error-bg); color: var(--alert-error-text); }

    .profile-wrap .page-tabs { margin-bottom: var(--spacing-24); }
    .profile-wrap .page-tab { display: inline-flex; align-items: center; min-height: 44px; }

    .profile-group {
        margin-bottom: var(--spacing-16);
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
        overflow: hidden;
    }
    .profile-group > summary {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        min-height: 52px;
        padding: var(--spacing-8) var(--spacing-16);
        background: var(--color-surface-2);
        cursor: pointer;
        list-style: none;
        font-size: 16px;
        font-weight: var(--font-weight-bold);
    }
    .profile-group > summary::-webkit-details-marker { display: none; }
    .profile-group[open] > summary { border-bottom: 1px solid var(--p-border); }
    .profile-group-body { padding: var(--spacing-16); }
    .profile-lock { flex: 0 0 auto; width: 16px; height: 16px; color: var(--color-text-light); }

    .profile-card {
        margin-bottom: var(--spacing-16);
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
        overflow: hidden;
    }
    .profile-card-head {
        display: flex;
        align-items: center;
        min-height: 52px;
        padding: var(--spacing-8) var(--spacing-16);
        background: var(--color-surface-2);
        border-bottom: 1px solid var(--p-border);
        font-size: 16px;
        font-weight: var(--font-weight-bold);
    }
    .profile-card-body { padding: var(--spacing-16); }
    .profile-card-intro { margin: 0 0 var(--spacing-16); font-size: 14px; line-height: 1.5; color: var(--color-text-light); }

    .profile-chevron {
        flex: 0 0 auto;
        width: 10px;
        height: 10px;
        margin: 0 4px 0 2px;
        border-right: 2px solid var(--color-text-light);
        border-bottom: 2px solid var(--color-text-light);
        transform: rotate(-45deg);
        transition: transform 0.15s;
    }
    .profile-group[open] > summary .profile-chevron { transform: rotate(45deg); }

    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: var(--spacing-16) var(--spacing-32);
    }
    .profile-info-item { min-width: 0; }
    .profile-info-label {
        font-size: 13px;
        text-transform: uppercase;
        color: var(--color-text-light);
        font-weight: var(--font-weight-bold);
        margin-bottom: 2px;
        letter-spacing: 0.3px;
    }
    .profile-info-value { display: flex; align-items: center; flex-wrap: wrap; gap: var(--spacing-8); font-size: 16px; color: var(--color-text); word-break: break-word; }
    .profile-info-value a { display: inline-flex; align-items: center; min-height: 44px; margin: -12px 0; padding: 0 4px; font-size: 14px; font-weight: 600; color: var(--p-link); }
    .profile-missing { display: flex; gap: var(--spacing-8); margin: var(--spacing-16) 0 0; font-size: 14px; color: var(--color-text-light); }
    .profile-missing::before { content: '\2013'; font-weight: var(--font-weight-bold); }
    .profile-group-body > .profile-missing:first-child { margin-top: 0; }

    .profile-reveal { display: flex; align-items: center; flex-wrap: wrap; gap: var(--spacing-12); margin-bottom: var(--spacing-16); font-size: 14px; color: var(--color-text-light); }
    .pv-toggle {
        min-height: 44px;
        padding: 0 18px;
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-sm);
        background: var(--color-surface);
        color: var(--color-text);
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
    }

    .prefs-group { display: flex; flex-direction: column; gap: var(--spacing-8); margin-bottom: var(--spacing-8); }
    .prefs-title {
        margin: var(--spacing-24) 0 var(--spacing-12);
        padding-top: var(--spacing-16);
        border-top: 1px solid var(--p-border);
        font-size: 15px;
        font-weight: var(--font-weight-bold);
        color: var(--color-text);
    }
    .prefs-title:first-of-type { margin-top: 0; padding-top: 0; border-top: 0; }

    .toggle-wrapper {
        display: flex;
        align-items: center;
        gap: var(--spacing-16);
        padding: var(--spacing-12) var(--spacing-16);
        min-height: 64px;
        background-color: var(--color-surface);
        border-radius: var(--border-radius-md);
        border: 1px solid var(--p-border);
        cursor: pointer;
        transition: background-color 0.2s ease, border-color 0.2s ease;
    }
    .toggle-wrapper:has(input:checked) {
        background-color: var(--alert-success-bg);
        border-color: var(--color-success);
    }

    .toggle-switch { position: relative; display: inline-flex; align-items: center; width: 48px; height: 28px; flex-shrink: 0; }
    .toggle-switch input[type="checkbox"] {
        position: absolute;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
        margin: 0;
        padding: 0;
        border: none;
        background: none;
    }
    /* pointer-events: none keeps the track and knob from swallowing clicks meant for the checkbox under them. */
    .toggle-switch::before {
        content: '';
        position: absolute;
        inset: 0;
        box-sizing: border-box;
        background-color: var(--color-surface);
        border: 2px solid var(--color-text-light);
        border-radius: 14px;
        transition: background-color 0.3s ease, border-color 0.3s ease;
        pointer-events: none;
    }
    .toggle-switch::after {
        content: '';
        position: absolute;
        top: 4px;
        left: 4px;
        width: 20px;
        height: 20px;
        background-color: var(--color-text-light);
        border-radius: 50%;
        transition: left 0.3s ease, background-color 0.3s ease;
        pointer-events: none;
    }
    .toggle-switch:has(input[type="checkbox"]:checked)::before { background-color: var(--p-btn); border-color: var(--p-btn); }
    .toggle-switch:has(input[type="checkbox"]:checked)::after { left: 24px; background-color: #fff; }
    .toggle-switch:has(input[type="checkbox"]:focus-visible)::before {
        outline: 2px solid var(--color-primary-light);
        outline-offset: 2px;
    }

    .toggle-label { flex: 1; min-width: 0; }
    .toggle-label strong { display: block; color: var(--color-text); font-weight: var(--font-weight-bold); margin-bottom: 2px; }
    .toggle-label small { display: block; color: var(--color-text); opacity: 0.8; font-size: 14px; }
    .toggle-state { flex: 0 0 auto; min-width: 28px; text-align: right; font-size: 14px; font-weight: var(--font-weight-bold); color: var(--color-text-light); }
    .toggle-wrapper:has(input:checked) .toggle-state { color: var(--alert-success-text); }

    .prefs-save { display: flex; align-items: center; flex-wrap: wrap; gap: var(--spacing-16); margin-top: var(--spacing-16); }
    .profile-wrap .btn-primary { background-color: var(--p-btn); border-color: var(--p-btn); }
    .prefs-save .btn { min-height: 44px; }
    .prefs-save .btn:disabled { opacity: 0.5; cursor: not-allowed; }
    .prefs-hint { font-size: 14px; color: var(--color-text-light); }

    .signin-fold {
        margin-bottom: var(--spacing-16);
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
        overflow: hidden;
    }
    .signin-fold > summary {
        display: flex;
        align-items: center;
        gap: var(--spacing-12);
        cursor: pointer;
        list-style: none;
        padding: var(--spacing-8) var(--spacing-16);
        min-height: 52px;
        background: var(--color-surface-2);
        font-size: 16px;
        font-weight: var(--font-weight-bold);
    }
    .signin-fold > summary::-webkit-details-marker { display: none; }
    .signin-fold[open] > summary { border-bottom: 1px solid var(--p-border); }
    .signin-fold[open] > summary .profile-chevron { transform: rotate(45deg); }
    .signin-fold-body { padding: var(--spacing-16); max-width: 520px; }

    .profile-wrap #remembered-devices {
        margin-bottom: var(--spacing-16);
        padding: 0;
        border: 1px solid var(--p-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
        box-shadow: var(--p-shadow);
        overflow: hidden;
    }
    .profile-wrap #remembered-devices > h2 {
        display: flex;
        align-items: center;
        min-height: 52px;
        margin: 0;
        padding: var(--spacing-8) var(--spacing-16);
        background: var(--color-surface-2);
        border-bottom: 1px solid var(--p-border);
        font-size: 16px;
    }
    .profile-wrap #remembered-devices > :not(h2) { margin-left: var(--spacing-16); margin-right: var(--spacing-16); }
    .profile-wrap #remembered-devices > h2 + * { margin-top: var(--spacing-16); }
    .profile-wrap #remembered-devices > :last-child { margin-bottom: var(--spacing-16); }
    .profile-wrap #remembered-devices > p { font-size: 14px; line-height: 1.5; }
    .signin-fold-body .form-input, .signin-fold-body .btn { min-height: 44px; }
    .signin-warn { margin: 0 0 var(--spacing-16); font-size: 14px; color: var(--color-text-light); line-height: 1.5; }

    @media (max-width: 600px) {
        .profile-head { padding: var(--spacing-16); }
        .profile-info-grid { grid-template-columns: 1fr; gap: var(--spacing-12); }
    }
</style>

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

        <?php $email_pending = recovery_email_pending((int) $_SESSION['user_id']); ?>
        <div id="sign-in-details">
            <section class="profile-card">
                <div class="profile-card-head">Sign-in details</div>
                <div class="profile-card-body">
                    <div class="profile-info-grid">
                        <div class="profile-info-item">
                            <div class="profile-info-label">Email</div>
                            <div class="profile-info-value"><?= esc($resident['email'] ?? '') ?></div>
                        </div>
                        <div class="profile-info-item">
                            <div class="profile-info-label">Phone number</div>
                            <div class="profile-info-value"><?= esc($resident['contact_no'] ?? '') ?></div>
                        </div>
                    </div>
                </div>
            </section>

            <details class="signin-fold" id="change-password">
                <summary><span class="profile-chevron" aria-hidden="true"></span>Change password</summary>
                <div class="signin-fold-body">
                    <p class="signin-warn">This signs out your remembered devices and sends a security notice to your email.</p>
                    <form method="post" action="account.php" autocomplete="off">
                        <?= csrf_input() ?>
                        <input type="hidden" name="action" value="change_password">
                        <div class="form-group">
                            <label for="current_password">Current password</label>
                            <input type="password" id="current_password" name="current_password" class="form-input" autocomplete="current-password" required>
                        </div>
                        <div class="form-group">
                            <label for="new_password">New password</label>
                            <input type="password" id="new_password" name="new_password" class="form-input" autocomplete="new-password" required>
                        </div>
                        <div class="form-group">
                            <label for="new_password_confirm">Confirm new password</label>
                            <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-input" autocomplete="new-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Change password</button>
                    </form>
                </div>
            </details>

            <details class="signin-fold" id="change-email" <?= $email_pending ? 'open' : '' ?>>
                <summary><span class="profile-chevron" aria-hidden="true"></span>Change email address</summary>
                <div class="signin-fold-body">
                    <?php if ($email_pending): ?>
                        <p>We emailed a 6-digit code to <strong><?= esc(otp_mask_email($email_pending['email'])) ?></strong>. Enter it to confirm the change. It expires in <?= OTP_TTL_MINUTES ?> minutes.</p>
                        <form method="post" action="account.php" autocomplete="off">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="email_verify">
                            <div class="form-group">
                                <label for="email_code">6-digit code</label>
                                <input type="text" id="email_code" name="code" class="form-input otp-input" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                            </div>
                            <button type="submit" class="btn btn-primary">Confirm new email</button>
                        </form>
                        <form method="post" action="account.php" style="margin-top: var(--spacing-12);">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="email_cancel">
                            <button type="submit" class="btn-link">Cancel this change</button>
                        </form>
                    <?php else: ?>
                        <p class="signin-warn">
                            We send a 6-digit code to the new address. Your email only changes once you enter it. This signs out your
                            remembered devices and sends a security notice to your old email address.
                        </p>
                        <form method="post" action="account.php" autocomplete="off">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="email_send">
                            <div class="form-group">
                                <label for="new_email">New email address</label>
                                <input type="email" id="new_email" name="new_email" class="form-input" maxlength="100" autocomplete="email" required>
                            </div>
                            <div class="form-group">
                                <label for="email_current_password">Current password</label>
                                <input type="password" id="email_current_password" name="current_password" class="form-input" autocomplete="current-password" required>
                            </div>
                            <button type="submit" class="btn btn-primary">Send code</button>
                        </form>
                    <?php endif; ?>
                </div>
            </details>

            <details class="signin-fold" id="change-phone">
                <summary><span class="profile-chevron" aria-hidden="true"></span>Change phone number</summary>
                <div class="signin-fold-body">
                    <p class="signin-warn">
                        Barangay text messages and login codes by SMS go to this number. This signs out your remembered devices
                        and sends a security notice to your email.
                    </p>
                    <form method="post" action="account.php" autocomplete="off">
                        <?= csrf_input() ?>
                        <input type="hidden" name="action" value="phone_change">
                        <div class="form-group">
                            <label for="new_phone">New phone number</label>
                            <input type="tel" id="new_phone" name="new_phone" class="form-input" inputmode="numeric" maxlength="20" placeholder="09171234567" autocomplete="tel" required>
                        </div>
                        <div class="form-group">
                            <label for="phone_current_password">Current password</label>
                            <input type="password" id="phone_current_password" name="current_password" class="form-input" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Save phone number</button>
                    </form>
                </div>
            </details>
            <script>
                (function () {
                    var target = location.hash ? document.querySelector(location.hash) : null;
                    if (target && target.tagName === 'DETAILS') { target.open = true; target.scrollIntoView(); }
                })();
            </script>
        </div>

        <?php render_trusted_devices_section($pdo, 'resident', (int) $_SESSION['user_id'], 'controller.php'); ?>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../portal/partials/footer.php'; ?>
