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
require_once __DIR__ . '/../../../includes/barangay-settings.php';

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
$status_color = [
    VERIFICATION_VERIFIED => 'var(--color-success)',
    VERIFICATION_PENDING  => 'var(--color-warning)',
    VERIFICATION_REJECTED => 'var(--color-danger)',
][$status] ?? 'var(--color-text-light)';
$full_name = trim(preg_replace('/\s+/', ' ', $resident['firstname'] . ' ' . $resident['midname'] . ' ' . $resident['lastname']));

$message = get_message();

/** One label and value. A blank value reads "Not provided"; $mask hides a sensitive value until tapped. */
$show = static function (string $label, ?string $value, bool $mask = false): void {
    $value = trim((string) $value);
    ?>
    <div class="profile-info-item">
        <div class="profile-info-label"><?= esc($label) ?></div>
        <?php if ($value === ''): ?>
            <div class="profile-info-placeholder">Not provided</div>
        <?php elseif ($mask): ?>
            <div class="profile-info-value">
                <button type="button" class="pv-toggle" data-reveal="<?= esc($value) ?>" aria-pressed="false">Show</button>
                <span data-reveal-text>&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
            </div>
        <?php else: ?>
            <div class="profile-info-value"><?= esc($value) ?></div>
        <?php endif; ?>
    </div>
    <?php
};

$page_title = 'My Profile | ' . BARANGAY_NAME;
$active = 'profile';
require __DIR__ . '/../portal/partials/header.php';
?>

<style>
    .profile-wrap { max-width: 920px; margin: 0 auto; }

    .profile-head {
        display: flex;
        align-items: center;
        gap: var(--spacing-24);
        margin-bottom: var(--spacing-24);
        padding: var(--spacing-24);
        background: var(--color-surface);
        border-radius: var(--border-radius-lg);
        box-shadow: var(--shadow-sm);
    }
    .profile-head .profile-photo { margin: 0; flex: 0 0 auto; }
    .profile-head h2 { margin: 0 0 var(--spacing-4); }
    .profile-meta { color: var(--color-text-light); font-size: var(--font-size-small); margin: var(--spacing-4) 0 0; }
    .profile-status { margin-right: var(--spacing-8); }

    .profile-note { color: var(--color-text-light); font-size: var(--font-size-small); margin: 0 0 var(--spacing-16); }

    .profile-group {
        margin-bottom: var(--spacing-12);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-md);
        background: var(--color-surface);
    }
    .profile-group > summary {
        display: flex;
        align-items: center;
        min-height: 44px;
        padding: var(--spacing-8) var(--spacing-16);
        cursor: pointer;
        font-weight: var(--font-weight-bold);
    }
    .profile-group[open] > summary { border-bottom: 1px solid var(--color-border); }
    .profile-group-body { padding: var(--spacing-16); }

    .profile-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: var(--spacing-16) var(--spacing-32);
    }
    .profile-info-item { display: flex; flex-direction: column; }
    .profile-info-label {
        font-size: var(--font-size-small);
        text-transform: uppercase;
        color: var(--color-text-light);
        font-weight: var(--font-weight-bold);
        margin-bottom: var(--spacing-4);
        letter-spacing: 0.3px;
    }
    .profile-info-value { color: var(--color-text); word-break: break-word; }
    .profile-info-placeholder { color: var(--color-text-light); font-style: italic; }

    .pv-toggle {
        min-width: 56px;
        margin-right: var(--spacing-8);
        padding: var(--spacing-4) var(--spacing-8);
        min-height: 32px;
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius-sm);
        background: var(--color-surface-2);
        color: var(--color-text);
        font-size: var(--font-size-small);
        cursor: pointer;
    }

    .prefs-group { display: flex; flex-direction: column; gap: var(--spacing-12); margin-bottom: var(--spacing-24); }
    .prefs-title {
        margin: var(--spacing-16) 0 var(--spacing-8);
        font-size: var(--font-size-small);
        font-weight: var(--font-weight-bold);
        color: var(--color-text-light);
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .prefs-title:first-of-type { margin-top: 0; }

    .toggle-wrapper {
        display: flex;
        align-items: center;
        gap: var(--spacing-16);
        padding: var(--spacing-12) var(--spacing-16);
        min-height: 56px;
        background-color: var(--color-surface-2);
        border-radius: var(--border-radius-md);
        border: 1px solid var(--color-border);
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
        width: 100%;
        height: 100%;
        background-color: var(--color-border);
        border-radius: 14px;
        transition: background-color 0.3s ease;
        pointer-events: none;
    }
    .toggle-switch::after {
        content: '';
        position: absolute;
        width: 24px;
        height: 24px;
        background-color: var(--color-white);
        border-radius: 50%;
        left: 2px;
        transition: left 0.3s ease;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
        pointer-events: none;
    }
    .toggle-switch:has(input[type="checkbox"]:checked)::before { background-color: var(--color-success); }
    .toggle-switch:has(input[type="checkbox"]:checked)::after { left: calc(100% - 26px); }
    .toggle-switch:has(input[type="checkbox"]:focus-visible)::before {
        outline: 2px solid var(--color-primary-light);
        outline-offset: 2px;
    }

    .toggle-label { flex: 1; }
    .toggle-label strong { display: block; color: var(--color-text); font-weight: var(--font-weight-bold); margin-bottom: 2px; }
    .toggle-label small { display: block; color: var(--color-text-light); font-size: var(--font-size-small); }

    .signin-fold { border: 1px solid var(--color-border); border-radius: var(--border-radius-md); background: var(--color-surface); margin-bottom: var(--spacing-12); }
    .signin-fold > summary { cursor: pointer; padding: var(--spacing-12) var(--spacing-16); min-height: 44px; font-weight: var(--font-weight-bold); }
    .signin-fold[open] > summary { border-bottom: 1px solid var(--color-border); }
    .signin-fold-body { padding: var(--spacing-16); max-width: 460px; }

    @media (max-width: 600px) {
        .profile-head { flex-direction: column; text-align: center; padding: var(--spacing-16); }
        .profile-info-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="profile-wrap">

    <div class="page-header">
        <h1>My Profile</h1>
    </div>

    <div class="profile-head">
        <?php if (!empty($resident['image'])): ?>
            <img class="profile-photo" src="<?= esc(BASE_URL . '/uploads/' . $resident['image']) ?>" alt="">
        <?php else: ?>
            <div class="profile-photo" aria-hidden="true"></div>
        <?php endif; ?>
        <div>
            <h2><?= esc($full_name) ?></h2>
            <div>
                <span class="badge profile-status" style="background-color:<?= $status_color ?>;"><?= esc($status !== '' ? $status : 'Unknown') ?></span>
                <span class="profile-meta">@<?= esc($resident['username'] ?? '') ?></span>
            </div>
            <p class="profile-meta">Member since <?= $resident['date_added'] ? esc(format_date($resident['date_added'], 'F Y')) : '' ?></p>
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

        <p class="profile-note">
            These details come from your verified record, so they cannot be edited here. To correct something, visit the
            Barangay Hall (<?= esc(barangay_setting('office_hours')) ?>).
        </p>

        <details class="profile-group" open>
            <summary>Identity &amp; Contact</summary>
            <div class="profile-group-body">
                <div class="profile-info-grid">
                    <?php
                    $show('Full Name', $full_name);
                    $show('Username', $resident['username'] ?? '');
                    $show('Email', $resident['email'] ?? '');
                    $show('Phone Number', $resident['contact_no'] ?? '');
                    ?>
                </div>
            </div>
        </details>

        <details class="profile-group" open>
            <summary>Personal Information</summary>
            <div class="profile-group-body">
                <div class="profile-info-grid">
                    <?php
                    $show('Date of Birth', $resident['dob'] ? format_date($resident['dob'], 'M d, Y') : '');
                    $show('Gender', $resident['gender'] ?? '');
                    $show('Civil Status', $resident['civil_status'] ?? '');
                    $show('Religion', $resident['religion'] ?? '');
                    $show('Nationality', $resident['nationality'] ?? '');
                    $show('Place of Birth', pob_format($resident['pob_city'] ?? null, $resident['pob_province'] ?? null));
                    ?>
                </div>
            </div>
        </details>

        <details class="profile-group" open>
            <summary>Residency</summary>
            <div class="profile-group-body">
                <div class="profile-info-grid">
                    <?php
                    $show('Sitio', $resident['sitio'] ?? '');
                    $show('House Number', $resident['house_no'] ?? '');
                    $show('Residency Status', $resident['residency_status'] ?? '');
                    $show('Occupation', $resident['occupation'] ?? '');
                    ?>
                </div>
            </div>
        </details>

        <details class="profile-group" open>
            <summary>ID, Voter &amp; Health</summary>
            <div class="profile-group-body">
                <p class="profile-note">Hidden by default so others nearby cannot read them. Tap Show to reveal a value for a few seconds.</p>
                <div class="profile-info-grid">
                    <?php
                    $show('National ID Number', $resident['national_id_no'] ?? '', true);
                    $show('Voter Status', $resident['voter_status'] ?? '', true);
                    $show('Precinct Number', $resident['precinct_no'] ?? '', true);
                    $show('Vaccination Status', $resident['vaccination_status_label'] ?? '', true);
                    $show('Latest Dose', !empty($resident['vaccine_date']) ? format_date($resident['vaccine_date']) : '');
                    $show('Vaccine Brand', $resident['vaccine_brand'] ?? '');
                    ?>
                </div>
            </div>
        </details>

        <script>
            (function () {
                // On a phone, keep only the first group open so the page is not one long scroll.
                if (window.matchMedia('(max-width: 640px)').matches) {
                    document.querySelectorAll('.profile-group').forEach(function (g, i) { if (i > 0) { g.open = false; } });
                }
                var MASK = '••••••••';
                document.querySelectorAll('[data-reveal]').forEach(function (btn) {
                    var text = btn.parentElement.querySelector('[data-reveal-text]');
                    var timer = null;
                    function hide() {
                        clearTimeout(timer);
                        text.textContent = MASK;
                        btn.textContent = 'Show';
                        btn.setAttribute('aria-pressed', 'false');
                    }
                    btn.addEventListener('click', function () {
                        if (btn.getAttribute('aria-pressed') === 'true') { hide(); return; }
                        text.textContent = btn.dataset.reveal;
                        btn.textContent = 'Hide';
                        btn.setAttribute('aria-pressed', 'true');
                        timer = setTimeout(hide, 15000);
                    });
                });
            })();
        </script>

    <?php elseif ($tab === 'notifications'): ?>

        <div class="section">
            <h2>Notification Preferences</h2>
            <p class="text-muted" style="margin-bottom: var(--spacing-24);">Choose how you'd like to be notified. Announcements and updates always appear on this portal.</p>
            <?php if (!sms_enabled()): ?>
                <p class="text-muted" style="margin-bottom: var(--spacing-24);">SMS notifications are currently turned off by the barangay. Your choices below are saved and apply once they're back on.</p>
            <?php endif; ?>
            <form method="post" action="controller.php">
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
                    </label>
                    <label class="toggle-wrapper" for="notify_court_reservations">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_court_reservations" name="notify_court_reservations" value="1" <?= $resident['notify_court_reservations'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Court reservations</strong>
                            <small>Text me when my reservation is changed or cancelled</small>
                        </span>
                    </label>
                    <label class="toggle-wrapper" for="notify_announcements">
                        <span class="toggle-switch">
                            <input type="checkbox" id="notify_announcements" name="notify_announcements" value="1" <?= $resident['notify_announcements'] ? 'checked' : '' ?>>
                        </span>
                        <span class="toggle-label">
                            <strong>Announcements</strong>
                            <small>Text me urgent announcements only</small>
                        </span>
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
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Save Preferences</button>
                </div>
            </form>
        </div>

    <?php else: ?>

        <?php $email_pending = recovery_email_pending((int) $_SESSION['user_id']); ?>
        <div class="section" id="sign-in-details">
            <h2>Sign-in Details</h2>
            <p class="text-muted" style="margin-bottom: var(--spacing-16);">
                Your email address is <strong><?= esc($resident['email'] ?? '') ?></strong>. We use it for login codes and payment acknowledgements.
                Changing your password or email signs out your remembered devices and sends a security notice to your old email address.
            </p>

            <details class="signin-fold" id="change-password">
                <summary>Change password</summary>
                <div class="signin-fold-body">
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
                <summary>Change email address</summary>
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
                        <form method="post" action="account.php" autocomplete="off">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="email_send">
                            <div class="form-group">
                                <label for="new_email">New email address</label>
                                <input type="email" id="new_email" name="new_email" class="form-input" maxlength="100" autocomplete="email" required>
                                <span class="form-help">We'll send a code to this address. Your email only changes once you enter it.</span>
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
