<?php
/** The blotter filing fee (Fees & Validity, setting blotter_fee), paid by the complainant at the counter. Defense panel G10. */

require_once __DIR__ . '/barangay-settings.php';
require_once __DIR__ . '/money.php';

function blotter_fee_centavos(): int
{
    return money_parse((string) barangay_setting('blotter_fee')) ?? 0;
}
