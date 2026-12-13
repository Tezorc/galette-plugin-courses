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
use Galette\Core\Login;
use Analog\Analog;
use Throwable;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class Event
{
    public const TABLE = 'courses_events';
    public const PK = 'id_event';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_VALIDATED = 'validated';
    public const STATUS_CANCELLED = 'cancelled';

    private int $id;
    private string $name = '';
    private ?string $description = null;
    private int $type_id = 0;
    private ?string $location = null;
    private ?int $max_capacity = null;
    private ?string $price = null;
    private bool $is_free = true;
    private bool $is_recurring = false;
    private ?string $recurrence_type = null;
    private ?int $recurrence_interval = null;
    private ?string $recurrence_end_date = null;
    private int $advance_weeks = 4;
    private bool $is_restricted = false;
    private bool $allow_registration_without_instructor = false;
    private bool $no_instructor_needed = false;
    private ?string $initial_session_date = null;
    private string $status = self::STATUS_DRAFT;
    private ?int $register_deadline_days = null;
    private bool $ask_nb_persons = false;
    private ?int $max_persons_per_registration = null;
    private int $creator_id = 0;
    private string $creation_date = '';

    /** @var array<int> */
    private array $groups = [];
    private bool $groups_loaded = false;
    /** @var array<array<string, string>> */
    private array $slots = [];

    /** @var string[] */
    private array $errors = [];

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
                'An error occurred loading event #' . $id . ': ' . $e->getMessage(),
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
        $this->name = (string)$rs->name;
        $this->description = $rs->description !== null ? (string)$rs->description : null;
        $this->type_id = (int)$rs->type_id;
        $this->location = $rs->location !== null ? (string)$rs->location : null;
        $this->max_capacity = $rs->max_capacity !== null ? (int)$rs->max_capacity : null;
        $this->price = $rs->price !== null ? (string)$rs->price : null;
        $this->is_free = (bool)$rs->is_free;
        $this->is_recurring = (bool)$rs->is_recurring;
        $this->recurrence_type = $rs->recurrence_type !== null ? (string)$rs->recurrence_type : null;
        $this->recurrence_interval = $rs->recurrence_interval !== null ? (int)$rs->recurrence_interval : null;
        $this->recurrence_end_date = $rs->recurrence_end_date !== null ? (string)$rs->recurrence_end_date : null;
        $this->advance_weeks = (int)$rs->advance_weeks;
        $this->is_restricted = (bool)$rs->is_restricted;
        $this->allow_registration_without_instructor = (bool)($rs->allow_registration_without_instructor ?? 0);
        $this->no_instructor_needed = (bool)($rs->no_instructor_needed ?? 0);
        $this->initial_session_date = !empty($rs->initial_session_date) ? (string)$rs->initial_session_date : null;
        $this->status = (string)$rs->status;
        $this->register_deadline_days = $rs->register_deadline_days !== null ? (int)$rs->register_deadline_days : null;
        $this->ask_nb_persons = (bool)($rs->ask_nb_persons ?? 0);
        $this->max_persons_per_registration = isset($rs->max_persons_per_registration)
            ? (int)$rs->max_persons_per_registration : null;
        $this->creator_id = (int)$rs->creator_id;
        $this->creation_date = (string)$rs->creation_date;
        $this->groups_loaded = false;
    }

    public function loadGroups(): void
    {
        if ($this->groups_loaded) {
            return;
        }
        try {
            $select = $this->zdb->select('courses_events_groups');
            $select->where(['event_id' => $this->id]);
            $results = $this->zdb->execute($select);
            $this->groups = [];
            foreach ($results as $r) {
                $this->groups[] = (int)$r->group_id;
            }
            $this->groups_loaded = true;
        } catch (Throwable $e) {
            Analog::log(
                'Error loading groups for event #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }
    }

    public function loadSlots(): void
    {
        try {
            $select = $this->zdb->select('courses_slots');
            $select->where(['event_id' => $this->id]);
            $select->order('start_time');
            $results = $this->zdb->execute($select);
            $this->slots = [];
            foreach ($results as $r) {
                $this->slots[] = [
                    'id' => (string)$r->id_slot,
                    'start_time' => (string)$r->start_time,
                    'end_time' => (string)$r->end_time,
                    'is_active' => (int)($r->is_active ?? 1) === 1,
                    'season_from' => !empty($r->season_from) ? (string)$r->season_from : null,
                    'season_to' => !empty($r->season_to) ? (string)$r->season_to : null,
                    // Pre-split for the form, which shows a day list and a
                    // month list rather than a date picker.
                    'season_from_day' => self::seasonPart($r->season_from ?? null, 'day'),
                    'season_from_month' => self::seasonPart($r->season_from ?? null, 'month'),
                    'season_to_day' => self::seasonPart($r->season_to ?? null, 'day'),
                    'season_to_month' => self::seasonPart($r->season_to ?? null, 'month'),
                ];
            }
        } catch (Throwable $e) {
            Analog::log(
                'Error loading slots for event #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return string[]
     */
    public function check(array $post): array
    {
        $this->errors = [];

        $this->name = trim($post['name'] ?? '');
        if (empty($this->name)) {
            $this->errors[] = _T('Event name is required.', 'courses');
        }

        $this->description = !empty($post['description']) ? trim($post['description']) : null;

        if (empty($post['type_id'])) {
            $this->errors[] = _T('Event type is required.', 'courses');
        } else {
            $this->type_id = (int)$post['type_id'];
        }

        $this->location = !empty($post['location']) ? trim($post['location']) : null;
        $this->max_capacity = !empty($post['max_capacity']) ? (int)$post['max_capacity'] : null;
        $this->price = !empty($post['price']) ? $post['price'] : null;
        $this->is_free = isset($post['is_free']) && $post['is_free'] == '1';
        $this->is_recurring = isset($post['is_recurring']) && $post['is_recurring'] == '1';

        if ($this->is_recurring) {
            if (!empty($post['recurrence_type']) && in_array($post['recurrence_type'], ['weekly', 'biweekly', 'monthly'])) {
                $this->recurrence_type = $post['recurrence_type'];
            } else {
                $this->recurrence_type = 'weekly';
            }
            $this->recurrence_interval = !empty($post['recurrence_interval']) ? (int)$post['recurrence_interval'] : 1;
            $this->recurrence_end_date = !empty($post['recurrence_end_date']) ? $post['recurrence_end_date'] : null;
            $this->advance_weeks = !empty($post['advance_weeks']) ? (int)$post['advance_weeks'] : 4;
        } else {
            $this->recurrence_type = null;
            $this->recurrence_interval = null;
            $this->recurrence_end_date = null;
        }

        $this->is_restricted = isset($post['is_restricted']) && $post['is_restricted'] == '1';
        $this->allow_registration_without_instructor = isset($post['allow_registration_without_instructor'])
            && $post['allow_registration_without_instructor'] == '1';
        $this->no_instructor_needed = isset($post['no_instructor_needed'])
            && $post['no_instructor_needed'] == '1';
        $this->register_deadline_days = !empty($post['register_deadline_days']) ? (int)$post['register_deadline_days'] : null;
        $this->ask_nb_persons = isset($post['ask_nb_persons']) && $post['ask_nb_persons'] == '1';
        $this->max_persons_per_registration = $this->ask_nb_persons && !empty($post['max_persons_per_registration'])
            ? max(1, (int)$post['max_persons_per_registration'])
            : null;

        if (!empty($post['session_date'])) {
            $this->initial_session_date = (string)$post['session_date'];
        }

        if (isset($post['status']) && in_array($post['status'], [self::STATUS_DRAFT, self::STATUS_PENDING, self::STATUS_VALIDATED, self::STATUS_CANCELLED])) {
            $this->status = $post['status'];
        }

        // Season bounds are posted as a day and a month, with no year: a season
        // repeats every year. Nothing checks that the start comes before the
        // end — a season running across the end of the year (winter) is exactly
        // that case, and it is legitimate.
        if (isset($post['slots']) && is_array($post['slots'])) {
            foreach ($post['slots'] as $slot) {
                if (!is_array($slot)) {
                    continue;
                }
                foreach (['season_from', 'season_to'] as $bound) {
                    $day   = trim((string)($slot[$bound . '_day'] ?? ''));
                    $month = trim((string)($slot[$bound . '_month'] ?? ''));
                    if ($day === '' && $month === '') {
                        continue;   // borne laissee vide
                    }
                    if ($day === '' || $month === '') {
                        $this->errors[] = _T('A season bound needs both a day and a month.', 'courses');
                        break 2;
                    }
                    if (!self::isValidSeasonBound($day, $month)) {
                        $this->errors[] = _T('This day does not exist in the selected month.', 'courses');
                        break 2;
                    }
                }
            }
        }

        return $this->errors;
    }

    public function store(): bool
    {
        try {
            $values = [
                'name' => $this->name,
                'description' => $this->description,
                'type_id' => $this->type_id,
                'location' => $this->location,
                'max_capacity' => $this->max_capacity,
                'price' => $this->price,
                'is_free' => $this->is_free ? 1 : 0,
                'is_recurring' => $this->is_recurring ? 1 : 0,
                'recurrence_type' => $this->recurrence_type,
                'recurrence_interval' => $this->recurrence_interval,
                'recurrence_end_date' => $this->recurrence_end_date,
                'advance_weeks' => $this->advance_weeks,
                'is_restricted' => $this->is_restricted ? 1 : 0,
                'allow_registration_without_instructor' => $this->allow_registration_without_instructor ? 1 : 0,
                'no_instructor_needed' => $this->no_instructor_needed ? 1 : 0,
                'initial_session_date' => $this->initial_session_date,
                'status' => $this->status,
                'register_deadline_days' => $this->register_deadline_days,
                'ask_nb_persons' => $this->ask_nb_persons ? 1 : 0,
                'max_persons_per_registration' => $this->max_persons_per_registration,
            ];

            if (isset($this->id) && $this->id > 0) {
                $values['modification_date'] = date('Y-m-d H:i:s');
                $update = $this->zdb->update(self::TABLE);
                $update->set($values)->where([self::PK => $this->id]);
                $this->zdb->execute($update);
            } else {
                $values['creator_id'] = $this->creator_id > 0 ? $this->creator_id : null;
                $values['creation_date'] = date('Y-m-d H:i:s');
                $insert = $this->zdb->insert(self::TABLE);
                $insert->values($values);
                $add = $this->zdb->execute($insert);
                if (!$add->count() > 0) {
                    Analog::log('Event not stored!', Analog::ERROR);
                    return false;
                }
                $this->id = $this->zdb->getLastGeneratedValue($this);
            }
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'An error occurred storing event: ' . $e->getMessage(),
                Analog::ERROR
            );
            throw $e;
        }
    }

    /**
     * Store slots for this event
     *
     * @param array<array<string, string|bool|int|null>> $slots_data Array of ['start_time' => '...', 'end_time' => '...', 'is_active' => bool|int, 'season_from' => 'yyyy-mm-dd'|null, 'season_to' => 'yyyy-mm-dd'|null]
     */
    public function storeSlots(array $slots_data): bool
    {
        try {
            // Remove existing slots
            $delete = $this->zdb->delete('courses_slots');
            $delete->where(['event_id' => $this->id]);
            $this->zdb->execute($delete);

            // Insert new slots
            foreach ($slots_data as $slot) {
                if (empty($slot['start_time']) || empty($slot['end_time'])) {
                    continue;
                }
                $insert = $this->zdb->insert('courses_slots');
                $insert->values([
                    'event_id' => $this->id,
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'is_active' => !empty($slot['is_active']) ? 1 : 0,
                    'season_from' => !empty($slot['season_from']) ? $slot['season_from'] : null,
                    'season_to' => !empty($slot['season_to']) ? $slot['season_to'] : null,
                ]);
                $this->zdb->execute($insert);
            }
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'Error storing slots for event #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
            return false;
        }
    }

    /**
     * Store group restrictions for this event
     *
     * @param array<int> $group_ids
     */
    public function storeGroups(array $group_ids): bool
    {
        try {
            $delete = $this->zdb->delete('courses_events_groups');
            $delete->where(['event_id' => $this->id]);
            $this->zdb->execute($delete);

            foreach ($group_ids as $group_id) {
                $insert = $this->zdb->insert('courses_events_groups');
                $insert->values([
                    'event_id' => $this->id,
                    'group_id' => (int)$group_id,
                ]);
                $this->zdb->execute($insert);
            }
            $this->groups_loaded = false;
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'Error storing groups for event #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
            return false;
        }
    }

    /**
     * @param array<int>|null $ids
     */
    public function remove(?array $ids = null): bool
    {
        if ($ids === null) {
            $ids = [$this->id];
        }

        try {
            $this->zdb->connection->beginTransaction();
            $delete = $this->zdb->delete(self::TABLE);
            $delete->where([self::PK => $ids]);
            $this->zdb->execute($delete);
            $this->zdb->connection->commit();

            Analog::log(
                'Event(s) #' . implode(', #', $ids) . ' deleted successfully.',
                Analog::INFO
            );
            return true;
        } catch (Throwable $e) {
            $this->zdb->connection->rollback();
            Analog::log(
                'Unable to delete event(s): ' . $e->getMessage(),
                Analog::ERROR
            );
            throw $e;
        }
    }

    public function canAccess(Login $login): bool
    {
        if ($login->isAdmin() || $login->isStaff()) {
            return true;
        }

        // For validated events, check group restrictions
        if ($this->status !== self::STATUS_VALIDATED) {
            // Non-validated events: only creator (group manager or instructor)
            if ($this->creator_id === (int)$login->id) {
                if ($login->isGroupManager() || self::isInstructorAnywhere($this->zdb, (int)$login->id)) {
                    return true;
                }
            }
            return false;
        }

        if (!$this->is_restricted) {
            return true;
        }

        // Check group membership via Adherent entity
        $this->loadGroups();
        if (empty($this->groups)) {
            return true;
        }

        // For group managers, check managed groups
        if ($login->isGroupManager()) {
            $managed = $login->getManagedGroups();
            foreach ($this->groups as $group_id) {
                if (in_array($group_id, $managed)) {
                    return true;
                }
            }
        }

        // For regular members, check their group membership
        try {
            // No `children` dep: getGroups() then folds the children's groups
            // into the member's own (see canRegisterSelf), which would blur the
            // two branches below. Household members are walked explicitly.
            $adherent = new \Galette\Entity\Adherent($this->zdb, (int)$login->id);
            $member_groups = $adherent->getGroups();
            foreach ($member_groups as $group) {
                $gid = is_object($group) ? $group->getId() : (int)$group;
                if (in_array($gid, $this->groups)) {
                    return true;
                }
            }

            // Check the groups of the other household members (parent, siblings,
            // children — see Entity\Household). Used to be a parent branch plus a
            // children branch, which left a child record blind to an event opened
            // to its sibling's group.
            foreach (Household::linkedMemberIds($this->zdb, (int)$login->id) as $linked_id) {
                $linked_adh = new \Galette\Entity\Adherent($this->zdb, $linked_id);
                foreach ($linked_adh->getGroups() as $group) {
                    $gid = is_object($group) ? $group->getId() : (int)$group;
                    if (in_array($gid, $this->groups)) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $e) {
            Analog::log(
                'Error checking group access for member: ' . $e->getMessage(),
                Analog::ERROR
            );
        }

        return false;
    }

    /**
     * Returns true if the logged-in member can register THEMSELVES for this event.
     * Checks only the member's own group membership — no family expansion.
     *
     * Uses group entries presence (same logic as Sessions::buildWhereClause) rather than
     * the is_restricted flag: if no group entries exist the event is open to everyone;
     * if group entries exist the member must belong to one of those groups themselves.
     *
     * (canAccess() is broader: it also grants access when a linked member belongs
     * to a required group, which is needed for parents to view and register their children.)
     */
    public function canRegisterSelf(Login $login): bool
    {
        // Superadmin has no adherent record (id=0) and cannot be in groups.
        // All other roles (admin, staff, regular) must belong to the required group.
        if ($login->isSuperAdmin() || (int)$login->id <= 0) {
            return false;
        }

        // Restriction is determined by the presence of group entries in courses_events_groups,
        // not the is_restricted flag alone — consistent with Sessions::buildWhereClause.
        $this->loadGroups();
        if (empty($this->groups)) {
            return true;
        }

        // Direct SQL on groups_members — avoids Adherent::getGroups() which may include
        // child group memberships when the parent Adherent is loaded with children data.
        // Group managers must be actual members of the group, not just managers.
        try {
            $select = $this->zdb->select('groups_members');
            $select->where(['id_adh' => (int)$login->id]);
            $select->where->in('id_group', $this->groups);
            return $this->zdb->execute($select)->count() > 0;
        } catch (\Throwable $e) {
            Analog::log(
                'Error checking self-registration group access: ' . $e->getMessage(),
                Analog::ERROR
            );
        }

        return false;
    }

    public function canManage(Login $login): bool
    {
        if ($login->isAdmin() || $login->isStaff()) {
            return true;
        }

        // Phase 46: a non-staff user can manage their own events when they
        // are either a group manager OR registered as instructor on at least
        // one session (any session — instructor on session #X may still own
        // and edit event #Y they created themselves).
        if ($this->creator_id === (int)$login->id) {
            if ($login->isGroupManager()) {
                return true;
            }
            if (self::isInstructorAnywhere($this->zdb, (int)$login->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true if the given member is registered as instructor on at
     * least one session. Centralized here so canAccess/canManage/canSubmit
     * stay in sync with the Phase 46 author predicate.
     */
    private static function isInstructorAnywhere(Db $zdb, int $memberId): bool
    {
        if ($memberId <= 0) {
            return false;
        }
        return SessionInstructor::countSessionsForMember($zdb, $memberId) > 0;
    }

    public function canSubmit(Login $login): bool
    {
        if (!isset($this->id) || $this->status !== self::STATUS_DRAFT) {
            return false;
        }
        if ($login->isAdmin() || $login->isStaff()) {
            return true;
        }
        if ($this->creator_id !== (int)$login->id) {
            return false;
        }
        return $login->isGroupManager() || self::isInstructorAnywhere($this->zdb, (int)$login->id);
    }

    public function canValidate(Login $login): bool
    {
        if ($this->status !== self::STATUS_PENDING) {
            return false;
        }
        return $login->isAdmin() || $login->isStaff();
    }

    public function canReject(Login $login): bool
    {
        return $this->canValidate($login);
    }

    public function submit(): bool
    {
        $this->status = self::STATUS_PENDING;
        return $this->updateStatus();
    }

    public function validate(): bool
    {
        $this->status = self::STATUS_VALIDATED;
        return $this->updateStatus();
    }

    public function reject(): bool
    {
        $this->status = self::STATUS_DRAFT;
        return $this->updateStatus();
    }

    private function updateStatus(): bool
    {
        try {
            $update = $this->zdb->update(self::TABLE);
            $update->set([
                'status' => $this->status,
                'modification_date' => date('Y-m-d H:i:s'),
            ]);
            $update->where([self::PK => $this->id]);
            $this->zdb->execute($update);
            return true;
        } catch (Throwable $e) {
            Analog::log(
                'Error updating event status #' . $this->id . ': ' . $e->getMessage(),
                Analog::ERROR
            );
            return false;
        }
    }

    /**
     * Set creator id
     *
     * Accepts null for the superadmin, who has no member record: the entity
     * stores 0 as its "no creator" sentinel, and store() turns it back into a
     * NULL so the foreign key on adherents is not violated.
     *
     * @param ?int $id Member id, or null when there is no creator
     */
    public function setCreatorId(?int $id): void
    {
        $this->creator_id = $id ?? 0;
    }

    public function getId(): ?int
    {
        return $this->id ?? null;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTypeId(): int
    {
        return $this->type_id;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function getMaxCapacity(): ?int
    {
        return $this->max_capacity;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function isFree(): bool
    {
        return $this->is_free;
    }

    public function isRecurring(): bool
    {
        return $this->is_recurring;
    }

    public function getRecurrenceType(): ?string
    {
        return $this->recurrence_type;
    }

    public function getRecurrenceTypeLabel(): string
    {
        return match ($this->recurrence_type) {
            'weekly' => _T('Weekly', 'courses'),
            'biweekly' => _T('Biweekly', 'courses'),
            'monthly' => _T('Monthly', 'courses'),
            default => '',
        };
    }

    public function getRecurrenceInterval(): ?int
    {
        return $this->recurrence_interval;
    }

    public function getRecurrenceEndDate(): ?string
    {
        return $this->recurrence_end_date;
    }

    public function getAdvanceWeeks(): int
    {
        return $this->advance_weeks;
    }

    public function getInitialSessionDate(): ?string
    {
        return $this->initial_session_date;
    }

    public function isRestricted(): bool
    {
        return $this->is_restricted;
    }

    public function isRegistrationAllowedWithoutInstructor(): bool
    {
        return $this->allow_registration_without_instructor;
    }

    public function isInstructorNotNeeded(): bool
    {
        return $this->no_instructor_needed;
    }

    /**
     * Whether each registration states how many people come (social events:
     * Christmas party, dinner...). Off = one registration is one person.
     */
    public function asksNbPersons(): bool
    {
        return $this->ask_nb_persons;
    }

    /**
     * Cap on the number of people per registration, null when only the
     * session capacity limits it. Meaningless when asksNbPersons() is false.
     */
    public function getMaxPersonsPerRegistration(): ?int
    {
        return $this->max_persons_per_registration;
    }

    /**
     * Turn a posted head count into the number of people stored on a
     * registration: always 1 when the event does not ask for it, otherwise
     * clamped to [1, max per registration].
     */
    public function normalizeNbPersons(mixed $value): int
    {
        if (!$this->ask_nb_persons) {
            return 1;
        }
        $n = max(1, (int)$value);
        if ($this->max_persons_per_registration !== null) {
            $n = min($n, $this->max_persons_per_registration);
        }
        return $n;
    }

    /**
     * Whether the event allows registration without a session-level instructor.
     * True if either:
     *   - the toggle "allow_registration_without_instructor" is set (an
     *     instructor may still volunteer later), or
     *   - the toggle "no_instructor_needed" is set (organizer is the contact,
     *     no instructor will ever be needed).
     */
    public function isInstructorOptional(): bool
    {
        return $this->allow_registration_without_instructor || $this->no_instructor_needed;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => _T('Draft', 'courses'),
            self::STATUS_PENDING => _T('Pending validation', 'courses'),
            self::STATUS_VALIDATED => _T('Validated', 'courses'),
            self::STATUS_CANCELLED => _T('Cancelled', 'courses'),
            default => $this->status,
        };
    }

    public function getRegisterDeadlineDays(): ?int
    {
        return $this->register_deadline_days;
    }

    public function getCreatorId(): int
    {
        return $this->creator_id;
    }

    public function getCreationDate(): string
    {
        return $this->creation_date;
    }

    /**
     * @return array<int>
     */
    public function getGroups(): array
    {
        return $this->groups;
    }

    /**
     * @return array<array<string, mixed>>
     */
    public function getSlots(): array
    {
        return $this->slots;
    }

    /**
     * Returns only the slots flagged active (Phase 78). Slots loaded before
     * the is_active column existed default to active via loadSlots(). Used by
     * the RecurrenceHandler and session auto-creation so deactivated slots
     * never produce new sessions while remaining editable in the form.
     *
     * @return array<array<string, mixed>>
     */
    public function getActiveSlots(): array
    {
        return array_values(array_filter(
            $this->slots,
            static fn(array $s): bool => !isset($s['is_active']) || (bool)$s['is_active']
        ));
    }

    /**
     * Number of days each month can hold, February taken at 29.
     *
     * 29 February is accepted on purpose: a season bound carries no year, so
     * "until 29 February" is a legitimate thing to mean, and the comparison
     * never builds a real date out of it.
     */
    private const SEASON_DAYS_IN_MONTH = [
        '01' => 31, '02' => 29, '03' => 31, '04' => 30, '05' => 31, '06' => 30,
        '07' => 31, '08' => 31, '09' => 30, '10' => 31, '11' => 30, '12' => 31,
    ];

    /**
     * Sentinel year the season bounds are stored under.
     *
     * The form only asks for a day and a month — the year would be noise, since
     * a season repeats every year. The column stays a real DATE, so a year has
     * to be written anyway: 2000 is used because it is a leap year, which is
     * what makes 29 February storable. It is never read back: everything goes
     * through monthDay().
     */
    public const SEASON_YEAR = '2000';

    /**
     * Assemble a stored season bound from the day and month posted by the form.
     * Returns null when either half is missing — that is a bound left empty.
     *
     * @param string|int|null $day   Day of month, 1-31
     * @param string|int|null $month Month, 1-12
     */
    public static function composeSeasonBound(string|int|null $day, string|int|null $month): ?string
    {
        $d = str_pad(trim((string)($day ?? '')), 2, '0', STR_PAD_LEFT);
        $m = str_pad(trim((string)($month ?? '')), 2, '0', STR_PAD_LEFT);
        if (!self::isValidSeasonBound($d, $m)) {
            return null;
        }
        return self::SEASON_YEAR . '-' . $m . '-' . $d;
    }

    /**
     * Is this day-and-month pair a real position in the year? Rejects 31/04 and
     * 30/02, accepts 29/02 (see SEASON_DAYS_IN_MONTH).
     */
    public static function isValidSeasonBound(string|int|null $day, string|int|null $month): bool
    {
        $d = str_pad(trim((string)($day ?? '')), 2, '0', STR_PAD_LEFT);
        $m = str_pad(trim((string)($month ?? '')), 2, '0', STR_PAD_LEFT);
        if (!isset(self::SEASON_DAYS_IN_MONTH[$m])) {
            return false;
        }
        $dayNumber = (int)$d;
        return $dayNumber >= 1 && $dayNumber <= self::SEASON_DAYS_IN_MONTH[$m];
    }

    /**
     * Does this slot produce a session on the given date?
     *
     * Two independent gates, both of which must pass:
     *  - `is_active`, the manual master switch (Phase 78): an unchecked slot is
     *    kept on file but never generates anything, whatever its season says;
     *  - the season `season_from` / `season_to`, either or both of which may be
     *    null, meaning "no bound on that side". A slot with no season at all
     *    applies to every date - which is what every pre-existing slot looks
     *    like, hence no behaviour change on upgrade.
     *
     * **Only the day and month are read; the year is ignored.** A season is
     * therefore recurring: set it once and the changeover happens again every
     * year, with nothing to re-enter. This is also why a season may run
     * backwards - 1 October to 31 March is the winter one - and why that case
     * is not an input error but the wrap-around branch below.
     *
     * Static and pure so the very same rule serves the entity, the recurrence
     * handler and the raw arrays posted by the event form (slot rows are
     * deleted and re-inserted on save, so their ids are not stable and cannot
     * be used to look the slot up again).
     *
     * @param array<string, mixed> $slot
     * @param string               $date Occurrence date, yyyy-mm-dd
     */
    public static function slotAppliesOn(array $slot, string $date): bool
    {
        if (isset($slot['is_active']) && !$slot['is_active']) {
            return false;
        }

        $from = self::monthDay($slot['season_from'] ?? null);
        $to   = self::monthDay($slot['season_to'] ?? null);
        if ($from === null && $to === null) {
            return true;
        }

        $day = self::monthDay($date);
        if ($day === null) {
            // Unreadable date: generate rather than silently skip an occurrence.
            return true;
        }

        if ($from !== null && $to !== null) {
            return ($from <= $to)
                ? ($day >= $from && $day <= $to)          // 01-04 -> 30-09, summer
                : ($day >= $from || $day <= $to);         // 01-10 -> 31-03, winter
        }

        return $from !== null ? ($day >= $from) : ($day <= $to);
    }

    /**
     * Day-and-month part of a date, as `mm-dd`.
     *
     * Accepts what the form posts (`yyyy-mm-dd`, year dropped here) as well as
     * an already-trimmed `mm-dd`. Comparing these zero-padded strings compares
     * positions in the year, with no date arithmetic and no timezone involved -
     * and 29 February needs no special case, since nothing is ever constructed
     * as a real date.
     */
    private static function monthDay(mixed $value): ?string
    {
        $raw = trim((string)($value ?? ''));
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{4}-(\d{2}-\d{2})$/', $raw, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^\d{2}-\d{2}$/', $raw) === 1) {
            return $raw;
        }
        return null;
    }

    /**
     * Day or month of a stored season bound, as a zero-padded string, for the
     * form to pre-select. Empty string when there is no bound.
     */
    private static function seasonPart(mixed $value, string $which): string
    {
        $md = self::monthDay($value);
        if ($md === null) {
            return '';
        }
        [$month, $day] = explode('-', $md);
        return $which === 'day' ? $day : $month;
    }
}
