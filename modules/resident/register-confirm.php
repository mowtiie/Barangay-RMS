<?php
/**
 * Step 2 of registration: the email code, asked after register.php accepted the form. The waiting details live in
 * the session (includes/resident-registration.php); the account is created only when the code is right.
 */

require_once __DIR__ . '/../../includes/init.php';

$pending = otp_enabled() ? register_pending_get() : null;
if (!$pending) {
    redirect(BASE_URL . '/modules/resident/register.php', 'Your registration expired. Please fill in the form again.', 'warning');
}

$notice = $pending['notice'] ?? '';
unset($_SESSION['reg_pending']['notice']);
$wait = otp_resend_wait($pdo, otp_register_key($pending['email']), 'email');

$page_title = 'Confirm your email | Barangay Balibago, Lian, Batangas';
$robots = 'noindex, nofollow';
require __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <h1>Confirm Your Email</h1>
    <p class="text-muted">One more step. Your registration is sent for review only after the code is confirmed.</p>
</div>

<div style="max-width:520px;margin:0 auto;">
    <?php if ($notice !== ''): ?>
        <div class="alert alert-error"><?= esc($notice) ?></div>
    <?php endif; ?>

    <p>
        We emailed a 6-digit code to <strong><?= esc(otp_mask_email($pending['email'])) ?></strong>. It expires in
        <?= OTP_TTL_MINUTES ?> minutes. Check your Spam or Promotions folder if you don't see it.
    </p>

    <form id="register-code-form" novalidate>
        <?= csrf_input() ?>
        <div class="form-group">
            <label for="code">6-digit code</label>
            <input type="text" id="code" name="code" class="form-input otp-input" inputmode="numeric"
                   autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
            <span class="form-help">The code is checked as soon as you enter the sixth digit.</span>
        </div>
    </form>
    <p class="email-confirm-status" id="code-status" role="status" aria-live="polite"></p>

    <p>
        <button type="button" class="btn btn-secondary" id="code-resend" disabled>Resend code</button>
        <span class="text-muted" id="code-countdown"></span>
    </p>
    <p><a href="register.php?restart=1">Wrong email or details? Start over</a></p>
</div>

<script>
(function () {
    var form = document.getElementById('register-code-form');
    var input = document.getElementById('code');
    var statusEl = document.getElementById('code-status');
    var resend = document.getElementById('code-resend');
    var countdown = document.getElementById('code-countdown');
    var csrf = form.querySelector('input[name="csrf_token"]').value;
    var endpoint = '<?= esc(BASE_URL) ?>/modules/resident/otp.php';
    var timer = null;
    var busy = false;

    function say(text, cls) {
        statusEl.textContent = text;
        statusEl.className = 'email-confirm-status' + (cls ? ' ' + cls : '');
    }
    function post(fields) {
        var body = new FormData();
        body.append('csrf_token', csrf);
        Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
        return fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    function wait(seconds) {
        clearInterval(timer);
        var left = seconds || 0;
        function tick() {
            if (left > 0) {
                resend.disabled = true;
                countdown.textContent = 'You can ask for a new code in ' + left + 's.';
                left -= 1;
            } else {
                clearInterval(timer);
                resend.disabled = false;
                countdown.textContent = '';
            }
        }
        tick();
        timer = setInterval(tick, 1000);
    }
    function restart(message) {
        say(message, 'is-error');
        input.disabled = true;
        resend.disabled = true;
    }

    input.addEventListener('input', function () {
        var digits = input.value.replace(/\D/g, '').slice(0, 6);
        if (input.value !== digits) {
            input.value = digits;
        }
        if (digits.length !== 6 || busy) {
            return;
        }
        busy = true;
        input.readOnly = true;
        post({ action: 'register_confirm', code: digits }).then(function (data) {
            if (data.ok) {
                window.location.href = data.redirect;
                return;
            }
            busy = false;
            input.readOnly = false;
            if (data.restart) {
                restart(data.error + ' Use "Start over" below.');
                return;
            }
            say(data.error, 'is-error');
            input.select();
            if (data.expired) {
                wait(0);
            }
        }).catch(function () {
            busy = false;
            input.readOnly = false;
            say('Something went wrong. Please check your connection and try again.', 'is-error');
        });
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); });

    resend.addEventListener('click', function () {
        resend.disabled = true;
        post({ action: 'register_resend' }).then(function (data) {
            if (data.restart) {
                restart(data.error + ' Use "Start over" below.');
                return;
            }
            say(data.ok ? data.message : data.error, data.ok ? '' : 'is-error');
            if (data.ok) {
                input.value = '';
                input.focus();
            }
            wait(data.resend_in || 0);
        }).catch(function () {
            say('Something went wrong. Please check your connection and try again.', 'is-error');
            wait(0);
        });
    });

    wait(<?= (int) $wait ?>);
})();
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
