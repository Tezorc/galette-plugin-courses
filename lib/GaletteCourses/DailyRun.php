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

use Analog\Analog;
use Galette\Core\Db;
use Galette\Core\History;
use Galette\Core\Preferences;
use GaletteCourses\Entity\Event;
use GaletteCourses\Notification\CourseNotification;
use GaletteCourses\Recurrence\RecurrenceHandler;
use Throwable;

/**
 * The daily work of the plugin: generate the due sessions of recurring
 * events, send the daily digest of sessions waiting for an instructor, and
 * the weekly member digest on its day.
 *
 * Run by the `courses:daily` scheduled task of the Galette cron command
 * (Galette 2.0), and still by the token protected URL
 * /plugins/courses/cron/generate-sessions for instances that keep calling it.
 *
 * @author Team CCAG <contact@ccag42.org>
 */
class DailyRun
{
    public function __construct(
        private readonly Db $zdb,
        private readonly Preferences $preferences,
        private readonly History $history
    ) {
    }

    /**
     * @return array{
     *     created: int,
     *     report: list<string>,
     *     digest: array{recipients: int, sessions: int, errors: int},
     *     weekly: array{recipients: int, sessions: int, errors: int}|null
     * } weekly is null when today is not the configured day
     */
    public function run(PluginPreferences $pluginPrefs): array
    {
        $handler      = new RecurrenceHandler($this->zdb, $pluginPrefs);
        $notification = new CourseNotification(
            $this->zdb,
            $this->preferences,
            $pluginPrefs,
            new MemberPreferences($this->zdb),
            $this->history
        );

        $created = 0;
        $report  = [];
        foreach ($this->loadRecurringEvents() as $r) {
            $event    = new Event($this->zdb, $r);
            $sessions = $handler->generateSessions($event);
            $count    = count($sessions);
            if ($count === 0) {
                continue;
            }
            $created += $count;
            $report[] = $event->getName() . ': ' . $count . ' session(s) created';

            $this->history->add(
                _T('[Courses] Cron: sessions generated', 'courses'),
                HistoryLabel::join(
                    HistoryLabel::event($event),
                    sprintf(_T('%d session(s) created', 'courses'), $count)
                )
            );

            if ($pluginPrefs->isNotificationsEnabled()) {
                $notification->notifyNewSessions($event, $sessions);
            }
        }

        // New sessions were enqueued above: one sweep sends them all.
        $digest = $notification->sendDailyDigest();

        // Phase 59: weekly member digest on the configured day (ISO 1..7).
        $weekly = (int)date('N') === $pluginPrefs->getWeeklyDigestDay()
            ? $notification->sendWeeklyDigestMember()
            : null;

        Analog::log(
            'Courses daily run: ' . $created . ' session(s) created; digest '
            . $digest['recipients'] . ' email(s); weekly '
            . ($weekly !== null ? $weekly['recipients'] . ' email(s)' : 'skipped'),
            Analog::INFO
        );

        return ['created' => $created, 'report' => $report, 'digest' => $digest, 'weekly' => $weekly];
    }

    /**
     * Text summary, as the cron URL has always answered.
     *
     * @param array{
     *     created: int,
     *     report: list<string>,
     *     digest: array{recipients: int, sessions: int, errors: int},
     *     weekly: array{recipients: int, sessions: int, errors: int}|null
     * } $result
     */
    public static function summary(array $result): string
    {
        return '[' . date('Y-m-d H:i:s') . '] Auto-generation complete. '
            . $result['created'] . ' session(s) created.' . "\n"
            . implode("\n", $result['report']) . "\n"
            . sprintf(
                'Digest: %d email(s) sent, %d session(s) listed, %d error(s).',
                $result['digest']['recipients'],
                $result['digest']['sessions'],
                $result['digest']['errors']
            ) . "\n"
            . ($result['weekly'] !== null
                ? sprintf(
                    'Weekly member digest: %d email(s) sent, %d session(s) listed, %d error(s).',
                    $result['weekly']['recipients'],
                    $result['weekly']['sessions'],
                    $result['weekly']['errors']
                )
                : 'Weekly member digest: skipped (not the configured day).');
    }

    /**
     * @return iterable<\ArrayObject<string, mixed>>
     */
    private function loadRecurringEvents(): iterable
    {
        try {
            $select = $this->zdb->select(Event::TABLE);
            $select->where([
                'status'       => Event::STATUS_VALIDATED,
                'is_recurring' => 1,
            ]);
            return $this->zdb->execute($select);
        } catch (Throwable $e) {
            Analog::log('Courses daily run: error loading recurring events: ' . $e->getMessage(), Analog::ERROR);
            throw $e;
        }
    }
}
