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

namespace GaletteCourses\Entity;

use ArrayObject;
use Galette\Core\Db;
use Galette\Core\I18n;
use Analog\Analog;
use Laminas\Db\Sql\Expression;
use Throwable;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class Session
{
    public const TABLE = 'courses_sessions';
    public const PK = 'id_session';

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Keys returned by getClosedReason() -- see getClosedMessage(). */
    public const CLOSED_CANCELLED = 'cancelled';
    public const CLOSED_BY_MANAGER = 'closed';
    public const CLOSED_DEADLINE = 'deadline';
    public const CLOSED_PAST = 'past';
    public const CLOSED_SAME_DAY = 'same_day';

    public const CANCEL_REASONS = [
        'competition'       => 'Competition',
        'instructor_absent' => 'Instructor absent',
        'training'          => 'Training',
        'weather'           => 'Weather',
        'club_closure'      => 'Club closure',
        'other'             => 'Other',
    ];

    private int $id;
    private int $event_id;
    private string $session_date;
    private string $start_time;
    private string $end_time;
    private string $status = self::STATUS_OPEN;
    private ?int $max_capacity = null;
    private int $current_registrations = 0;
    private ?string $cancellation_reason = null;
    private ?string $cancellation_comment = null;

    private ?Event $event = null;

    /**
     * @param int|ArrayObject<string, int|string>|null $args
     */
    public function __construct(private Db $zdb, int|ArrayObject|null $args = null)
    {
        if (is_int($args)) {
            $this->load($args);
        } elseif ($args instanceof ArrayObject) {
            $this->loadFromRS($args);
        }
    }

    private function load(int $id): void
    {
        try {
            $select = $this->zdb->select(self::TABLE);
            $select->limit(1)->where([self::PK => $id]);
            $results = $this->zdb->execute($select);
            /** @var ArrayObject<string, int|string>|null $res */
            $res = $results->current();
            if ($res) {
                $this->loadFromRS($res);
            }
        } catch (Throwable $e) {
            Analog::log(
                'An error occurred loading session #' . $id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }
    }

    /**
     * @param ArrayObject<string, int|string> $rs
     */
    private function loadFromRS(ArrayObject $rs): void
    {
        $this->id = (int)$rs->{self::PK};
        $this->event_id = (int)$rs->event_id;
        $this->session_date = (string)$rs->session_date;
        $this->start_time = (string)$rs->start_time;
        $this->end_time = (string)$rs->end_time;
        $this->status = (string)$rs->status;
        $this->max_capacity = $rs->max_capacity !== null ? (int)$rs->max_capacity : null;
        $this->current_registrations = (int)$rs->current_registrations;
        $this->cancellation_reason = isset($rs->cancellation_reason) ? (string)$rs->cancellation_reason : null;
        $this->cancellation_comment = isset($rs->cancellation_comment) ? (string)$rs->cancellation_comment : null;
    }

    public function store(): bool
    {
        try {
            $values = [
                'event_id' => $this->event_id,
                'session_date' => $this->session_date,
                'start_time' => $this->start_time,
                'end_time' => $this->end_time,
                'status' => $this->status,
                'max_capacity' => $this->max_capacity,
                'current_registrations' => $this->current_registrations,
                'cancellation_reason' => $this->cancellation_reason,
                'cancellation_comment' => $this->cancellation_comment,
            ];

            if (isset($this->id) && $this->id > 0) {
                $update = $this->zdb->update(self::TABLE);
                $update->set($values)->where([self::PK => $this->id]);
                $this->zdb->execute($update);
            } else {
                $insert = $this->zdb->insert(self::TABLE);
                $insert->values($values);
                $add = $this->zdb->execute($insert);
                if (!$add->count() > 0) {
                    return false;
                }
                $this->id = $this->zdb->getLastGeneratedValue($this);
            }
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'An error occurred storing session: ' . $e->getMessage(),
                Analog::ERROR
            );
            throw $e;
        }
    }

    /**
     * Delete one or several sessions, for good.
     *
     * Every child table (registrations, waitlist, instructors, queued
     * notifications) carries `ON DELETE CASCADE` on `session_id`, so the single
     * DELETE below takes the whole subtree with it. Nothing is archived and no
     * one is notified — the callers are the super-admin-only routes, which warn
     * about exactly that before they fire.
     *
     * @param int[]|null $ids Sessions to delete; defaults to the loaded one
     */
    public function remove(?array $ids = null): bool
    {
        if ($ids === null) {
            if (!isset($this->id) || $this->id <= 0) {
                return false;
            }
            $ids = [$this->id];
        }

        if (empty($ids)) {
            return false;
        }

        try {
            $this->zdb->connection->beginTransaction();
            $delete = $this->zdb->delete(self::TABLE);
            $delete->where([self::PK => $ids]);
            $this->zdb->execute($delete);
            $this->zdb->connection->commit();

            Analog::log(
                'Session(s) #' . implode(', #', $ids) . ' deleted successfully.',
                Analog::INFO
            );
            return true;
        } catch (Throwable $e) {
            $this->zdb->connection->rollback();
            Analog::log(
                'Unable to delete session(s): ' . $e->getMessage(),
                Analog::ERROR
            );
            throw $e;
        }
    }

    /**
     * What deleting an event's upcoming sessions would take with it.
     *
     * "Upcoming" is `session_date >= today`, whatever the status: a cancelled
     * or closed session still occupies its (date, slot) key and would block the
     * regeneration, so it counts too. Returned before the delete so the
     * confirmation dialog can state the damage in figures, and again by the
     * purge itself so the flash message and the history entry agree.
     *
     * @return array{sessions: int, registrations: int, waitlist: int, instructors: int, ids: int[]}
     */
    public static function futureFootprintForEvent(Db $zdb, int $eventId): array
    {
        $footprint = [
            'sessions'      => 0,
            'registrations' => 0,
            'waitlist'      => 0,
            'instructors'   => 0,
            'ids'           => [],
        ];

        try {
            $select = $zdb->select(self::TABLE);
            $select->columns([self::PK]);
            $select->where(['event_id' => $eventId]);
            $select->where->greaterThanOrEqualTo('session_date', date('Y-m-d'));
            foreach ($zdb->execute($select) as $row) {
                $footprint['ids'][] = (int)$row->{self::PK};
            }
            $footprint['sessions'] = count($footprint['ids']);

            if ($footprint['sessions'] === 0) {
                return $footprint;
            }

            $footprint['registrations'] = self::countChildren(
                $zdb,
                Registration::TABLE,
                $footprint['ids'],
                Registration::STATUS_REGISTERED
            );
            $footprint['waitlist'] = self::countChildren($zdb, Waitlist::TABLE, $footprint['ids']);
            $footprint['instructors'] = self::countChildren($zdb, SessionInstructor::TABLE, $footprint['ids']);
        } catch (Throwable $e) {
            Analog::log(
                'Error measuring future sessions of event #' . $eventId . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }

        return $footprint;
    }

    /**
     * Rows of $table attached to the given sessions, optionally restricted to
     * one status value.
     *
     * @param int[] $sessionIds
     */
    private static function countChildren(Db $zdb, string $table, array $sessionIds, ?string $status = null): int
    {
        $select = $zdb->select($table);
        $select->columns(['cnt' => new Expression('COUNT(*)')]);
        $select->where->in('session_id', $sessionIds);
        if ($status !== null) {
            $select->where->equalTo('status', $status);
        }
        $row = $zdb->execute($select)->current();
        return $row !== false && $row !== null ? (int)$row->cnt : 0;
    }

    /**
     * Delete every upcoming session of an event and report what went with it.
     *
     * Used by the super-admin "regenerate sessions" action: the slate has to be
     * wiped before the recurrence handler can lay the sessions out again, since
     * generation skips any (date, slot) key that already exists. Past sessions
     * are never touched — they are the attendance record.
     *
     * @return array{sessions: int, registrations: int, waitlist: int, instructors: int, ids: int[]}
     */
    public static function purgeFutureForEvent(Db $zdb, int $eventId): array
    {
        $footprint = self::futureFootprintForEvent($zdb, $eventId);
        if ($footprint['sessions'] === 0) {
            return $footprint;
        }

        (new self($zdb))->remove($footprint['ids']);
        return $footprint;
    }

    public function getRemainingSpots(): ?int
    {
        if ($this->max_capacity === null) {
            return null;
        }
        return max(0, $this->max_capacity - $this->current_registrations);
    }

    public function isFull(): bool
    {
        if ($this->max_capacity === null) {
            return false;
        }
        return $this->current_registrations >= $this->max_capacity;
    }

    /**
     * Whether $nbPersons more people fit. current_registrations counts people
     * (the sum of nb_persons), so on an event asking for a head count a
     * registration of 3 needs 3 free spots, not just one.
     */
    public function hasRoomFor(int $nbPersons): bool
    {
        if ($this->max_capacity === null) {
            return true;
        }
        return $this->current_registrations + max(1, $nbPersons) <= $this->max_capacity;
    }

    /**
     * First day (Y-m-d) on which registrations are refused.
     *
     * Registrations always close at the start of the session day -- nobody
     * signs up for a session happening today. The event's
     * `register_deadline_days` (when set, > 0) only moves that boundary N days
     * earlier; it never re-opens the session day itself.
     */
    private function getRegistrationCutoffDate(): string
    {
        $deadline_days = $this->getEvent()->getRegisterDeadlineDays();
        if ($deadline_days === null || $deadline_days <= 0) {
            return $this->session_date;
        }
        return date('Y-m-d', strtotime($this->session_date . ' -' . $deadline_days . ' days'));
    }

    /**
     * Last day (Y-m-d) on which registrations are still accepted -- the day
     * before the cutoff, which is itself already refused. This is the date a
     * member can act on, so it is the one every message and template shows.
     */
    public function getLastRegistrationDate(): string
    {
        return date('Y-m-d', strtotime($this->getRegistrationCutoffDate() . ' -1 day'));
    }

    /**
     * getLastRegistrationDate() in the active locale's short style.
     */
    public function getFormattedLastRegistrationDate(): string
    {
        return self::formatDay($this->getLastRegistrationDate());
    }

    /**
     * Why registrations are refused right now, as one of the CLOSED_* keys,
     * or null when the session still accepts registrations.
     *
     * Single source of truth behind isOpen() and getClosedMessage(): the two
     * must never be able to disagree, or the page would hide the button while
     * the message explains something else. Order matters for the *wording*
     * only -- a past session whose deadline also elapsed is reported as past,
     * which is the more informative of the two.
     *
     * Registrations are never accepted on the session day (see
     * getRegistrationCutoffDate()). The start time therefore plays no part in
     * the decision: 08:00 and 18:00 on the day of the session are both closed.
     */
    public function getClosedReason(): ?string
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return self::CLOSED_CANCELLED;
        }
        if ($this->status !== self::STATUS_OPEN) {
            return self::CLOSED_BY_MANAGER;
        }

        $today = date('Y-m-d');

        if ($this->session_date < $today) {
            return self::CLOSED_PAST;
        }
        if ($today >= $this->getRegistrationCutoffDate()) {
            return $this->hasRegisterDeadline() ? self::CLOSED_DEADLINE : self::CLOSED_SAME_DAY;
        }
        return null;
    }

    /**
     * Whether the event moves the cutoff earlier than the session day.
     */
    private function hasRegisterDeadline(): bool
    {
        return (int)$this->getEvent()->getRegisterDeadlineDays() > 0;
    }

    /**
     * Whether new registrations are accepted right now.
     */
    public function isOpen(): bool
    {
        return $this->getClosedReason() === null;
    }

    /**
     * Whether a session manager (staff, group manager, or an instructor of
     * this session) can still register someone on their behalf.
     *
     * Managers are exempt from the two *timing* rules only -- the registration
     * deadline and the session-day cutoff -- so they can still sign someone up
     * on the morning of the session. Everything else still blocks them: a
     * cancelled session, one they closed themselves, or one already past.
     *
     * Waiving is opt-in per reason on purpose: a reason added later blocks
     * managers too until someone decides otherwise, which is the safe default.
     */
    public function isOpenForManager(): bool
    {
        $reason = $this->getClosedReason();

        return $reason === null
            || $reason === self::CLOSED_DEADLINE
            || $reason === self::CLOSED_SAME_DAY;
    }

    /**
     * Explicit, member-facing explanation of why registrations are refused,
     * or null when the session is open. Says *what* the rule is and *since
     * when* it applies -- a bare "not open for registration" leaves the member
     * guessing whether the session is full, cancelled or simply past its
     * deadline.
     */
    public function getClosedMessage(): ?string
    {
        return match ($this->getClosedReason()) {
            self::CLOSED_CANCELLED => _T('This session has been cancelled.', 'courses'),
            self::CLOSED_BY_MANAGER => _T('Registrations for this session have been closed.', 'courses'),
            self::CLOSED_DEADLINE => sprintf(
                _T(
                    'Registrations were accepted until %1$s inclusive: they close %2$d days before the session.',
                    'courses'
                ),
                $this->getFormattedLastRegistrationDate(),
                (int)$this->getEvent()->getRegisterDeadlineDays()
            ),
            self::CLOSED_PAST => _T('This session has already taken place.', 'courses'),
            self::CLOSED_SAME_DAY => sprintf(
                _T(
                    'Registrations were accepted until %s inclusive: they close the day before the session.',
                    'courses'
                ),
                $this->getFormattedLastRegistrationDate()
            ),
            default => null,
        };
    }

    /**
     * Formats an arbitrary Y-m-d date in the active locale's short style,
     * the same way getFormattedDate() does for the session's own date.
     */
    private static function formatDay(string $date): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::SHORT, \IntlDateFormatter::NONE)
            ->format(strtotime($date));
    }

    /**
     * Add $count people to the gauge (1 for a plain registration, nb_persons
     * when the event asks for a head count).
     */
    public function incrementRegistrations(int $count = 1): void
    {
        $this->current_registrations += max(1, $count);
        try {
            $update = $this->zdb->update(self::TABLE);
            $update->set(['current_registrations' => $this->current_registrations]);
            $update->where([self::PK => $this->id]);
            $this->zdb->execute($update);
        } catch (Throwable $e) {
            Analog::log(
                'Error incrementing registrations for session #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }
    }

    /**
     * Remove $count people from the gauge, never below zero.
     */
    public function decrementRegistrations(int $count = 1): void
    {
        $this->current_registrations = max(0, $this->current_registrations - max(1, $count));
        try {
            $update = $this->zdb->update(self::TABLE);
            $update->set(['current_registrations' => $this->current_registrations]);
            $update->where([self::PK => $this->id]);
            $this->zdb->execute($update);
        } catch (Throwable $e) {
            Analog::log(
                'Error decrementing registrations for session #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }
    }

    public function getEvent(): Event
    {
        if ($this->event === null) {
            $this->event = new Event($this->zdb, $this->event_id);
        }
        return $this->event;
    }

    /**
     * Inject a pre-loaded Event so getEvent() does not re-query.
     * Used by callers that batch-load events for many sessions
     * (e.g. SessionsController::list) to avoid an N+1 in templates.
     */
    public function setEvent(Event $event): void
    {
        $this->event = $event;
    }

    public function getCapacityPercent(): int
    {
        if ($this->max_capacity === null || $this->max_capacity === 0) {
            return 0;
        }
        return (int)round(($this->current_registrations / $this->max_capacity) * 100);
    }

    // Setters for creating sessions programmatically
    public function setEventId(int $event_id): void
    {
        $this->event_id = $event_id;
    }

    public function setSessionDate(string $date): void
    {
        $this->session_date = $date;
    }

    public function setStartTime(string $time): void
    {
        $this->start_time = $time;
    }

    public function setEndTime(string $time): void
    {
        $this->end_time = $time;
    }

    public function setMaxCapacity(?int $capacity): void
    {
        $this->max_capacity = $capacity;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function getId(): ?int
    {
        return $this->id ?? null;
    }

    public function getEventId(): int
    {
        return $this->event_id;
    }

    public function getSessionDate(): string
    {
        return $this->session_date;
    }

    /**
     * Returns date formatted in the active locale's short style
     * (e.g. "27/04/2026" in fr_FR, "4/27/26" in en_US).
     */
    public function getFormattedDate(): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::SHORT, \IntlDateFormatter::NONE)
            ->format(strtotime($this->session_date));
    }

    /**
     * Returns date formatted in the active locale's medium style
     * (e.g. "27 avr. 2026" in fr_FR, "Apr 27, 2026" in en_US).
     *
     * $locale overrides the active one: emails pass the association language.
     */
    public function getFormattedDateShort(?string $locale = null): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, null, $locale)
            ->format(strtotime($this->session_date));
    }

    /**
     * Returns date with day name in the active locale's full style
     * (e.g. "samedi 14 mars 2026" in fr_FR, "Saturday, March 14, 2026" in en_US).
     */
    public function getFormattedDateLong(): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::FULL, \IntlDateFormatter::NONE)
            ->format(strtotime($this->session_date));
    }

    /**
     * Returns abbreviated month + year in the active locale
     * (e.g. "mars 2026" in fr_FR, "Mar 2026" in en_US).
     * The month/year ordering itself is locale-driven via
     * IntlDatePatternGenerator when available (PHP 8.4+).
     */
    public function getMonthYear(): string
    {
        $pattern = self::bestPattern(self::currentLocale(), 'yMMM');
        return (string)self::dateFormatter(null, null, $pattern)
            ->format(strtotime($this->session_date));
    }

    public function getStartTime(): string
    {
        return $this->start_time;
    }

    public function getEndTime(): string
    {
        return $this->end_time;
    }

    /**
     * Returns start time formatted in the active locale's short style
     * (e.g. "14:00" in fr_FR, "2:00 PM" in en_US).
     */
    public function getFormattedStartTime(): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::NONE, \IntlDateFormatter::SHORT)
            ->format(strtotime($this->start_time));
    }

    /**
     * Returns end time formatted in the active locale's short style
     * (e.g. "15:00" in fr_FR, "3:00 PM" in en_US).
     */
    public function getFormattedEndTime(): string
    {
        return (string)self::dateFormatter(\IntlDateFormatter::NONE, \IntlDateFormatter::SHORT)
            ->format(strtotime($this->end_time));
    }

    /**
     * Build an IntlDateFormatter for the active Galette locale.
     * Falls back to PHP's default locale, then to fr_FR.
     */
    private static function dateFormatter(
        ?int $dateType,
        ?int $timeType,
        ?string $pattern = null,
        ?string $locale = null
    ): \IntlDateFormatter {
        $locale = $locale !== null && $locale !== '' ? $locale : self::currentLocale();
        $fmt = new \IntlDateFormatter(
            $locale,
            $dateType ?? \IntlDateFormatter::NONE,
            $timeType ?? \IntlDateFormatter::NONE
        );
        if ($pattern !== null) {
            $fmt->setPattern($pattern);
        }
        return $fmt;
    }

    /**
     * Resolve the best ICU pattern for a skeleton (e.g. 'yMMM') in a given
     * locale. Uses IntlDatePatternGenerator when available (PHP 8.4+) so
     * field ordering follows locale conventions; falls back to a fixed
     * Month-Year layout on older PHP, which still localizes month names.
     */
    private static function bestPattern(string $locale, string $skeleton): string
    {
        if (class_exists(\IntlDatePatternGenerator::class)) {
            $gen = \IntlDatePatternGenerator::create($locale);
            if ($gen !== null) {
                $pattern = $gen->getBestPattern($skeleton);
                if (is_string($pattern) && $pattern !== '') {
                    return $pattern;
                }
            }
        }
        // Degraded fallback: 'MMM' is locale-aware (April vs avr.) but
        // the Month-Year ordering is fixed.
        return 'MMM y';
    }

    /**
     * Galette I18n service, handed over by the plugin class (container-built):
     * Galette 1.4 no longer sets the $i18n global. The same instance follows
     * language changes, so keeping a reference is enough.
     */
    private static ?I18n $i18n = null;

    public static function useI18n(?I18n $i18n): void
    {
        self::$i18n = $i18n;
    }

    private static function currentLocale(): string
    {
        // Active language from Galette's I18n service. Fall back to PHP's
        // default locale (set by Galette bootstrap or the OS), then to fr_FR
        // as a last resort so dates never come out as raw timestamps.
        if (self::$i18n !== null) {
            $id = self::$i18n->getLongID();
            if ($id !== '') {
                return $id;
            }
        }
        $default = \Locale::getDefault();
        return $default ?: 'fr_FR';
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => _T('Open', 'courses'),
            self::STATUS_CLOSED => _T('Closed', 'courses'),
            self::STATUS_CANCELLED => _T('Cancelled', 'courses'),
            default => $this->status,
        };
    }

    public function getMaxCapacity(): ?int
    {
        return $this->max_capacity;
    }

    public function getCurrentRegistrations(): int
    {
        return $this->current_registrations;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellation_reason;
    }

    /**
     * Translated cancellation reason. $translate overrides _T(): emails pass
     * the association-language translator (CourseNotification::tr()).
     *
     * @param (callable(string): string)|null $translate
     */
    public function getCancellationReasonLabel(?callable $translate = null): string
    {
        if ($this->cancellation_reason === null) {
            return '';
        }
        $t = $translate ?? static fn(string $s): string => _T($s, 'courses');
        return match ($this->cancellation_reason) {
            'competition'       => $t('Competition'),
            'instructor_absent' => $t('Instructor absent'),
            'training'          => $t('Training'),
            'weather'           => $t('Weather'),
            'club_closure'      => $t('Club closure'),
            'other'             => $t('Other'),
            default             => $this->cancellation_reason,
        };
    }

    public function getCancellationComment(): ?string
    {
        return $this->cancellation_comment;
    }

    public function setCancellationReason(?string $reason): void
    {
        $this->cancellation_reason = $reason;
    }

    public function setCancellationComment(?string $comment): void
    {
        $this->cancellation_comment = $comment;
    }
}
