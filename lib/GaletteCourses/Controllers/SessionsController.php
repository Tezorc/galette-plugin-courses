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

namespace GaletteCourses\Controllers;

use Galette\Controllers\Crud\AbstractPluginController;
use GaletteCourses\Entity\Event;
use GaletteCourses\Entity\Household;
use GaletteCourses\Entity\InstructorAvailability;
use GaletteCourses\Entity\InstructorSolicitation;
use GaletteCourses\Entity\Registration;
use GaletteCourses\Entity\Session;
use GaletteCourses\Entity\SessionInstructor;
use GaletteCourses\Entity\Waitlist;
use GaletteCourses\Entity\EventType;
use GaletteCourses\Filters\SessionsList;
use GaletteCourses\HistoryLabel;
use GaletteCourses\InstructorWithdrawal;
use GaletteCourses\MemberPreferences;
use GaletteCourses\Notification\CourseNotification;
use GaletteCourses\PluginPreferences;
use GaletteCourses\Repository\Registrations;
use GaletteCourses\Repository\Sessions;
use Slim\Psr7\Request;
use Slim\Psr7\Response;
use DI\Attribute\Inject;
use Analog\Analog;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class SessionsController extends AbstractPluginController
{
    use CoursesAclGuard;

    /**
     * @var array<string, mixed>
     */
    #[Inject("Plugin Galette Courses")]
    protected array $module_info;

    public function list(Request $request, Response $response, ?string $option = null, int|string|null $value = null): Response
    {
        $filter_name = $this->getFilterName('sessions');
        if (isset($this->session->$filter_name)) {
            $filters = $this->session->$filter_name;
        } else {
            // First visit: no date filter. The repository already restricts the
            // list to a rolling window of the last 12 months, upcoming sessions
            // first — a date_from would only hide the past half of it.
            $filters = new SessionsList();
        }

        if ($option !== null) {
            switch ($option) {
                case 'page':
                    $filters->current_page = (int)$value;
                    break;
                case 'order':
                    $filters->orderby = (int)$value;
                    break;
            }
        }

        $sessions_repo = new Sessions($this->zdb, $this->login, $filters);
        $sessions = $sessions_repo->getList();
        $available_names = $sessions_repo->getAvailableNames();

        // Pre-load events deduplicated by id, then inject into each Session so
        // template calls to session.getEvent() return the cached instance —
        // avoids one Event SELECT per session row in sessions_list.html.twig.
        $events_by_id = [];
        foreach ($sessions as $s) {
            $eid = $s->getEventId();
            if (!isset($events_by_id[$eid])) {
                $events_by_id[$eid] = new Event($this->zdb, $eid);
            }
            $s->setEvent($events_by_id[$eid]);
        }

        // Batch-load instructor names for all sessions in one JOIN query
        $session_ids = array_map(fn($s) => $s->getId(), $sessions);
        $batch_instructor_names = SessionInstructor::getInstructorNamesForSessions($this->zdb, $session_ids);

        $sessions_has_instructor   = [];
        $sessions_instructor_names = [];
        foreach ($sessions as $s) {
            $sid = $s->getId();
            $sessions_instructor_names[$sid] = $batch_instructor_names[$sid] ?? '';
            $sessions_has_instructor[$sid]   = isset($batch_instructor_names[$sid]);
        }

        $this->session->$filter_name = $filters;

        $this->view->render(
            $response,
            $this->getTemplate('pages/sessions_list'),
            [
                'page_title' => _T('Sessions', 'courses'),
                'sessions' => $sessions,
                'nb' => $sessions_repo->getCount(),
                'filters' => $filters,
                'event_types' => EventType::getList($this->zdb),
                'available_names' => $available_names,
                'sessions_has_instructor' => $sessions_has_instructor,
                'sessions_instructor_names' => $sessions_instructor_names,
            ]
        );
        return $response;
    }

    public function filter(Request $request, Response $response): Response
    {
        $post = $request->getParsedBody();
        $filter_name = $this->getFilterName('sessions');

        if (isset($post['clear_filter'])) {
            $filters = new SessionsList();
        } else {
            if (isset($this->session->$filter_name)) {
                $filters = $this->session->$filter_name;
            } else {
                $filters = new SessionsList();
            }

            if (isset($post['event_filter'])) {
                $filters->event_filter = $post['event_filter'] !== '' ? (int)$post['event_filter'] : null;
            }
            if (isset($post['type_filter'])) {
                $filters->type_filter = $post['type_filter'];
            }
            if (isset($post['name_filter'])) {
                $filters->name_filter = $post['name_filter'];
            }
            if (isset($post['date_from'])) {
                $filters->date_from = $post['date_from'];
            }
            if (isset($post['date_to'])) {
                $filters->date_to = $post['date_to'];
            }
            if (isset($post['status_filter'])) {
                $filters->status_filter = $post['status_filter'];
            }
            if (isset($post['nbshow']) && is_numeric($post['nbshow'])) {
                $filters->show = (int)$post['nbshow'];
            }
        }

        $this->session->$filter_name = $filters;

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
    }

    public function show(Request $request, Response $response, int $id): Response
    {
        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        $event = $session->getEvent();

        if (!$event->canAccess($this->login)) {
            $this->flash->addMessage('error_detected', _T('You do not have permission to view this session.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Restricted groups: resolve names once for the Information block.
        $event->loadGroups();
        $restricted_group_names = [];
        $eventGroupIds = $event->getGroups();
        if (!empty($eventGroupIds)) {
            try {
                $select = $this->zdb->select('groups');
                $select->columns(['id_group', 'group_name']);
                $select->where->in('id_group', $eventGroupIds);
                $select->order('group_name ASC');
                foreach ($this->zdb->execute($select) as $row) {
                    $restricted_group_names[] = (string)$row->group_name;
                }
            } catch (\Throwable $e) {
                Analog::log('Error loading group names for event #' . $event->getId() . ': ' . $e->getMessage(), Analog::ERROR);
            }
        }

        // Load registrations for this session
        $regs_repo = new Registrations($this->zdb);
        $registrations = $regs_repo->getForSession($id);

        // Check if current user is registered or on waitlist
        $is_registered = false;
        $is_on_waitlist = false;
        $waitlist_position = 0;
        if ($this->login->isLogged() && !$this->login->isSuperAdmin()) {
            $memberId = (int)$this->login->id;
            $is_registered = Registration::isRegistered($this->zdb, $id, $memberId);
            if (!$is_registered) {
                $wlEntry = Waitlist::findEntry($this->zdb, $id, $memberId);
                if ($wlEntry !== null) {
                    $is_on_waitlist = true;
                    $waitlist_position = $wlEntry->getPosition();
                }
            }
        }

        // Load instructors for this session
        $instructors = SessionInstructor::getForSession($this->zdb, $id);

        $is_instructor_for_load = false;
        if ($this->login->isLogged() && !$this->login->isSuperAdmin() && $this->login->id !== null) {
            $is_instructor_for_load = SessionInstructor::isInstructor($this->zdb, $id, (int)$this->login->id);
        }
        $is_session_manager_load = $this->login->isAdmin() || $this->login->isStaff() || $is_instructor_for_load;

        // Phase 72: members can see the registered + waitlist lists on the fiche
        // seance (read-only -- actions like cancel/export/mail stay manager-gated
        // in the template). Charge waitlist_entries unconditionally so the right
        // column "Waitlist" section renders for every logged-in user.
        $waitlist_count = Waitlist::getCount($this->zdb, $id);
        $waitlist_entries = Waitlist::getForSession($this->zdb, $id);

        // Batch-load display data (sname + nickname) for everyone shown in
        // the registered/waitlist/instructor blocks — one SELECT instead of
        // one `new Adherent()` per row.
        $memberIdsToDisplay = [];
        foreach ($registrations as $reg) {
            $memberIdsToDisplay[$reg->getMemberId()] = true;
        }
        foreach ($waitlist_entries as $wl) {
            $memberIdsToDisplay[$wl->getMemberId()] = true;
        }
        foreach ($instructors as $instr) {
            $memberIdsToDisplay[$instr->getMemberId()] = true;
        }
        $memberDisplay = $this->batchLoadMemberDisplay(array_keys($memberIdsToDisplay));
        $unknown = _T('Unknown member', 'courses');

        $members = [];
        $nicknames = [];
        foreach ($registrations as $reg) {
            $mid = $reg->getMemberId();
            $members[$mid] = $memberDisplay[$mid]['sname'] ?? $unknown;
            if (!empty($memberDisplay[$mid]['nickname'])) {
                $nicknames[$mid] = $memberDisplay[$mid]['nickname'];
            }
        }
        foreach ($waitlist_entries as $wl) {
            $mid = $wl->getMemberId();
            if (!isset($members[$mid])) {
                $members[$mid] = $memberDisplay[$mid]['sname'] ?? $unknown;
                if (!empty($memberDisplay[$mid]['nickname'])) {
                    $nicknames[$mid] = $memberDisplay[$mid]['nickname'];
                }
            }
        }
        $instructor_members = [];
        foreach ($instructors as $instr) {
            $mid = $instr->getMemberId();
            $instructor_members[$mid] = $memberDisplay[$mid]['sname'] ?? $unknown;
        }

        // Detection passive des inscriptions hors groupe, pendant de la Phase 48
        // cote adherent ("Mes inscriptions") : un membre inscrit avant d'avoir
        // change de groupe reste dans la liste, et rien ne le signalait a celui
        // qui fait le pointage. Meme regle qu'a l'inscription (appartenance
        // directe a groups_members, sans expansion foyer) : c'est exactement ce
        // que doRegister/doRegisterChild verifient, donc un membre marque ici
        // n'obtiendrait plus l'inscription aujourd'hui.
        $out_of_group_regs = [];
        if (!empty($eventGroupIds) && !empty($registrations)) {
            $reg_member_ids = [];
            foreach ($registrations as $reg) {
                $reg_member_ids[$reg->getMemberId()] = true;
            }
            $in_required_group = [];
            $group_check_ok = true;
            try {
                $select = $this->zdb->select('groups_members');
                $select->columns(['id_adh']);
                $select->where->in('id_adh', array_keys($reg_member_ids));
                $select->where->in('id_group', $eventGroupIds);
                foreach ($this->zdb->execute($select) as $row) {
                    $in_required_group[(int)$row->id_adh] = true;
                }
            } catch (\Throwable $e) {
                // Sans reponse fiable, ne rien signaler : marquer tout le monde
                // hors groupe serait pire que ne rien dire.
                $group_check_ok = false;
                Analog::log(
                    'Error checking member groups for out-of-group flag on session #' . $id
                        . ': ' . $e->getMessage(),
                    Analog::ERROR
                );
            }
            if ($group_check_ok) {
                foreach ($registrations as $reg) {
                    if ($reg->getId() !== null && !isset($in_required_group[$reg->getMemberId()])) {
                        $out_of_group_regs[$reg->getId()] = true;
                    }
                }
            }
        }

        $has_instructor = SessionInstructor::hasInstructor($this->zdb, $id);
        $is_instructor = $is_instructor_for_load;
        $is_session_manager = $is_session_manager_load;

        // Phase 75: when the event declares "no instructor needed", we display
        // the organizer (= event creator) as the point of contact instead of
        // the instructors section. Load the creator's display name once.
        $organizer_name = '';
        if ($event->isInstructorNotNeeded()) {
            $creatorId = $event->getCreatorId();
            if ($creatorId > 0) {
                $organizerDisplay = $this->batchLoadMemberDisplay([$creatorId]);
                $organizer_name = $organizerDisplay[$creatorId]['sname'] ?? '';
            }
        }

        // For session managers (staff or session instructors): load eligible
        // instructors (group managers of the event's groups) so they can
        // assign/replace co-instructors. Group managers get the list too, read
        // only, to see who declared themselves available on that day.
        $eligible_instructors = [];
        if ($is_session_manager || $this->login->isGroupManager()) {
            $eligible_instructors = SessionInstructor::getEligibleInstructors($this->zdb, $event);
            // Remove already assigned instructors
            foreach ($instructors as $instr) {
                unset($eligible_instructors[$instr->getMemberId()]);
            }
        }

        // Declared availability of the eligible instructors on the session day,
        // for an upcoming session that needs an instructor. "busy" = already
        // leading another session at an overlapping time that day.
        $available_instructors = [];
        $absent_instructors = [];
        if (
            !empty($eligible_instructors)
            && !$event->isInstructorNotNeeded()
            && $session->getStatus() !== Session::STATUS_CANCELLED
            && $session->getSessionDate() >= date('Y-m-d')
        ) {
            $statuses = InstructorAvailability::getStatusOn(
                $this->zdb,
                array_keys($eligible_instructors),
                $session->getSessionDate()
            );
            foreach ($statuses as $mid => $status) {
                if (!isset($eligible_instructors[$mid])) {
                    continue;
                }
                $entry = ['name' => $eligible_instructors[$mid], 'comment' => $status['comment']];
                if ($status['kind'] === InstructorAvailability::KIND_ABSENT) {
                    $absent_instructors[$mid] = $entry;
                } else {
                    $entry['busy'] = SessionInstructor::hasOverlappingSession(
                        $this->zdb,
                        $mid,
                        $session->getSessionDate(),
                        $session->getStartTime(),
                        $session->getEndTime(),
                        (int)$session->getId()
                    );
                    $available_instructors[$mid] = $entry;
                }
            }
            uasort($available_instructors, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
            uasort($absent_instructors, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        }

        // Soliciting an instructor: same upcoming-session conditions, and the
        // status of the requests already made so the page does not offer to
        // ask twice.
        $can_solicit = !empty($eligible_instructors)
            && !$event->isInstructorNotNeeded()
            && $session->getStatus() !== Session::STATUS_CANCELLED
            && $session->getSessionDate() >= date('Y-m-d')
            && InstructorSolicitationController::canSolicit($this->zdb, $this->login, $session, $event);
        $solicitation_statuses = $can_solicit
            ? InstructorSolicitation::getStatusesForSession($this->zdb, $id)
            : [];

        // Load the current user's household (for the linked-member picker).
        // `$children` / `$children_registered` keep their names: the template
        // contract is unchanged, only the set widened from "my children" to
        // "the other members of my household" (parent + siblings included).
        $children = [];
        $children_registered = [];
        // Display name of the logged-in member ("Myself" line of the register
        // dropdown). Loaded through the batch helper below rather than a full
        // Adherent, which is why it lives outside the try.
        $current_member_name = '';
        $current_member_nickname = '';
        $parent_eligible = false; // fail-secure default
        $eventGroups = [];
        $eligibility_set = []; // [memberId => true] — populated below
        if ($this->login->isLogged() && !$this->login->isSuperAdmin() && $this->login->id !== null) {
            // Compute eligibility outside the Adherent try/catch so an Adherent load failure
            // cannot leave parent_eligible at its default value and accidentally grant access.
            $currentMemberId = (int)$this->login->id;
            // Phase 47.2 follow-up: parent eligibility check (active + status +
            // cotisation) outside the try so a children-load failure cannot
            // accidentally grant access. If the SQL itself fails, set is empty
            // -> parent_eligible becomes false (fail-closed).
            $eligibility_set = RegistrationsController::batchEligibleMemberIds(
                $this->zdb,
                [$currentMemberId]
            );
            $parent_eligible = $event->canRegisterSelf($this->login)
                && isset($eligibility_set[$currentMemberId]);
            $eventGroups = $event->getGroups(); // already loaded by canRegisterSelf()

            try {
                // Household::linkedMemberIds() already filters out self and any
                // invalid id, so the list is directly usable.
                $validChildIds = Household::linkedMemberIds($this->zdb, $currentMemberId);

                // Phase 47.2 follow-up: also compute eligibility for the children
                // (single SQL query) and merge into the existing parent set.
                if (!empty($validChildIds)) {
                    $eligibility_set += RegistrationsController::batchEligibleMemberIds(
                        $this->zdb,
                        $validChildIds
                    );
                }

                // Batch-load group memberships for all children if event has group restrictions
                $childrenInGroup = [];
                if (!empty($eventGroups) && !empty($validChildIds)) {
                    try {
                        $groupSelect = $this->zdb->select('groups_members');
                        $groupSelect->columns(['id_adh']);
                        $groupSelect->where->in('id_adh', $validChildIds);
                        $groupSelect->where->in('id_group', $eventGroups);
                        $groupSelect->quantifier('DISTINCT');
                        $groupResults = $this->zdb->execute($groupSelect);
                        foreach ($groupResults as $gr) {
                            $childrenInGroup[(int)$gr->id_adh] = true;
                        }
                    } catch (\Throwable $e) {
                        Analog::log('Error batch-loading children group memberships: ' . $e->getMessage(), Analog::ERROR);
                    }
                }

                // Batch-load display data for the member and every linked member
                // at once instead of one Adherent each (= one SELECT each).
                $childDisplay = $this->batchLoadMemberDisplay(
                    array_merge([$currentMemberId], $validChildIds)
                );
                $current_member_name     = $childDisplay[$currentMemberId]['sname'] ?? '';
                $current_member_nickname = $childDisplay[$currentMemberId]['nickname'] ?? '';

                foreach ($validChildIds as $childId) {
                    $childName     = $childDisplay[$childId]['sname']    ?? '';
                    $childNickname = $childDisplay[$childId]['nickname'] ?? '';

                    // A registered child always appears (so the unregister button is always shown),
                    // regardless of current group membership (group may have changed after registration).
                    $isRegistered = Registration::isRegistered($this->zdb, $id, $childId);
                    if ($isRegistered) {
                        $children[$childId] = ['name' => $childName, 'nickname' => $childNickname];
                        $children_registered[] = $childId;
                        continue;
                    }

                    // For non-registered children: filter by event groups before offering registration.
                    if (!empty($eventGroups) && !isset($childrenInGroup[$childId])) {
                        continue;
                    }
                    // Phase 47.2 follow-up: skip children who fail any of the 3
                    // eligibility conditions (active + status + cotisation). The
                    // handler would block them anyway — don't even offer the option.
                    if (!isset($eligibility_set[$childId])) {
                        continue;
                    }

                    $children[$childId] = ['name' => $childName, 'nickname' => $childNickname];
                }
            } catch (\Throwable $e) {
                Analog::log('Error loading household for member #' . ((int)$this->login->id) . ': ' . $e->getMessage(), Analog::ERROR);
            }
        }

        // Load eligible members for walk-in attendance (past or today sessions)
        $walkin_eligible_members = [];
        $can_mark_attendance = ($is_session_manager || $this->login->isGroupManager())
            && $session->getSessionDate() <= date('Y-m-d');
        if ($can_mark_attendance) {
            $event->loadGroups();
            $eventGroups = $event->getGroups();
            try {
                $select = $this->zdb->select(\Galette\Entity\Adherent::TABLE, 'a');
                $select->columns(['id_adh', 'nom_adh', 'prenom_adh', 'pseudo_adh']);
                // Phase 47.2: exclude members with the "Non member" status
                // (statuts.priorite_statut >= 99 by Galette convention).
                $select->join(
                    ['s' => PREFIX_DB . 'statuts'],
                    'a.id_statut = s.id_statut',
                    []
                );

                if (!empty($eventGroups)) {
                    $select->join(
                        ['gm' => PREFIX_DB . 'groups_members'],
                        'a.id_adh = gm.id_adh',
                        []
                    );
                    $select->where->in('gm.id_group', $eventGroups);
                    $select->quantifier('DISTINCT');
                }

                $select->where->equalTo('a.activite_adh', true);
                $select->where->lessThan('s.priorite_statut', 99);
                // Cotisation a jour : exempte OU date_echeance dans le futur
                $today = date('Y-m-d');
                $select->where->expression(
                    '(a.bool_exempt_adh = 1 OR a.date_echeance >= ?)',
                    [$today]
                );
                $select->order(['a.nom_adh ASC', 'a.prenom_adh ASC']);
                $results = $this->zdb->execute($select);

                // Get already registered member IDs
                $registered_ids = [];
                foreach ($registrations as $reg) {
                    $registered_ids[] = $reg->getMemberId();
                }

                foreach ($results as $r) {
                    $mid = (int)$r->id_adh;
                    if (in_array($mid, $registered_ids)) {
                        continue;
                    }
                    $name = trim(($r->prenom_adh ?? '') . ' ' . ($r->nom_adh ?? ''));
                    $nickname = !empty($r->pseudo_adh) ? (string)$r->pseudo_adh : '';
                    $walkin_eligible_members[$mid] = [
                        'name' => $name,
                        'nickname' => $nickname,
                    ];
                }
            } catch (\Throwable $e) {
                // Silently fail
            }
        }

        $this->view->render(
            $response,
            $this->getTemplate('pages/session_show'),
            [
                'page_title' => $event->getName() . ' - ' . $session->getFormattedDateLong(),
                'session' => $session,
                'event' => $event,
                'registrations' => $registrations,
                'members' => $members,
                'nicknames' => $nicknames,
                'out_of_group_regs' => $out_of_group_regs,
                'is_registered' => $is_registered,
                'is_on_waitlist' => $is_on_waitlist,
                'waitlist_position' => $waitlist_position,
                'waitlist_count' => $waitlist_count,
                'waitlist_entries' => $waitlist_entries,
                'instructors' => $instructors,
                'instructor_members' => $instructor_members,
                'has_instructor' => $has_instructor,
                'is_instructor' => $is_instructor,
                'is_session_manager' => $is_session_manager,
                'eligible_instructors' => $eligible_instructors,
                'available_instructors' => $available_instructors,
                'absent_instructors' => $absent_instructors,
                'can_solicit' => $can_solicit,
                'solicitation_statuses' => $solicitation_statuses,
                'children' => $children,
                'children_registered' => $children_registered,
                'parent_eligible' => $parent_eligible,
                'current_member_name' => $current_member_name,
                'current_member_nickname'  => $current_member_nickname,
                'walkin_eligible_members' => $walkin_eligible_members,
                'restricted_group_names' => $restricted_group_names,
                'organizer_name' => $organizer_name,
            ]
        );
        return $response;
    }

    /**
     * Where an instructor change sends the user back: the page it was made
     * from when it says so (redirect_to), the session detail page otherwise.
     * The instructor planning also gives the first day it showed.
     */
    private function instructorReturnUrl(mixed $post, int $id): string
    {
        $redirectTo = is_array($post) ? (string)($post['redirect_to'] ?? '') : '';
        if ($redirectTo === 'my_instructor_sessions') {
            return $this->routeparser->urlFor('coursesMyInstructorSessions');
        }
        if ($redirectTo === 'instructor_planning') {
            $from = (string)($post['from'] ?? '');
            return $this->routeparser->urlFor('coursesInstructorPlanning')
                . (InstructorAvailability::isValidDate($from) ? '?from=' . $from : '');
        }
        return $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]);
    }

    public function doAssignInstructor(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $post = $request->getParsedBody();
        $returnUrl = $this->instructorReturnUrl($post, $id);

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // A cancelled session will not happen — no instructor can be assigned to it.
        if ($session->getStatus() === Session::STATUS_CANCELLED) {
            $this->flash->addMessage(
                'error_detected',
                _T('This session has been cancelled.', 'courses')
            );
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // Phase 75: this event declared "no instructor needed" — block assignment.
        if ($session->getEvent()->isInstructorNotNeeded()) {
            $this->flash->addMessage(
                'error_detected',
                _T('This event does not need an instructor.', 'courses')
            );
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        $memberId = is_array($post) ? (int)($post['member_id'] ?? 0) : 0;
        if ($memberId <= 0) {
            $this->flash->addMessage('error_detected', _T('Please select a member.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        if (SessionInstructor::isInstructor($this->zdb, $id, $memberId)) {
            $this->flash->addMessage('warning_detected', _T('This member is already an instructor for this session.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // Phase 61: block double-booking — an instructor cannot run two
        // overlapping sessions on the same day.
        if (SessionInstructor::hasOverlappingSession($this->zdb, $memberId, $session->getSessionDate(), $session->getStartTime(), $session->getEndTime(), $id)) {
            $this->flash->addMessage('error_detected', _T('This member already runs another session at the same time on this day.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // A manager cannot overrule a declared absence: the instructor lifts
        // it by volunteering, or removes the period.
        if (InstructorAvailability::isAbsentOn($this->zdb, $memberId, $session->getSessionDate())) {
            $this->flash->addMessage('error_detected', _T('This member is declared absent on that day.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        $wasWithoutInstructor = !SessionInstructor::hasInstructor($this->zdb, $id);

        $instructor = new SessionInstructor($this->zdb);
        $instructor->setSessionId($id);
        $instructor->setMemberId($memberId);
        $instructor->setAssignedBy($this->login->isSuperAdmin() ? null : (int)$this->login->id);

        try {
            if ($instructor->store()) {
                $this->history->add(
                    _T('[Courses] Instructor assigned to session', 'courses'),
                    HistoryLabel::join(
                        HistoryLabel::session($session),
                        HistoryLabel::member($this->zdb, $memberId)
                    )
                );
                $this->flash->addMessage('success_detected', _T('Instructor has been assigned.', 'courses'));

                if ($wasWithoutInstructor) {
                    $event = $session->getEvent();
                    $instructorMember = new \Galette\Entity\Adherent($this->zdb, $memberId);
                    $notification = new CourseNotification($this->zdb, $this->preferences, new PluginPreferences($this->zdb), new MemberPreferences($this->zdb), $this->history);
                    $notification->notifyInstructorAssigned($session, $event, (string)$instructorMember->sname);
                }
            } else {
                $this->flash->addMessage('error_detected', _T('An error occurred assigning the instructor.', 'courses'));
            }
        } catch (\Throwable $e) {
            $this->flash->addMessage('error_detected', _T('An error occurred assigning the instructor.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $returnUrl);
    }

    public function doRemoveInstructor(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        $post = $request->getParsedBody();
        $memberId = (int)($post['member_id'] ?? 0);
        if ($memberId <= 0) {
            $this->flash->addMessage('error_detected', _T('Please select a member.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $entry = SessionInstructor::findEntry($this->zdb, $id, $memberId);
        if ($entry === null) {
            $this->flash->addMessage('error_detected', _T('Instructor not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        if ($entry->remove()) {
            $this->history->add(
                _T('[Courses] Instructor removed from session', 'courses'),
                HistoryLabel::join(
                    HistoryLabel::session($session),
                    HistoryLabel::member($this->zdb, $memberId)
                )
            );
            $this->flash->addMessage('success_detected', _T('Instructor has been removed.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred removing the instructor.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    public function doVolunteerInstructor(Request $request, Response $response, int $id): Response
    {
        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        $memberId = (int)$this->login->id;
        if ($memberId <= 0) {
            return $response->withStatus(302)->withHeader("Location", $this->routeparser->urlFor("coursesSessions"));
        }

        // Actions triggered from the "My instructor sessions" page carry
        // redirect_to=my_instructor_sessions so the page reloads with fresh
        // data (the volunteered session leaves the "Find a session" tab and
        // appears under "My instructor sessions"). Default: session detail page.
        // The instructor planning sends redirect_to=instructor_planning, with
        // the first day it showed.
        $post = $request->getParsedBody();
        $returnUrl = $this->instructorReturnUrl($post, $id);
        $redirectTo = is_array($post) ? (string)($post['redirect_to'] ?? '') : '';

        // A cancelled session will not happen — no instructor can be assigned to it.
        if ($session->getStatus() === Session::STATUS_CANCELLED) {
            $this->flash->addMessage(
                'error_detected',
                _T('This session has been cancelled.', 'courses')
            );
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // Phase 75: this event declared "no instructor needed" — block volunteering.
        if ($session->getEvent()->isInstructorNotNeeded()) {
            $this->flash->addMessage(
                'error_detected',
                _T('This event does not need an instructor.', 'courses')
            );
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // Eligibility: admin/staff can self-assign for any session.
        // Group managers must manage one of the event's groups (or no group restriction).
        $event = $session->getEvent();
        $event->loadGroups();
        $eventGroups = $event->getGroups();
        $canVolunteer = false;
        if ($this->login->isAdmin() || $this->login->isStaff()) {
            $canVolunteer = true;
        } elseif (empty($eventGroups)) {
            $canVolunteer = true; // no group restriction
        } else {
            $managed = $this->login->getManagedGroups();
            foreach ($eventGroups as $gid) {
                if (in_array($gid, $managed)) {
                    $canVolunteer = true;
                    break;
                }
            }
        }

        if (!$canVolunteer) {
            $this->flash->addMessage('error_detected', _T('You do not manage any group associated with this event.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        if (SessionInstructor::isInstructor($this->zdb, $id, $memberId)) {
            $this->flash->addMessage('warning_detected', _T('You are already an instructor for this session.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        // Phase 61: block double-booking — cannot volunteer on a session that
        // overlaps another session already assigned to this instructor.
        if (SessionInstructor::hasOverlappingSession($this->zdb, $memberId, $session->getSessionDate(), $session->getStartTime(), $session->getEndTime(), $id)) {
            $this->flash->addMessage('error_detected', _T('You already run another session at the same time on this day.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $returnUrl);
        }

        $wasWithoutInstructor = !SessionInstructor::hasInstructor($this->zdb, $id);

        $instructor = new SessionInstructor($this->zdb);
        $instructor->setSessionId($id);
        $instructor->setMemberId($memberId);
        $instructor->setAssignedBy($memberId);

        try {
            if ($instructor->store()) {
                $this->history->add(
                    _T('[Courses] Instructor volunteered for session', 'courses'),
                    HistoryLabel::join(
                        HistoryLabel::session($session),
                        HistoryLabel::member($this->zdb, $memberId)
                    )
                );
                $this->flash->addMessage('success_detected', _T('You have been assigned as instructor.', 'courses'));

                // Volunteering on a day declared absent means being available
                // after all: that day leaves the absence periods.
                if (InstructorAvailability::liftAbsenceOn($this->zdb, $memberId, $session->getSessionDate())) {
                    $this->flash->addMessage('success_detected', _T('Your absence on that day has been lifted.', 'courses'));
                }

                if ($wasWithoutInstructor) {
                    $instructorMember = new \Galette\Entity\Adherent($this->zdb, $memberId);
                    $notification = new CourseNotification($this->zdb, $this->preferences, new PluginPreferences($this->zdb), new MemberPreferences($this->zdb), $this->history);
                    $notification->notifyInstructorAssigned($session, $event, (string)$instructorMember->sname);
                }

                // Phase 71: append #tab=mine when returning to the My-instructor page,
                // so the JS auto-switches and pulses the "Mes seances moniteur" tab
                // to surface that the volunteered session is now listed there.
                $successUrl = $redirectTo === 'my_instructor_sessions'
                    ? $this->routeparser->urlFor('coursesMyInstructorSessions') . '#tab=mine'
                    : $returnUrl;
                return $response
                    ->withStatus(302)
                    ->withHeader('Location', $successUrl);
            }
            $this->flash->addMessage('error_detected', _T('An error occurred.', 'courses'));
        } catch (\Throwable $e) {
            $this->flash->addMessage('error_detected', _T('An error occurred.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $returnUrl);
    }

    /**
     * An assigned instructor declares they will not be able to lead the session.
     *
     * Unlike doRemoveInstructor (a manager removing someone, silently), this is
     * the instructor withdrawing themselves, see InstructorWithdrawal.
     */
    public function doDeclareInstructorAbsence(Request $request, Response $response, int $id): Response
    {
        $returnUrl = $this->routeparser->urlFor('coursesMyInstructorSessions');

        $memberId = (int)$this->login->id;
        if ($memberId <= 0) {
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        $entry = SessionInstructor::findEntry($this->zdb, $id, $memberId);
        if ($entry === null) {
            $this->flash->addMessage('error_detected', _T('You are not an instructor for this session.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        if ($session->getStatus() === Session::STATUS_CANCELLED) {
            $this->flash->addMessage('error_detected', _T('This session has been cancelled.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        // Declaring an absence the day before, or on the day itself, is allowed:
        // that is precisely when the managers most need to know.
        if ($session->getSessionDate() < date('Y-m-d')) {
            $this->flash->addMessage('error_detected', _T('This session is already over.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        $post = $request->getParsedBody();
        $reason = trim((string)(is_array($post) ? ($post['absence_reason'] ?? '') : ''));
        $reason = mb_substr($reason, 0, 255);

        $withdrawal = new InstructorWithdrawal($this->zdb, $this->preferences, $this->history);
        $outcome = $withdrawal->withdraw($entry, $session, $reason !== '' ? $reason : null);
        if ($outcome === InstructorWithdrawal::FAILED) {
            $this->flash->addMessage('error_detected', _T('An error occurred.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $returnUrl);
        }

        // Mark the whole day absent, so the managers looking for a replacement
        // do not see this instructor among the available ones.
        InstructorAvailability::recordAbsence($this->zdb, $memberId, $session->getSessionDate(), $reason !== '' ? $reason : null);

        if ($outcome === InstructorWithdrawal::MANAGERS_ALERTED) {
            $this->flash->addMessage(
                'success_detected',
                _T('Your absence has been recorded. The session has no instructor any more: the group managers have been informed.', 'courses')
            );
        } elseif ($outcome === InstructorWithdrawal::ALERT_FAILED) {
            $this->flash->addMessage(
                'warning_detected',
                _T('Your absence has been recorded, but the group managers could not be informed: please warn them yourself, the session has no instructor any more.', 'courses')
            );
        } else {
            $this->flash->addMessage('success_detected', _T('Your absence has been recorded.', 'courses'));
        }

        return $response->withStatus(302)->withHeader('Location', $returnUrl . '#tab=mine');
    }

    public function doClose(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if ($session->getStatus() !== Session::STATUS_OPEN) {
            $this->flash->addMessage('error_detected', _T('Only open sessions can be closed.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $session->setStatus(Session::STATUS_CLOSED);

        if ($session->store()) {
            $this->history->add(
                _T('[Courses] Session closed', 'courses'),
                HistoryLabel::session($session)
            );

            // Purge waitlist silently (closing is temporary, no notification needed)
            $purged = Waitlist::clearForSession($this->zdb, $id);
            if (!empty($purged)) {
                $this->history->add(
                    _T('[Courses] Waitlist purged after closing', 'courses'),
                    HistoryLabel::join(
                        HistoryLabel::session($session),
                        sprintf(_T('%d member(s) removed from the waitlist', 'courses'), count($purged))
                    )
                );
            }

            $this->flash->addMessage('success_detected', _T('Session has been closed. Members can no longer register.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred closing the session.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    public function doReopen(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if ($session->getStatus() !== Session::STATUS_CLOSED) {
            $this->flash->addMessage('error_detected', _T('Only closed sessions can be reopened.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $session->setStatus(Session::STATUS_OPEN);

        if ($session->store()) {
            $this->history->add(
                _T('[Courses] Session reopened', 'courses'),
                HistoryLabel::session($session)
            );
            $this->flash->addMessage('success_detected', _T('Session has been reopened. Members can register again.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred reopening the session.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    public function doCancel(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if ($session->getStatus() !== Session::STATUS_OPEN) {
            $this->flash->addMessage('error_detected', _T('This session cannot be cancelled.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $post = $request->getParsedBody();
        $reason = !empty($post['cancellation_reason']) ? trim($post['cancellation_reason']) : null;
        $comment = !empty($post['cancellation_comment']) ? trim($post['cancellation_comment']) : null;

        $session->setStatus(Session::STATUS_CANCELLED);
        $session->setCancellationReason($reason);
        $session->setCancellationComment($comment);

        if ($session->store()) {
            $this->history->add(
                _T('[Courses] Session cancelled', 'courses'),
                HistoryLabel::join(
                    HistoryLabel::session($session),
                    sprintf(_T('reason: %s', 'courses'), $session->getCancellationReasonLabel()),
                    $comment
                )
            );
            $event = $session->getEvent();
            $notification = new CourseNotification($this->zdb, $this->preferences, new PluginPreferences($this->zdb), new MemberPreferences($this->zdb), $this->history);

            // Notify registered members
            $notification->notifySessionCancellation($session, $event, $reason, $comment);

            // Purge waitlist and notify waiting members
            $waitlistMemberIds = Waitlist::clearForSession($this->zdb, $id);
            if (!empty($waitlistMemberIds)) {
                $this->history->add(
                    _T('[Courses] Waitlist purged after cancellation', 'courses'),
                    HistoryLabel::join(
                        HistoryLabel::session($session),
                        sprintf(_T('%d member(s) removed from the waitlist', 'courses'), count($waitlistMemberIds))
                    )
                );
                $notification->notifyWaitlistSessionCancellation($session, $event, $waitlistMemberIds, $reason, $comment);
            }

            $this->flash->addMessage('success_detected', _T('Session has been cancelled.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred cancelling the session.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    /**
     * Reactivate a cancelled session
     */
    public function doReactivate(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if ($session->getStatus() !== Session::STATUS_CANCELLED) {
            $this->flash->addMessage('error_detected', _T('Only cancelled sessions can be reactivated.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $session->setStatus(Session::STATUS_OPEN);
        $session->setCancellationReason(null);
        $session->setCancellationComment(null);

        if ($session->store()) {
            $this->history->add(
                _T('[Courses] Session reactivated', 'courses'),
                HistoryLabel::session($session)
            );

            $event = $session->getEvent();
            $notification = new CourseNotification(
                $this->zdb,
                $this->preferences,
                new PluginPreferences($this->zdb),
                new MemberPreferences($this->zdb),
                $this->history
            );

            if (SessionInstructor::hasInstructor($this->zdb, $id)) {
                // Session already has a monitor: notify eligible members directly
                $instructors = SessionInstructor::getForSession($this->zdb, $id);
                $instructorName = '';
                if (!empty($instructors)) {
                    $adh = new \Galette\Entity\Adherent($this->zdb, $instructors[0]->getMemberId());
                    $instructorName = (string)$adh->sname;
                }
                $notification->notifyInstructorAssigned($session, $event, $instructorName);
            } else {
                // No monitor yet: notify group managers so they can volunteer.
                // Reactivation = the session is back in circulation, equivalent
                // to a fresh session creation -> use notifyNewSessions (single
                // session passed as a 1-element array). Same template as
                // regular session creation, dates_list contains the one date.
                $notification->notifyNewSessions($event, [$session]);
            }

            $this->flash->addMessage('success_detected', _T('Session has been reactivated.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred reactivating the session.', 'courses'));
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    /**
     * Delete a session for good — super admin only.
     *
     * One notch beyond "cancel", and meant to stay there. Cancelling keeps the
     * row, its registrations and its audit trail, tells the members why, and is
     * what a session manager reaches for when a session does not happen.
     * Deleting drops the row and everything hanging off it — registrations,
     * waitlist, instructor assignments, queued notifications, all through the
     * ON DELETE CASCADE constraints — and warns nobody. It is the repair tool
     * for sessions that should never have existed: a wrong date, a duplicate
     * left by a mis-set slot, a leftover from an event being reshaped.
     */
    public function doRemove(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSuperAdmin(
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Read everything needed for the history entry and the redirect while
        // the row still exists.
        $eventId = $session->getEventId();
        $label = sprintf(
            'session #%d — %s %s-%s — event #%d',
            $id,
            $session->getSessionDate(),
            $session->getStartTime(),
            $session->getEndTime(),
            $eventId
        );
        // Human-readable label for the history entry: the row is about to
        // disappear, so it could not be resolved after the deletion.
        $human = HistoryLabel::session($session);
        $registrations = $session->getCurrentRegistrations();
        $waiting = Waitlist::getCount($this->zdb, $id);

        try {
            $removed = $session->remove();
        } catch (\Throwable $e) {
            Analog::log('Unable to delete ' . $label . ': ' . $e->getMessage(), Analog::ERROR);
            $removed = false;
        }

        if ($removed) {
            $this->history->add(
                _T('[Courses] Session deleted', 'courses'),
                HistoryLabel::join(
                    $human,
                    sprintf(
                        _T('%1$d registration(s), %2$d on the waitlist', 'courses'),
                        $registrations,
                        $waiting
                    )
                )
            );
            $this->flash->addMessage('success_detected', _T('Session has been deleted.', 'courses'));
        } else {
            $this->flash->addMessage('error_detected', _T('An error occurred deleting the session.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        // The session page is gone: land on the event, which lists what is left.
        return $response
            ->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesEventShow', ['id' => (string)$eventId]));
    }

    /**
     * Edit session max_capacity. If capacity is increased and there is a waitlist,
     * promote as many people as new spots allow (FIFO), with notification.
     */
    public function doEditCapacity(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Phase 77: capacity edits triggered from the waitlist panel make no
        // sense on past sessions (the auto-promotion they enable is blocked).
        if ($session->getSessionDate() < date('Y-m-d')) {
            $this->flash->addMessage(
                'error_detected',
                _T('Capacity cannot be changed on past sessions.', 'courses')
            );
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $post = $request->getParsedBody();
        $rawCapacity = trim((string)($post['max_capacity'] ?? ''));
        $newCapacity = $rawCapacity === '' ? null : (int)$rawCapacity;

        // Capacity can only be increased, never decreased
        $oldCapacity = $session->getMaxCapacity();
        if ($newCapacity !== null && $oldCapacity !== null && $newCapacity < $oldCapacity) {
            $this->flash->addMessage(
                'error_detected',
                sprintf(_T('Capacity cannot be decreased (current: %d).', 'courses'), $oldCapacity)
            );
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }
        if ($newCapacity !== null && $newCapacity < $session->getCurrentRegistrations()) {
            $this->flash->addMessage(
                'error_detected',
                sprintf(_T('Minimum: %d (current registrations)', 'courses'), $session->getCurrentRegistrations())
            );
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $oldCapacity = $session->getMaxCapacity();
        $session->setMaxCapacity($newCapacity);
        $session->store();

        $this->history->add(
            _T('[Courses] Session capacity updated', 'courses'),
            HistoryLabel::join(
                HistoryLabel::session($session),
                sprintf(
                    _T('capacity: %1$s -> %2$s', 'courses'),
                    $oldCapacity ?? _T('Unlimited', 'courses'),
                    $newCapacity ?? _T('Unlimited', 'courses')
                )
            )
        );

        // Auto-promote from waitlist if capacity increased
        $promoted = 0;
        $capacityIncreased = ($newCapacity === null)
            || ($oldCapacity !== null && $newCapacity > $oldCapacity);

        if ($capacityIncreased && Waitlist::getCount($this->zdb, $id) > 0) {
            $event = $session->getEvent();
            $notification = new CourseNotification(
                $this->zdb,
                $this->preferences,
                new PluginPreferences($this->zdb),
                new MemberPreferences($this->zdb),
                $this->history
            );
            while (!$session->isFull() && ($memberId = Waitlist::promoteFirst($this->zdb, $session)) !== null) {
                $notification->notifyWaitlistPromotion($session, $event, $memberId);
                $promoted++;
                // Reload the session to get updated current_registrations count
                $session = new Session($this->zdb, $id);
            }
        }

        if ($promoted > 0) {
            $this->flash->addMessage(
                'success_detected',
                sprintf(_T('Session capacity updated. %d member(s) promoted from the waitlist.', 'courses'), $promoted)
            );
        } else {
            $this->flash->addMessage('success_detected', _T('Session capacity updated.', 'courses'));
        }

        return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    /**
     * Manually promote the next person on the waitlist.
     */
    public function doPromoteWaitlist(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Phase 77: waitlist management is not possible on past sessions.
        if ($session->getSessionDate() < date('Y-m-d')) {
            $this->flash->addMessage(
                'error_detected',
                _T('Waitlist management is not available for past sessions.', 'courses')
            );
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        // Manual promotion: the manager decides, capacity is not enforced.
        $memberId = Waitlist::promoteFirst($this->zdb, $session, true);
        if ($memberId === null) {
            $this->flash->addMessage('warning_detected', _T('The waitlist is empty.', 'courses'));
        } else {
            $event = $session->getEvent();
            $notification = new CourseNotification(
                $this->zdb,
                $this->preferences,
                new PluginPreferences($this->zdb),
                new MemberPreferences($this->zdb),
                $this->history
            );
            $notification->notifyWaitlistPromotion($session, $event, $memberId);
            $this->history->add(
                _T('[Courses] Member promoted from waitlist', 'courses'),
                HistoryLabel::join(
                    HistoryLabel::session($session),
                    HistoryLabel::member($this->zdb, $memberId)
                )
            );
            $this->flash->addMessage('success_detected', _T('Member promoted from the waitlist.', 'courses'));
        }

        return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    /**
     * Create a new session (same event + same time slots) and register all waitlisted members.
     */
    public function doSessionForWaitlist(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $source = new Session($this->zdb, $id);
        if ($source->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Phase 77: waitlist management is not possible on past sessions.
        if ($source->getSessionDate() < date('Y-m-d')) {
            $this->flash->addMessage(
                'error_detected',
                _T('Waitlist management is not available for past sessions.', 'courses')
            );
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $waitlist = Waitlist::getForSession($this->zdb, $id);
        if (empty($waitlist)) {
            $this->flash->addMessage('warning_detected', _T('The waitlist is empty.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $post = $request->getParsedBody();
        $newDate = trim((string)($post['new_date'] ?? ''));
        if ($newDate === '' || !\DateTime::createFromFormat('Y-m-d', $newDate)) {
            $this->flash->addMessage('error_detected', _T('A valid date is required to create the new session.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        // Create the new session copying all attributes from the source
        $newSession = new Session($this->zdb);
        $newSession->setEventId($source->getEventId());
        $newSession->setSessionDate($newDate);
        $newSession->setStartTime($source->getStartTime());
        $newSession->setEndTime($source->getEndTime());
        $newSession->setStatus(Session::STATUS_OPEN);
        $newSession->setMaxCapacity($source->getMaxCapacity());
        $newSession->store();

        $newId = $newSession->getId();
        if ($newId === null) {
            $this->flash->addMessage('error_detected', _T('An error occurred creating the new session.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        // Register all waitlisted members in the new session and purge the waitlist
        $event = $source->getEvent();
        $notification = new CourseNotification(
            $this->zdb,
            $this->preferences,
            new PluginPreferences($this->zdb),
            new MemberPreferences($this->zdb),
            $this->history
        );

        $registered = 0;
        foreach ($waitlist as $wlEntry) {
            $reg = new Registration($this->zdb);
            $reg->setSessionId($newId);
            $reg->setMemberId($wlEntry->getMemberId());
            $reg->setNbPersons($wlEntry->getNbPersons());
            $reg->store($newSession);
            // Notify each member they have been automatically registered in the new session
            $notification->notifyWaitlistPromotion($newSession, $event, $wlEntry->getMemberId());
            $registered++;
        }
        // Purge original waitlist
        Waitlist::clearForSession($this->zdb, $id);

        $this->history->add(
            _T('[Courses] New session created for waitlist', 'courses'),
            HistoryLabel::join(
                sprintf(_T('source: %s', 'courses'), HistoryLabel::session($source)),
                sprintf(_T('new session: %s', 'courses'), HistoryLabel::session($newSession)),
                sprintf(_T('%d member(s) registered', 'courses'), $registered)
            )
        );
        $this->flash->addMessage(
            'success_detected',
            sprintf(_T('New session created on %s. %d member(s) from the waitlist have been registered.', 'courses'), $newDate, $registered)
        );

        return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$newId]));
    }

    public function add(Request $request, Response $response): Response
    {
        return $response->withStatus(404);
    }

    public function doAdd(Request $request, Response $response): Response
    {
        return $response->withStatus(404);
    }

    public function edit(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if (!$this->canEditSession($session)) {
            $this->flash->addMessage('error_detected', _T('This session can no longer be edited.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $event = new Event($this->zdb, $session->getEventId());

        $this->view->render($response, $this->getTemplate('pages/session_edit'), [
            'page_title' => _T('Edit session', 'courses'),
            'session'    => $session,
            'event'      => $event,
        ]);
        return $response;
    }

    public function doEdit(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessSessionManager(
            $id,
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id])
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        if (!$this->canEditSession($session)) {
            $this->flash->addMessage('error_detected', _T('This session can no longer be edited.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
        }

        $post = $request->getParsedBody();
        $errors = [];

        $date       = trim((string)($post['session_date'] ?? ''));
        $startTime  = trim((string)($post['start_time'] ?? ''));
        $endTime    = trim((string)($post['end_time'] ?? ''));
        $capacity   = trim((string)($post['max_capacity'] ?? ''));

        if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = _T('Invalid date.', 'courses');
        }
        if ($startTime === '' || !preg_match('/^\d{2}:\d{2}$/', $startTime)) {
            $errors[] = _T('Invalid start time.', 'courses');
        }
        if ($endTime === '' || !preg_match('/^\d{2}:\d{2}$/', $endTime)) {
            $errors[] = _T('Invalid end time.', 'courses');
        }
        if ($startTime !== '' && $endTime !== '' && $endTime <= $startTime) {
            $errors[] = _T('End time must be after start time.', 'courses');
        }
        if ($date < date('Y-m-d')) {
            $errors[] = _T('Session date must be today or in the future.', 'courses');
        }
        $newCapacity = $capacity !== '' && is_numeric($capacity) && (int)$capacity > 0 ? (int)$capacity : null;
        $oldCapacity = $session->getMaxCapacity();
        if ($newCapacity !== null && $oldCapacity !== null && $newCapacity < $oldCapacity) {
            $errors[] = sprintf(_T('Capacity cannot be decreased (current: %d).', 'courses'), $oldCapacity);
        } elseif ($newCapacity !== null && $newCapacity < $session->getCurrentRegistrations()) {
            $errors[] = sprintf(_T('Minimum: %d (current registrations)', 'courses'), $session->getCurrentRegistrations());
        }

        if (!empty($errors)) {
            foreach ($errors as $err) {
                $this->flash->addMessage('error_detected', $err);
            }
            return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionEdit', ['id' => (string)$id]));
        }

        $session->setSessionDate($date);
        $session->setStartTime($startTime . ':00');
        $session->setEndTime($endTime . ':00');
        $session->setMaxCapacity($newCapacity);

        try {
            $session->store();
            $this->flash->addMessage('success_detected', _T('Session updated successfully.', 'courses'));
        } catch (\Throwable $e) {
            Analog::log('Error updating session #' . $id . ': ' . $e->getMessage(), Analog::ERROR);
            $this->flash->addMessage('error_detected', _T('An error occurred while saving the session.', 'courses'));
        }

        return $response->withStatus(302)->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    public function exportRegistrations(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessStaffOrGroupManager(
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]),
            _T('You do not have permission to export this session.', 'courses')
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        $event = $session->getEvent();

        // --- Batch-load registered members with a single JOIN query ---
        $regsData = [];
        try {
            $select = $this->zdb->select(Registration::TABLE, 'r');
            $select->columns(['id_registration', 'member_id', 'registration_date', 'status', 'nb_persons', 'nb_present']);
            $select->join(
                ['a' => PREFIX_DB . \Galette\Entity\Adherent::TABLE],
                'r.member_id = a.id_adh',
                ['nom_adh', 'prenom_adh', 'email_adh', 'pseudo_adh', 'tel_adh', 'gsm_adh']
            );
            $select->where(['r.session_id' => $id]);
            $select->where->notEqualTo('r.status', Registration::STATUS_CANCELLED);
            $select->order(['a.nom_adh ASC', 'a.prenom_adh ASC']);
            $results = $this->zdb->execute($select);
            foreach ($results as $r) {
                $regsData[] = $r;
            }
        } catch (\Throwable $e) {
            Analog::log('Export registrations query failed: ' . $e->getMessage(), Analog::ERROR);
        }

        // --- Batch-load waitlist members with a single JOIN query ---
        $waitlistData = [];
        try {
            $select = $this->zdb->select(Waitlist::TABLE, 'w');
            $select->columns(['position', 'added_date', 'member_id', 'nb_persons']);
            $select->join(
                ['a' => PREFIX_DB . \Galette\Entity\Adherent::TABLE],
                'w.member_id = a.id_adh',
                ['nom_adh', 'prenom_adh', 'email_adh', 'pseudo_adh', 'tel_adh', 'gsm_adh']
            );
            $select->where(['w.session_id' => $id]);
            $select->order('w.position ASC');
            $results = $this->zdb->execute($select);
            foreach ($results as $r) {
                $waitlistData[] = $r;
            }
        } catch (\Throwable $e) {
            Analog::log('Export waitlist query failed: ' . $e->getMessage(), Analog::ERROR);
        }

        // --- Build CSV rows ---
        $rows = [];
        // Events asking for a head count get "Persons" / "Present" columns.
        $withPersons = $event->asksNbPersons();

        // Section 1: Registered members
        $rows[] = [_T('Registered members', 'courses')];
        $rows[] = [
            _T('Last name', 'courses'),
            _T('First name', 'courses'),
            _T('Nickname', 'courses'),
            _T('Email', 'courses'),
            _T('Phone', 'courses'),
            _T('Registration date', 'courses'),
            _T('Attendance', 'courses'),
        ];
        if ($withPersons) {
            $rows[count($rows) - 1][] = _T('Persons', 'courses');
            $rows[count($rows) - 1][] = _T('Persons present', 'courses');
        }

        foreach ($regsData as $r) {
            $statusLabel = match ((string)$r->status) {
                Registration::STATUS_ATTENDED             => _T('Attended', 'courses'),
                Registration::STATUS_ABSENT               => _T('Absent', 'courses'),
                Registration::STATUS_ABSENT_EXCUSED       => _T('Absent (excused)', 'courses'),
                Registration::STATUS_PRESENT_UNREGISTERED => _T('Present (unregistered)', 'courses'),
                default                                   => _T('Registered', 'courses'),
            };
            $tel = trim((string)($r->tel_adh ?? ''));
            $gsm = trim((string)($r->gsm_adh ?? ''));
            $phone = $tel && $gsm ? $tel . ' / ' . $gsm : ($tel ?: $gsm);
            $rows[] = [
                (string)($r->nom_adh ?? ''),
                (string)($r->prenom_adh ?? ''),
                (string)($r->pseudo_adh ?? ''),
                (string)($r->email_adh ?? ''),
                $phone,
                (string)($r->registration_date ?? ''),
                $statusLabel,
            ];
            if ($withPersons) {
                $rows[count($rows) - 1][] = (string)max(1, (int)($r->nb_persons ?? 1));
                $rows[count($rows) - 1][] = $r->nb_present !== null ? (string)(int)$r->nb_present : '';
            }
        }

        // Blank separator
        $rows[] = [];

        // Section 2: Waitlist
        $rows[] = [_T('Waitlist', 'courses')];
        $rows[] = [
            _T('Position', 'courses'),
            _T('Last name', 'courses'),
            _T('First name', 'courses'),
            _T('Nickname', 'courses'),
            _T('Email', 'courses'),
            _T('Phone', 'courses'),
            _T('Added date', 'courses'),
        ];
        if ($withPersons) {
            $rows[count($rows) - 1][] = _T('Persons', 'courses');
        }

        foreach ($waitlistData as $r) {
            $tel = trim((string)($r->tel_adh ?? ''));
            $gsm = trim((string)($r->gsm_adh ?? ''));
            $phone = $tel && $gsm ? $tel . ' / ' . $gsm : ($tel ?: $gsm);
            $rows[] = [
                (string)($r->position ?? ''),
                (string)($r->nom_adh ?? ''),
                (string)($r->prenom_adh ?? ''),
                (string)($r->pseudo_adh ?? ''),
                (string)($r->email_adh ?? ''),
                $phone,
                (string)($r->added_date ?? ''),
            ];
            if ($withPersons) {
                $rows[count($rows) - 1][] = (string)max(1, (int)($r->nb_persons ?? 1));
            }
        }

        // --- Generate CSV with UTF-8 BOM for Excel ---
        $eventName = $event->getName();
        $eventSlug = preg_replace('/[^a-z0-9]+/', '-', strtolower($eventName !== '' ? $eventName : 'session'));
        $filename  = 'seance_' . $session->getSessionDate() . '_' . $eventSlug . '.csv';

        $csvLines = [];
        foreach ($rows as $row) {
            $cells = array_map(
                static fn(string $cell): string => '"' . str_replace('"', '""', $cell) . '"',
                $row
            );
            $csvLines[] = implode(';', $cells);
        }

        $csv = "\xEF\xBB\xBF" . implode("\r\n", $csvLines);

        $response->getBody()->write($csv);

        return $response
            ->withHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
    }

    /**
     * A session is editable if it is not cancelled and its date is today or in the future.
     */
    private function canEditSession(Session $session): bool
    {
        return $session->getStatus() !== Session::STATUS_CANCELLED
            && $session->getSessionDate() >= date('Y-m-d');
    }

    /**
     * Batch-load display data (sname + nickname) for a set of member ids in
     * one SELECT, replacing the per-id `new Adherent()` pattern that produced
     * an N+1 in the session detail page.
     *
     * Recomposes Adherent::sname (uppercase last name + capitalized first
     * name) from raw columns to keep visual identity with the magic getter.
     *
     * @param array<int> $memberIds
     * @return array<int, array{sname: string, nickname: string}>
     */
    private function batchLoadMemberDisplay(array $memberIds): array
    {
        if (empty($memberIds)) {
            return [];
        }
        $unique = array_values(array_unique(array_map('intval', $memberIds)));
        $result = [];
        try {
            $select = $this->zdb->select(\Galette\Entity\Adherent::TABLE, 'a');
            $select->columns(['id_adh', 'nom_adh', 'prenom_adh', 'pseudo_adh']);
            $select->where->in('a.id_adh', $unique);
            foreach ($this->zdb->execute($select) as $r) {
                $name    = (string)($r->nom_adh ?? '');
                $surname = (string)($r->prenom_adh ?? '');
                $sname   = trim(
                    mb_strtoupper($name, 'UTF-8')
                    . ' '
                    . ucwords(mb_strtolower($surname, 'UTF-8'), " \t\r\n\f\v-")
                );
                $result[(int)$r->id_adh] = [
                    'sname'    => $sname,
                    'nickname' => (string)($r->pseudo_adh ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            Analog::log(
                'Batch member display load failed: ' . $e->getMessage(),
                Analog::ERROR
            );
        }
        return $result;
    }

    public function redirectUri(array $args): string
    {
        return $this->routeparser->urlFor('coursesSessions');
    }

    public function formUri(array $args): string
    {
        return $this->routeparser->urlFor('coursesSessions');
    }

    public function confirmRemoveTitle(array $args): string
    {
        return _T('Remove session', 'courses');
    }

    protected function doDelete(array $args, array $post): bool
    {
        return false;
    }

    /**
     * Prepare Galette mailing with registered + waitlist members, then redirect to mailing page.
     */
    /**
     * Phase 76: a registered (or waitlisted) member writes to the instructors
     * of a session -- or to the organizer when the event opted out of
     * instructors (Phase 75).
     *
     * The plugin sends the message itself. It used to hand the recipients
     * over to the core mailing page, whose route is `groupmanager` in Galette
     * 1.3 (core_acls.php): the very members this button is shown to were
     * turned away. Recipients' addresses are never shown; the sender's is
     * written in the message so the instructor can answer.
     *
     * ACL: the member must be on the session themselves OR share a household
     * with a registered/waitlisted member. Admin/staff/group managers bypass.
     */
    public function mailInstructors(Request $request, Response $response, int $id): Response
    {
        $contact = $this->resolveInstructorContact($response, $id);
        if ($contact instanceof Response) {
            return $contact;
        }
        [$session, $event, $recipients] = $contact;

        // Values of a refused submission, shown again once.
        $key  = 'courses_contact_' . $id;
        $kept = is_array($this->session->$key ?? null) ? $this->session->$key : [];
        $this->session->$key = null;

        $this->view->render(
            $response,
            $this->getTemplate('pages/contact_instructors'),
            [
                'page_title'      => $event->isInstructorNotNeeded()
                    ? _T('Contact organizer', 'courses')
                    : _T('Contact instructor', 'courses'),
                'session'         => $session,
                'event'           => $event,
                'recipient_names' => array_column($recipients, 'name'),
                'sender_email'    => $this->senderIdentity()['email'],
                'subject'         => (string)($kept['subject'] ?? $event->getName() . ', '
                    . $session->getFormattedDateShort() . ' ' . substr($session->getStartTime(), 0, 5)),
                'message'         => (string)($kept['message'] ?? ''),
            ]
        );
        return $response;
    }

    public function doMailInstructors(Request $request, Response $response, int $id): Response
    {
        $contact = $this->resolveInstructorContact($response, $id);
        if ($contact instanceof Response) {
            return $contact;
        }
        [$session, $event, $recipients] = $contact;

        $post    = (array)$request->getParsedBody();
        $subject = trim((string)($post['subject'] ?? ''));
        $message = trim((string)($post['message'] ?? ''));
        $formUrl = $this->routeparser->urlFor('coursesMailInstructors', ['id' => (string)$id]);
        $key     = 'courses_contact_' . $id;

        $errors = [];
        if ($subject === '' || mb_strlen($subject) > self::CONTACT_SUBJECT_MAX) {
            $errors[] = sprintf(_T('The subject is required, %d characters at most.', 'courses'), self::CONTACT_SUBJECT_MAX);
        }
        if ($message === '' || mb_strlen($message) > self::CONTACT_MESSAGE_MAX) {
            $errors[] = sprintf(_T('The message is required, %d characters at most.', 'courses'), self::CONTACT_MESSAGE_MAX);
        }
        if ($errors !== []) {
            $this->session->$key = ['subject' => $subject, 'message' => $message];
            foreach ($errors as $error) {
                $this->flash->addMessage('error_detected', $error);
            }
            return $response->withStatus(302)->withHeader('Location', $formUrl);
        }

        $sender = $this->senderIdentity();
        $notification = new CourseNotification($this->zdb, $this->preferences, new PluginPreferences($this->zdb), new MemberPreferences($this->zdb), $this->history);
        $sent = $notification->sendInstructorContact(
            $session,
            $event,
            $recipients,
            $sender['name'],
            $sender['email'],
            $subject,
            $message
        );

        if ($sent === 0) {
            $this->session->$key = ['subject' => $subject, 'message' => $message];
            $this->flash->addMessage('error_detected', _T('Your message could not be sent. Please try again later.', 'courses'));
            return $response->withStatus(302)->withHeader('Location', $formUrl);
        }

        $this->flash->addMessage('success_detected', _T('Your message has been sent.', 'courses'));
        return $response->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]));
    }

    private const CONTACT_SUBJECT_MAX = 150;
    private const CONTACT_MESSAGE_MAX = 5000;

    /**
     * Short name and email of the logged in member ('' when unknown).
     *
     * @return array{name: string, email: string}
     */
    private function senderIdentity(): array
    {
        $memberId = (int)$this->login->id;
        if ($memberId <= 0) {
            return ['name' => '', 'email' => ''];
        }
        try {
            $adh = new \Galette\Entity\Adherent($this->zdb, $memberId);
            return ['name' => (string)$adh->sname, 'email' => (string)$adh->email];
        } catch (\Throwable $e) {
            return ['name' => '', 'email' => ''];
        }
    }

    /**
     * Access check and recipients of the "contact the instructors" form.
     *
     * @return array{0: Session, 1: Event, 2: array<int, array{name: string, email: string}>}|Response
     *         session, event and [member id => name, email] of the recipients
     *         that have an email, or the redirection when access is refused
     */
    private function resolveInstructorContact(Response $response, int $id): array|Response
    {
        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        $memberId   = (int)$this->login->id;
        $redirectTo = $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]);

        if ($memberId <= 0) {
            return $response->withStatus(302)->withHeader('Location', $redirectTo);
        }

        // ACL: admin/staff/groupmanager bypass; otherwise the user (or one of
        // their household members) must be registered or on the waitlist.
        $isPrivileged = $this->login->isAdmin() || $this->login->isStaff() || $this->login->isGroupManager();
        if (!$isPrivileged) {
            // Household::memberIds() includes self and falls back to self alone
            // when the lookup fails.
            $candidateIds = Household::memberIds($this->zdb, $memberId);

            $hasAccess = false;
            try {
                $sel = $this->zdb->select(Registration::TABLE);
                $sel->columns(['id_registration']);
                $sel->where(['session_id' => $id]);
                $sel->where->in('member_id', $candidateIds);
                $sel->where->notEqualTo('status', Registration::STATUS_CANCELLED);
                $sel->limit(1);
                $rs = $this->zdb->execute($sel);
                $hasAccess = $rs->count() > 0;

                if (!$hasAccess) {
                    $selWl = $this->zdb->select(Waitlist::TABLE);
                    $selWl->columns(['id_waitlist']);
                    $selWl->where(['session_id' => $id]);
                    $selWl->where->in('member_id', $candidateIds);
                    $selWl->limit(1);
                    $rsWl = $this->zdb->execute($selWl);
                    $hasAccess = $rsWl->count() > 0;
                }
            } catch (\Throwable $e) {
                $hasAccess = false;
            }

            if (!$hasAccess) {
                $this->flash->addMessage(
                    'error_detected',
                    _T('You must be registered or on the waitlist to contact the instructors.', 'courses')
                );
                return $response->withStatus(302)->withHeader('Location', $redirectTo);
            }
        }

        // Recipients: instructors of the session, or the event creator
        // (organizer) when the event was flagged "no instructor needed".
        $recipientIds = [];
        $event = $session->getEvent();

        if ($event->isInstructorNotNeeded()) {
            $creatorId = $event->getCreatorId();
            if ($creatorId > 0) {
                $recipientIds[] = $creatorId;
            }
        } else {
            foreach (SessionInstructor::getForSession($this->zdb, $id) as $instr) {
                $mid = (int)$instr->getMemberId();
                if ($mid > 0) {
                    $recipientIds[] = $mid;
                }
            }
        }

        if (empty($recipientIds)) {
            $this->flash->addMessage(
                'warning_detected',
                _T('No instructor or organizer is reachable for this session yet.', 'courses')
            );
            return $response->withStatus(302)->withHeader('Location', $redirectTo);
        }

        $recipients = [];
        foreach (array_unique($recipientIds) as $rid) {
            $adh = new \Galette\Entity\Adherent($this->zdb, $rid);
            if (!empty($adh->email)) {
                $recipients[$rid] = ['name' => (string)$adh->sname, 'email' => (string)$adh->email];
            }
        }

        if (empty($recipients)) {
            $this->flash->addMessage(
                'warning_detected',
                _T('No instructor or organizer has a reachable email for this session.', 'courses')
            );
            return $response->withStatus(302)->withHeader('Location', $redirectTo);
        }

        return [$session, $event, $recipients];
    }

    public function mailSession(Request $request, Response $response, int $id): Response
    {
        $deny = $this->denyUnlessStaffOrGroupManager(
            $response,
            $this->routeparser->urlFor('coursesSessionShow', ['id' => (string)$id]),
            _T('You do not have permission to send a mailing for this session.', 'courses')
        );
        if ($deny !== null) {
            return $deny;
        }

        $session = new Session($this->zdb, $id);
        if ($session->getId() === null) {
            $this->flash->addMessage('error_detected', _T('Session not found.', 'courses'));
            return $response->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // Collect member IDs: registered (non-cancelled) + waitlist
        $memberIds = [];

        $selReg = $this->zdb->select(Registration::TABLE, 'r');
        $selReg->columns(['member_id'])
            ->where(['r.session_id' => $id])
            ->where->notEqualTo('r.status', Registration::STATUS_CANCELLED);
        foreach ($this->zdb->execute($selReg) as $row) {
            $memberIds[(int)$row['member_id']] = true;
        }

        $selWl = $this->zdb->select(Waitlist::TABLE, 'w');
        $selWl->columns(['member_id'])->where(['w.session_id' => $id]);
        foreach ($this->zdb->execute($selWl) as $row) {
            $memberIds[(int)$row['member_id']] = true;
        }

        $memberIds = array_keys($memberIds);

        // Build recipients array (member_id => Adherent) for Galette Mailing
        $recipients = [];
        foreach ($memberIds as $mid) {
            $adh = new \Galette\Entity\Adherent($this->zdb, $mid);
            if (!empty($adh->email)) {
                $recipients[$mid] = $adh;
            }
        }

        // Store mailing in session (Galette mailing page reads it when mailing_new is absent)
        $this->session->mailing = new \Galette\Core\Mailing($this->preferences, $recipients);

        return $response->withStatus(302)
            ->withHeader('Location', $this->routeparser->urlFor('mailing'));
    }

    /**
     * Page "Mes seances comme moniteur" — two tabs:
     *  1. "Find a session" : sessions where the user can become instructor
     *     (admin/staff = all, group managers = events with at least one
     *     managed group or no group restriction; regular members = none).
     *  2. "My instructor sessions" : sessions where the user is already
     *     instructor, split next / upcoming / cancelled / past.
     */
    public function myInstructorSessions(Request $request, Response $response): Response
    {
        $member_id = (int)$this->login->id;
        if ($member_id <= 0) {
            return $response
                ->withStatus(302)
                ->withHeader('Location', $this->routeparser->urlFor('coursesSessions'));
        }

        // ============================================================
        // Tab 2 : sessions where I'm already instructor
        // ============================================================
        $session_ids = SessionInstructor::getSessionIdsForMember($this->zdb, $member_id);

        $sessions = [];
        $events   = [];
        foreach ($session_ids as $sid) {
            $s = new Session($this->zdb, $sid);
            if ($s->getId() === null) {
                continue;
            }
            $sessions[$sid] = $s;
            $eid = $s->getEventId();
            if (!isset($events[$eid])) {
                $events[$eid] = new Event($this->zdb, $eid);
            }
        }

        uasort($sessions, static function (Session $a, Session $b): int {
            return strcmp(
                $a->getSessionDate() . $a->getStartTime(),
                $b->getSessionDate() . $b->getStartTime()
            );
        });

        $instructor_names = SessionInstructor::getInstructorNamesForSessions(
            $this->zdb,
            array_keys($sessions)
        );

        // ============================================================
        // Tab 1 : sessions I could become instructor for ("Find")
        // ============================================================
        $is_admin_or_staff = $this->login->isAdmin() || $this->login->isStaff();
        $is_group_manager  = $this->login->isGroupManager();
        $can_volunteer     = $is_admin_or_staff || $is_group_manager;

        $volunteer_sessions     = [];
        $volunteer_cancelled_sessions = [];
        $volunteer_all_sessions = [];
        $volunteer_events       = [];
        $volunteer_event_types  = [];
        $volunteer_available_names = [];

        if ($can_volunteer) {
            $volunteer_filters = new SessionsList();
            $volunteer_filters->date_from = date('Y-m-d');
            $volunteer_filters->status_filter = Session::STATUS_OPEN;
            $volunteer_repo = new Sessions($this->zdb, $this->login, $volunteer_filters);
            $candidates = $volunteer_repo->getList();

            // Batch: which candidate sessions already have at least one instructor?
            $candidate_ids = array_keys($candidates);
            $with_instructor_map = SessionInstructor::getInstructorNamesForSessions(
                $this->zdb,
                $candidate_ids
            );
            $sessions_with_instructor = array_flip(array_keys($with_instructor_map));

            $own_session_id_set = array_flip($session_ids);
            $managed_groups = $this->login->getManagedGroups();

            // Shared eligibility test: may the current user be instructor for $event?
            $isEligibleEvent = static function (Event $event) use ($is_admin_or_staff, $managed_groups): bool {
                if ($is_admin_or_staff) {
                    return true;
                }
                $eventGroups = $event->getGroups();
                if (empty($eventGroups)) {
                    return true;
                }
                foreach ($eventGroups as $gid) {
                    if (in_array($gid, $managed_groups, true)) {
                        return true;
                    }
                }
                return false;
            };

            foreach ($candidates as $sid => $s) {
                // Skip sessions I'm already instructor of (shown in Tab 2)
                if (isset($own_session_id_set[$sid])) {
                    continue;
                }
                // Skip sessions that already have an instructor
                if (isset($sessions_with_instructor[$sid])) {
                    continue;
                }

                $eid = $s->getEventId();
                if (!isset($volunteer_events[$eid])) {
                    $event = new Event($this->zdb, $eid);
                    $event->loadGroups();
                    $volunteer_events[$eid] = $event;
                }

                if (!$isEligibleEvent($volunteer_events[$eid])) {
                    continue;
                }

                $volunteer_sessions[$sid] = $s;
            }

            uasort($volunteer_sessions, static function (Session $a, Session $b): int {
                return strcmp(
                    $a->getSessionDate() . $a->getStartTime(),
                    $b->getSessionDate() . $b->getStartTime()
                );
            });

            // Phase 52: cancelled upcoming sessions — informational, so a potential
            // instructor knows a slot they might consider has been cancelled. Same
            // eligibility scope as the volunteer list; sessions the user is already
            // instructor of are skipped (they appear in the "My instructor sessions"
            // tab cancelled section).
            $cancelled_filters = new SessionsList();
            $cancelled_filters->date_from = date('Y-m-d');
            $cancelled_filters->status_filter = Session::STATUS_CANCELLED;
            $cancelled_repo = new Sessions($this->zdb, $this->login, $cancelled_filters);
            foreach ($cancelled_repo->getList() as $sid => $s) {
                if (isset($own_session_id_set[$sid])) {
                    continue;
                }

                $eid = $s->getEventId();
                if (!isset($volunteer_events[$eid])) {
                    $event = new Event($this->zdb, $eid);
                    $event->loadGroups();
                    $volunteer_events[$eid] = $event;
                }

                if (!$isEligibleEvent($volunteer_events[$eid])) {
                    continue;
                }

                $volunteer_cancelled_sessions[$sid] = $s;
            }

            uasort($volunteer_cancelled_sessions, static function (Session $a, Session $b): int {
                return strcmp(
                    $a->getSessionDate() . $a->getStartTime(),
                    $b->getSessionDate() . $b->getStartTime()
                );
            });

            // Phase 65: open + cancelled volunteer sessions in ONE grid, sorted by
            // date. Union (+) keeps the integer session-id keys (the template needs
            // them); the two sets are disjoint, so no collision. array_merge would
            // reindex integer keys, so it must NOT be used here.
            $volunteer_all_sessions = $volunteer_sessions + $volunteer_cancelled_sessions;
            uasort($volunteer_all_sessions, static function (Session $a, Session $b): int {
                return strcmp(
                    $a->getSessionDate() . $a->getStartTime(),
                    $b->getSessionDate() . $b->getStartTime()
                );
            });

            // Drop loaded events that aren't actually shown
            $shown_event_ids = [];
            foreach ($volunteer_sessions as $s) {
                $shown_event_ids[$s->getEventId()] = true;
            }
            foreach ($volunteer_cancelled_sessions as $s) {
                $shown_event_ids[$s->getEventId()] = true;
            }
            $volunteer_events = array_intersect_key($volunteer_events, $shown_event_ids);

            // Filter dropdowns: types + names actually present in the result set
            $volunteer_event_types = EventType::getList($this->zdb);
            $seen_names = [];
            foreach ($volunteer_events as $ev) {
                $key = $ev->getName() . '|' . $ev->getTypeId();
                if (!isset($seen_names[$key])) {
                    $seen_names[$key] = true;
                    $volunteer_available_names[] = [
                        'name'    => $ev->getName(),
                        'type_id' => $ev->getTypeId(),
                    ];
                }
            }
        }

        // Phase 61: schedule conflict detection for instructor assignments.
        // Build list of "active future instructor sessions" then flag:
        //  - $instr_conflicts[sid]      => pairs of my own overlapping sessions
        //  - $volunteer_conflicts[sid]  => candidate sessions overlapping one I already run
        $today = date('Y-m-d');
        $active_future_instr = [];
        foreach ($sessions as $sid => $s) {
            if ($s->getStatus() === Session::STATUS_CANCELLED) {
                continue;
            }
            if ($s->getSessionDate() < $today) {
                continue;
            }
            $ev = $events[$s->getEventId()] ?? null;
            $active_future_instr[] = [
                'sid'        => $sid,
                'event_name' => $ev !== null ? (string)$ev->getName() : '',
                'date'       => $s->getSessionDate(),
                'start'      => $s->getStartTime(),
                'end'        => $s->getEndTime(),
            ];
        }

        $formatConflictLabel = static function (array $r): string {
            $name = $r['event_name'] !== '' ? $r['event_name'] : '#' . $r['sid'];
            $dateLabel = (string)$r['date'];
            try {
                $dt = new \DateTime($dateLabel);
                $dateLabel = $dt->format('d/m');
            } catch (\Throwable) {
            }
            $start = substr((string)$r['start'], 0, 5);
            $end   = substr((string)$r['end'], 0, 5);
            return $name . ' ' . $dateLabel . ' ' . $start . '-' . $end;
        };

        $instr_conflicts = [];
        $count = count($active_future_instr);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $active_future_instr[$i];
                $b = $active_future_instr[$j];
                if ($a['date'] !== $b['date']) {
                    continue;
                }
                if ($a['start'] >= $b['end'] || $a['end'] <= $b['start']) {
                    continue;
                }
                $instr_conflicts[$a['sid']][] = $formatConflictLabel($b);
                $instr_conflicts[$b['sid']][] = $formatConflictLabel($a);
            }
        }

        $volunteer_conflicts = [];
        foreach ($volunteer_sessions as $sid => $s) {
            $labels = [];
            foreach ($active_future_instr as $other) {
                if ($other['sid'] === $sid) {
                    continue;
                }
                if ($other['date'] !== $s->getSessionDate()) {
                    continue;
                }
                if ($other['start'] >= $s->getEndTime() || $other['end'] <= $s->getStartTime()) {
                    continue;
                }
                $labels[] = $formatConflictLabel($other);
            }
            if (!empty($labels)) {
                $volunteer_conflicts[$sid] = array_values(array_unique($labels));
            }
        }

        // ============================================================
        // Tab 3 : my availability periods
        // ============================================================
        // An absence period that covers sessions I still lead is flagged with
        // those sessions. Declaring the period withdraws me from them, so this
        // only lists the ones that withdrawal could not update.
        $can_declare_availability = InstructorAvailabilityController::canDeclare($this->zdb, $this->login);
        $availabilities = $can_declare_availability
            ? InstructorAvailability::getUpcomingForMember($this->zdb, $member_id)
            : [];
        $absence_sessions = [];
        foreach ($availabilities as $availability) {
            if (!$availability->isAbsent()) {
                continue;
            }
            $labels = [];
            foreach ($sessions as $s) {
                if (
                    $s->getStatus() === Session::STATUS_CANCELLED
                    || $s->getSessionDate() < date('Y-m-d')
                    || !$availability->covers($s->getSessionDate())
                ) {
                    continue;
                }
                $ev = $events[$s->getEventId()] ?? null;
                $labels[] = ($ev !== null ? $ev->getName() . ' — ' : '')
                    . $s->getFormattedDateShort() . ' ' . $s->getFormattedStartTime();
            }
            if (!empty($labels)) {
                $absence_sessions[(int)$availability->getId()] = $labels;
            }
        }

        // Requests to lead a session, still awaiting my answer.
        $solicitations = [];
        foreach (InstructorSolicitation::getPendingForMember($this->zdb, $member_id) as $solicitation) {
            $s = new Session($this->zdb, $solicitation->getSessionId());
            if ($s->getId() === null) {
                continue;
            }
            $requesterId = $solicitation->getRequestedBy();
            $solicitations[] = [
                'id'        => (int)$solicitation->getId(),
                'session'   => $s,
                'event'     => $s->getEvent(),
                'requester' => $requesterId !== null
                    ? HistoryLabel::member($this->zdb, $requesterId)
                    : '',
                'conflict'  => SessionInstructor::hasOverlappingSession(
                    $this->zdb,
                    $member_id,
                    $s->getSessionDate(),
                    $s->getStartTime(),
                    $s->getEndTime(),
                    (int)$s->getId()
                ),
            ];
        }

        $this->view->render(
            $response,
            $this->getTemplate('pages/my_instructor_sessions'),
            [
                'page_title'         => _T('My instructor sessions', 'courses'),
                'sessions'           => $sessions,
                'events'             => $events,
                'instructor_names'   => $instructor_names,
                'current_member_id'  => $member_id,
                'can_export'         => $this->login->isAdmin()
                                          || $this->login->isStaff()
                                          || $this->login->isGroupManager(),
                'can_volunteer'             => $can_volunteer,
                'volunteer_sessions'        => $volunteer_sessions,
                'volunteer_cancelled_sessions' => $volunteer_cancelled_sessions,
                'volunteer_all_sessions'    => $volunteer_all_sessions,
                'volunteer_events'          => $volunteer_events,
                'volunteer_event_types'     => $volunteer_event_types,
                'volunteer_available_names' => $volunteer_available_names,
                'instr_conflicts'           => $instr_conflicts,
                'volunteer_conflicts'       => $volunteer_conflicts,
                'can_declare_availability'  => $can_declare_availability,
                'availabilities'            => $availabilities,
                'absence_sessions'          => $absence_sessions,
                'solicitations'             => $solicitations,
            ]
        );
        return $response;
    }
}
