<?php
/** Peso amounts are DECIMAL(10,2) in the database and whole centavos (int) in arithmetic and PayMongo payloads. */

/** Parses "1,250.50" style input into centavos, or null when it is not a plain amount with at most two decimals. */
function money_parse(string $raw): ?int
{
    $raw = trim(str_replace(',', '', $raw));
    if (!preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $raw, $m)) {
        return null;
    }
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
}

/** Converts a DECIMAL value read from the database (string or float) to centavos without float drift. */
function money_to_centavos(string|int|float|null $amount): int
{
    return (int) round(((float) $amount) * 100);
}

/** Centavos as a plain "1250.50" string for DECIMAL columns and form values. */
function money_string(int $centavos): string
{
    $sign = $centavos < 0 ? '-' : '';
    $c = abs($centavos);
    return $sign . intdiv($c, 100) . '.' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
}

/** Display form "1,250.50" (no symbol). */
function peso_plain(string|int|float|null $amount): string
{
    return number_format(money_to_centavos($amount) / 100, 2);
}

/** Display form with the peso sign, for HTML text (escaped) and plain text. */
function peso(string|int|float|null $amount): string
{
    return '₱' . peso_plain($amount);
}
