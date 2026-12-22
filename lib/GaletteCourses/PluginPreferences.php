<?php

/**
 * Copyright © 2026-2026 The Galette Team && The CCAG42 Team
 *
 * This file is part of Galette Courses plugin (https://github.com/Tezorc/galette-plugin-courses).
 *
 * Galette Courses Plugin is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Galette Courses Plugin is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Galette Courses Plugin. If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace GaletteCourses;

use Galette\Core\Db;
use Analog\Analog;
use Throwable;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class PluginPreferences
{
    public const TABLE = 'courses_preferences';

    public const NOTIFICATIONS_ENABLED = 'courses_notifications_enabled';
    public const CLOSURE_DATES       = 'courses_closure_dates';
    public const CRON_TOKEN          = 'courses_cron_token';
    public const TEST_EMAIL          = 'courses_test_email';
    public const WEEKLY_DIGEST_DAY   = 'courses_weekly_digest_day';
    public const INSTRUCTOR_GROUPS   = 'courses_instructor_groups';
    public const DAILY_HOUR          = 'courses_daily_hour';
    public const LAST_DAILY_RUN      = 'courses_last_daily_run';

    /** Hour the daily work starts from, when none is set (the cron URL used to be called at 03:15). */
    public const DEFAULT_DAILY_HOUR  = 6;

    /** @var array<string, string> */
    private array $prefs = [];

    private bool $loaded = false;

    public function __construct(
        private Db $zdb
    ) {
    }

    /**
     * Load all preferences from database
     */
    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        try {
            $select = $this->zdb->select(self::TABLE);
            $results = $this->zdb->execute($select);
            foreach ($results as $r) {
                $this->prefs[$r->pref_name] = $r->pref_value;
            }
        } catch (Throwable $e) {
            Analog::log(
                'Error loading courses preferences: ' . $e->getMessage(),
                Analog::ERROR
            );
        }
        $this->loaded = true;
    }

    /**
     * Get a preference value
     */
    public function get(string $name, string $default = ''): string
    {
        $this->load();
        return $this->prefs[$name] ?? $default;
    }

    /**
     * Set a preference value (insert or update)
     */
    public function set(string $name, string $value): bool
    {
        $this->load();
        try {
            if (array_key_exists($name, $this->prefs)) {
                $update = $this->zdb->update(self::TABLE);
                $update->set(['pref_value' => $value]);
                $update->where(['pref_name' => $name]);
                $this->zdb->execute($update);
            } else {
                $insert = $this->zdb->insert(self::TABLE);
                $insert->values([
                    'pref_name' => $name,
                    'pref_value' => $value,
                ]);
                $this->zdb->execute($insert);
            }
            $this->prefs[$name] = $value;
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'Error saving courses preference ' . $name . ': ' . $e->getMessage(),
                Analog::ERROR
            );
            return false;
        }
    }

    /**
     * Check if email notifications are enabled
     */
    public function isNotificationsEnabled(): bool
    {
        return $this->get(self::NOTIFICATIONS_ENABLED, '1') === '1';
    }

    /**
     * Return the test email address if set, or empty string.
     * When non-empty, all outgoing mails are redirected to this address.
     */
    public function getTestEmail(): string
    {
        return trim($this->get(self::TEST_EMAIL, ''));
    }

    /**
     * Get closure date ranges.
     * Each entry: ['from' => 'yyyy-mm-dd', 'to' => 'yyyy-mm-dd', 'label' => string]
     * The 'label' key may be missing on legacy data — callers must default to ''.
     *
     * @return array<array{from: string, to: string, label?: string}>
     */
    public function getClosureDates(): array
    {
        $json = $this->get(self::CLOSURE_DATES, '[]');
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        // Normalize: ensure 'label' key always present
        return array_map(static function (array $r): array {
            return [
                'from'  => (string)($r['from']  ?? ''),
                'to'    => (string)($r['to']    ?? ''),
                'label' => (string)($r['label'] ?? ''),
            ];
        }, $decoded);
    }

    /**
     * Save closure date ranges.
     *
     * @param array<array{from: string, to: string, label?: string}> $dates
     */
    public function setClosureDates(array $dates): bool
    {
        return $this->set(self::CLOSURE_DATES, json_encode($dates));
    }

    /**
     * Return the matching closure range for a given date, or null if none.
     * Used by RecurrenceHandler to create a cancelled session with the
     * closure label as cancellation comment.
     *
     * @return array{from: string, to: string, label: string}|null
     */
    public function getClosureForDate(string $date): ?array
    {
        foreach ($this->getClosureDates() as $range) {
            if ($date >= $range['from'] && $date <= $range['to']) {
                return $range;
            }
        }
        return null;
    }

    /**
     * Get the weekly member-digest day-of-week (1 = Monday … 7 = Sunday, ISO-8601).
     * Defaults to Monday. Anything outside [1, 7] falls back to 1.
     */
    public function getWeeklyDigestDay(): int
    {
        $raw = $this->get(self::WEEKLY_DIGEST_DAY, '1');
        $n   = (int)$raw;
        return ($n >= 1 && $n <= 7) ? $n : 1;
    }

    /**
     * Hour of the day (0..23) from which the `courses:daily` task of the
     * Galette cron command works: no email is sent before it.
     */
    public function getDailyHour(): int
    {
        $raw = $this->get(self::DAILY_HOUR, (string)self::DEFAULT_DAILY_HOUR);
        return ctype_digit($raw) && (int)$raw <= 23 ? (int)$raw : self::DEFAULT_DAILY_HOUR;
    }

    /**
     * Day (Y-m-d) of the last run of the `courses:daily` task, '' if none.
     */
    public function getLastDailyRun(): string
    {
        return $this->get(self::LAST_DAILY_RUN, '');
    }

    public function setLastDailyRun(string $day): bool
    {
        return $this->set(self::LAST_DAILY_RUN, $day);
    }

    /**
     * The Galette groups whose members are the instructors shown on the
     * instructor planning. Empty until staff choose them.
     *
     * @return int[]
     */
    public function getInstructorGroupIds(): array
    {
        return self::parseIds($this->get(self::INSTRUCTOR_GROUPS, ''));
    }

    /**
     * @param array<int|string> $groupIds
     */
    public function setInstructorGroupIds(array $groupIds): bool
    {
        return $this->set(self::INSTRUCTOR_GROUPS, implode(',', self::parseIds(implode(',', $groupIds))));
    }

    /**
     * Positive ids out of a comma-separated list, deduplicated and sorted.
     *
     * @return int[]
     */
    public static function parseIds(string $csv): array
    {
        $ids = [];
        foreach (explode(',', $csv) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int)$part > 0) {
                $ids[(int)$part] = (int)$part;
            }
        }
        sort($ids);
        return $ids;
    }

    /**
     * Get cron token (auto-generate if not set).
     */
    public function getCronToken(): string
    {
        $token = $this->get(self::CRON_TOKEN, '');
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            $this->set(self::CRON_TOKEN, $token);
        }
        return $token;
    }
}
