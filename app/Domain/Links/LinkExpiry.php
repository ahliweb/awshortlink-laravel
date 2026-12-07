<?php

declare(strict_types=1);

namespace App\Domain\Links;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Link expiry input from the admin panel (REQ-007, UI-003 create form, UI-007 review queue, DEC-024).
 *
 * Admin forms submit a calendar date (`<input type="date">`, `YYYY-MM-DD`). The link stays valid for that
 * whole day in WIB and expires at 23:59:59 Asia/Jakarta. A date is accepted only while that moment is
 * still in the future, so "today" is valid until the end of the day and past dates are refused.
 * The resolver already enforces `links.expires_at` (`ALG-003`); this class only normalises input.
 */
final class LinkExpiry
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Converts a WIB calendar date to the end-of-day expiry timestamp.
     *
     * @return string|null ISO-8601 timestamp with offset (e.g. `2026-12-31T23:59:59+07:00`), or null when the
     *                     input is not a real `YYYY-MM-DD` date or that day has already ended in WIB
     */
    public static function fromWibDate(string $date, ?DateTimeImmutable $now = null): ?string
    {
        $date = trim($date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        $tz = new DateTimeZone(self::TIMEZONE);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
        // Rejects overflowing dates such as 2026-02-30 (PHP would roll them into March).
        if ($day === false || $day->format('Y-m-d') !== $date) {
            return null;
        }
        $end = $day->setTime(23, 59, 59);
        if ($end <= ($now ?? new DateTimeImmutable('now', $tz))) {
            return null;
        }

        return $end->format(DATE_ATOM);
    }

    /**
     * True when `$timestamp` is a parseable timestamp strictly after now. Used by the domain service as a
     * second check, independent of the form helper above.
     */
    public static function isFutureTimestamp(string $timestamp, ?DateTimeImmutable $now = null): bool
    {
        $timestamp = trim($timestamp);
        if ($timestamp === '') {
            return false;
        }
        try {
            $at = new DateTimeImmutable($timestamp, new DateTimeZone(self::TIMEZONE));
        } catch (Throwable) {
            return false;
        }

        return $at > ($now ?? new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)));
    }

    /** Today's date in WIB as `YYYY-MM-DD`, for the `min` attribute of the date inputs. */
    public static function todayWib(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /** Formats a stored `expires_at` for display, e.g. `31/12/2026 23.59 WIB`; empty string when unset or unparseable. */
    public static function formatWib(?string $timestamp): string
    {
        if ($timestamp === null || trim($timestamp) === '') {
            return '';
        }
        try {
            $at = (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone(self::TIMEZONE));
        } catch (Throwable) {
            return '';
        }

        return $at->format('d/m/Y H.i') . ' WIB';
    }

    /** A stored `expires_at` as a WIB calendar date (`YYYY-MM-DD`) for a date input; empty string when unset or unparseable. */
    public static function toWibDate(?string $timestamp): string
    {
        if ($timestamp === null || trim($timestamp) === '') {
            return '';
        }
        try {
            return (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        } catch (Throwable) {
            return '';
        }
    }

    /** True when `$date` (`YYYY-MM-DD`) is the WIB calendar day of the stored `$currentTimestamp` (an unchanged form value). */
    public static function isSameWibDate(?string $currentTimestamp, string $date): bool
    {
        $current = self::toWibDate($currentTimestamp);

        return $current !== '' && $current === trim($date);
    }

    /**
     * Edit-form expiry rule for an existing link (DEC-024 follow-up, TST-EXP-002).
     *
     * Only a link that is active or suspended AND whose current destination is high-risk is restricted:
     * its expiry may be moved earlier (or kept), never removed, and only a reviewer may extend it.
     * Drafts, pending links and low/medium-risk links may take any valid future date or none.
     *
     * @param string      $status         current link status
     * @param string|null $currentRisk    risk class of the link's current destination (null when it has none)
     * @param string|null $currentExpiry  stored `expires_at` (null when none)
     * @param string|null $newExpiry      requested expiry timestamp (already validated as future), null = clear
     * @param bool        $mayExtend      actor holds `links.approve` and is not the proposer of the current destination
     * @return string `ok`, `clear` (removal refused) or `extend` (extension refused)
     */
    public static function editDecision(string $status, ?string $currentRisk, ?string $currentExpiry, ?string $newExpiry, bool $mayExtend): string
    {
        if ($currentRisk !== 'high' || !in_array($status, ['active', 'suspended'], true)) {
            return 'ok';
        }
        if ($newExpiry === null) {
            return 'clear';
        }
        if ($currentExpiry === null || trim($currentExpiry) === '') {
            return 'ok'; // adding an expiry only restricts the link
        }
        try {
            $tz = new DateTimeZone(self::TIMEZONE);
            $new = new DateTimeImmutable($newExpiry, $tz);
            $cur = new DateTimeImmutable($currentExpiry, $tz);
        } catch (Throwable) {
            return 'extend'; // fail closed
        }
        if ($new <= $cur) {
            return 'ok';
        }

        return $mayExtend ? 'ok' : 'extend';
    }
}
