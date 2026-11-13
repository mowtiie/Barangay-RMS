<?php
/** Small display helpers shared by the resident announcement pages. */

/** The date as a small line of text, for cards that have no picture. */
function announcement_date_chip(?string $date): string
{
    if (empty($date)) {
        return '';
    }
    $ts = strtotime($date);
    return '<time class="announcement-date-chip" datetime="' . esc(date('Y-m-d', $ts)) . '">' . esc(date('M j, Y', $ts)) . '</time>';
}

/** A calendar-tile date (month, day, year) with the full date for screen readers. */
function announcement_date_badge(?string $date): string
{
    if (empty($date)) {
        return '';
    }
    $ts = strtotime($date);
    return '<time class="announcement-date" datetime="' . esc(date('Y-m-d', $ts)) . '">'
        . '<span class="announcement-date__month" aria-hidden="true">' . esc(date('M', $ts)) . '</span>'
        . '<span class="announcement-date__day" aria-hidden="true">' . esc(date('j', $ts)) . '</span>'
        . '<span class="announcement-date__year" aria-hidden="true">' . esc(date('Y', $ts)) . '</span>'
        . '<span class="sr-only">' . esc(date('F j, Y', $ts)) . '</span>'
        . '</time>';
}
