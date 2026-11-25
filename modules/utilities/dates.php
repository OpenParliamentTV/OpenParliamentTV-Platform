<?php
/**
 * Formatting of stored content timestamps.
 *
 * Speech and session times are ISO 8601 strings that carry the UTC offset of the parliament they were recorded in ("2026-11-24T10:00:00+01:00"). They are printed in that offset, so the output is the local date and time the string itself states. PHP's default timezone and the viewer's timezone play no part, which is also what lets parliaments in different time zones share one instance.
 */

/**
 * Format a stored date or timestamp in the offset it carries.
 *
 * A value without an offset ("2017-10-24T09:09:04", "2021-10-26") is printed as written. A value ending in "Z" is printed in UTC.
 *
 * @param mixed  $value  The stored string.
 * @param string $format A date() format string.
 * @return string The formatted value, or '' when $value is empty or cannot be parsed.
 */
function optvFormatDate($value, string $format): string {
    static $utc = null;

    if (!is_string($value) || trim($value) === '') {
        return '';
    }

    if ($utc === null) {
        $utc = new DateTimeZone('UTC');
    }

    try {
        // The zone argument applies only when the value names no offset. Parsing and formatting then happen in the same fixed zone, which leaves the wall clock untouched.
        return (new DateTimeImmutable($value, $utc))->format($format);
    } catch (Exception $e) {
        return '';
    }
}
