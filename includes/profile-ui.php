<?php
/**
 * Pieces of My Profile that the resident portal and the staff pages share (assets/css/profile.css is the matching stylesheet).
 * The Security tab needs includes/account-recovery.php loaded.
 */

/**
 * One titled group. Fields with no value are not shown, they are listed in one line at the end. $sensitive
 * masks every value until the group's own button is pressed. $links maps a label to a "Change" link.
 *
 * @param array<string, ?string> $fields label => value
 * @param array<string, string>  $links
 */
function render_profile_group(string $title, array $fields, bool $sensitive = false, array $links = [], string $ask = 'Ask at the Barangay Hall to add'): void
{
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
                    <?= esc($ask) ?> <?= count($missing) > 1 ? 'them' : 'it' ?>.
                </p>
            <?php endif; ?>
        </div>
    </details>
    <?php
}

/** The Security tab's sign-in details card and the three change-it folds (password, email, phone), posting to account.php. */
function render_profile_security(string $email, string $phone, string $phone_intro): void
{
    $email_pending = recovery_email_pending((int) $_SESSION['user_id']);
    ?>
        <div id="sign-in-details">
            <section class="profile-card">
                <div class="profile-card-head">Sign-in details</div>
                <div class="profile-card-body">
                    <div class="profile-info-grid">
                        <div class="profile-info-item">
                            <div class="profile-info-label">Email</div>
                            <div class="profile-info-value"><?= esc($email) ?></div>
                        </div>
                        <div class="profile-info-item">
                            <div class="profile-info-label">Phone number</div>
                            <div class="profile-info-value"><?= esc($phone) ?></div>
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
                    <p class="signin-warn"><?= esc($phone_intro) ?> This signs out your remembered devices and sends a security notice to your email.</p>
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
    <?php
}
