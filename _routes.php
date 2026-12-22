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

/**
 * @author Team CCAG <contact@ccag42.org>
 */

declare(strict_types=1);

use Galette\Middleware\Authenticate;
use GaletteCourses\Controllers\EventsController;
use GaletteCourses\Controllers\SessionsController;
use GaletteCourses\Controllers\RegistrationsController;
use GaletteCourses\Controllers\ICalController;
use GaletteCourses\Controllers\StatsController;
use GaletteCourses\Controllers\MailTemplatesController;
use GaletteCourses\Controllers\UnsubscribeController;
use GaletteCourses\Controllers\InstructorAvailabilityController;
use GaletteCourses\Controllers\InstructorSolicitationController;
use GaletteCourses\Controllers\InstructorPlanningController;

// Events
$app->get(
    '/events[/{option}/{value}]',
    [EventsController::class, 'list']
)->setName('coursesEvents')->add(Authenticate::class);

$app->post(
    '/events/filter',
    [EventsController::class, 'filter']
)->setName('coursesEventsFilter')->add(Authenticate::class);

$app->get(
    '/event/add',
    [EventsController::class, 'add']
)->setName('coursesEventAdd')->add(Authenticate::class);

$app->post(
    '/event/add',
    [EventsController::class, 'doAdd']
)->setName('coursesDoEventAdd')->add(Authenticate::class);

$app->get(
    '/event/{id:[0-9]+}',
    [EventsController::class, 'show']
)->setName('coursesEventShow')->add(Authenticate::class);

$app->get(
    '/event/{id:[0-9]+}/edit',
    [EventsController::class, 'edit']
)->setName('coursesEventEdit')->add(Authenticate::class);

$app->post(
    '/event/{id:[0-9]+}/edit',
    [EventsController::class, 'doEdit']
)->setName('coursesDoEventEdit')->add(Authenticate::class);

$app->post(
    '/event/{id:[0-9]+}/submit',
    [EventsController::class, 'doSubmit']
)->setName('coursesDoEventSubmit')->add(Authenticate::class);

$app->post(
    '/event/{id:[0-9]+}/validate',
    [EventsController::class, 'doValidate']
)->setName('coursesDoEventValidate')->add(Authenticate::class);

$app->post(
    '/event/{id:[0-9]+}/reject',
    [EventsController::class, 'doReject']
)->setName('coursesDoEventReject')->add(Authenticate::class);

$app->post(
    '/event/{id:[0-9]+}/generate-sessions',
    [EventsController::class, 'doGenerateSessions']
)->setName('coursesDoGenerateSessions')->add(Authenticate::class);

// Wipe the upcoming sessions of an event and lay them out again from the
// current slots/recurrence (super admin only -- destroys registrations).
$app->post(
    '/event/{id:[0-9]+}/regenerate-sessions',
    [EventsController::class, 'doRegenerateSessions']
)->setName('coursesDoRegenerateSessions')->add(Authenticate::class);

$app->get(
    '/event/{id:[0-9]+}/remove',
    [EventsController::class, 'confirmDelete']
)->setName('coursesEventRemove')->add(Authenticate::class);

$app->post(
    '/event/remove',
    [EventsController::class, 'delete']
)->setName('coursesDoEventRemove')->add(Authenticate::class);

// Sessions
$app->get(
    '/sessions[/{option}/{value}]',
    [SessionsController::class, 'list']
)->setName('coursesSessions')->add(Authenticate::class);

$app->post(
    '/sessions/filter',
    [SessionsController::class, 'filter']
)->setName('coursesSessionsFilter')->add(Authenticate::class);

$app->get(
    '/session/{id:[0-9]+}',
    [SessionsController::class, 'show']
)->setName('coursesSessionShow')->add(Authenticate::class);

$app->get(
    '/session/{id:[0-9]+}/edit',
    [SessionsController::class, 'edit']
)->setName('coursesSessionEdit')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/edit',
    [SessionsController::class, 'doEdit']
)->setName('coursesDoSessionEdit')->add(Authenticate::class);

// Session instructors
$app->post(
    '/session/{id:[0-9]+}/assign-instructor',
    [SessionsController::class, 'doAssignInstructor']
)->setName('coursesDoAssignInstructor')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/remove-instructor',
    [SessionsController::class, 'doRemoveInstructor']
)->setName('coursesDoRemoveInstructor')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/volunteer-instructor',
    [SessionsController::class, 'doVolunteerInstructor']
)->setName('coursesDoVolunteerInstructor')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/declare-absence',
    [SessionsController::class, 'doDeclareInstructorAbsence']
)->setName('coursesDoDeclareInstructorAbsence')->add(Authenticate::class);

// Session deletion, for good (super admin only). Sits beside the cancellation
// below, which is the non-destructive option every session manager has.
$app->post(
    '/session/{id:[0-9]+}/remove',
    [SessionsController::class, 'doRemove']
)->setName('coursesDoSessionRemove')->add(Authenticate::class);

// Session cancellation
$app->post(
    '/session/{id:[0-9]+}/cancel',
    [SessionsController::class, 'doCancel']
)->setName('coursesDoSessionCancel')->add(Authenticate::class);

// Session close
$app->post(
    '/session/{id:[0-9]+}/close',
    [SessionsController::class, 'doClose']
)->setName('coursesDoSessionClose')->add(Authenticate::class);

// Session reopen (closed → open)
$app->post(
    '/session/{id:[0-9]+}/reopen',
    [SessionsController::class, 'doReopen']
)->setName('coursesDoSessionReopen')->add(Authenticate::class);

// Session reactivation
$app->post(
    '/session/{id:[0-9]+}/reactivate',
    [SessionsController::class, 'doReactivate']
)->setName('coursesDoSessionReactivate')->add(Authenticate::class);

// Session capacity edit (with waitlist auto-promotion)
$app->post(
    '/session/{id:[0-9]+}/capacity',
    [SessionsController::class, 'doEditCapacity']
)->setName('coursesDoSessionCapacity')->add(Authenticate::class);

// Session waitlist: promote next in line
$app->post(
    '/session/{id:[0-9]+}/promote-waitlist',
    [SessionsController::class, 'doPromoteWaitlist']
)->setName('coursesDoPromoteWaitlist')->add(Authenticate::class);

// Session waitlist: create a new session for people on waitlist
$app->post(
    '/session/{id:[0-9]+}/session-for-waitlist',
    [SessionsController::class, 'doSessionForWaitlist']
)->setName('coursesDoSessionForWaitlist')->add(Authenticate::class);

// Registrations
$app->post(
    '/session/{id:[0-9]+}/register',
    [RegistrationsController::class, 'doRegister']
)->setName('coursesDoRegister')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/unregister',
    [RegistrationsController::class, 'doUnregister']
)->setName('coursesDoUnregister')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/waitlist',
    [RegistrationsController::class, 'doWaitlist']
)->setName('coursesDoWaitlist')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/parent-waitlist',
    [RegistrationsController::class, 'doParentWaitlist']
)->setName('coursesDoParentWaitlist')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/leave-waitlist',
    [RegistrationsController::class, 'doLeaveWaitlist']
)->setName('coursesDoLeaveWaitlist')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/parent-leave-waitlist',
    [RegistrationsController::class, 'doParentLeaveWaitlist']
)->setName('coursesDoParentLeaveWaitlist')->add(Authenticate::class);

// Attendance marking
$app->post(
    '/session/{id:[0-9]+}/mark-attendance',
    [RegistrationsController::class, 'doMarkAttendance']
)->setName('coursesDoMarkAttendance')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/walk-in',
    [RegistrationsController::class, 'doWalkIn']
)->setName('coursesDoWalkIn')->add(Authenticate::class);

// Proxy registration
$app->get(
    '/session/{id:[0-9]+}/proxy-register',
    [RegistrationsController::class, 'proxyRegisterForm']
)->setName('coursesProxyRegisterForm')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/proxy-register',
    [RegistrationsController::class, 'doProxyRegister']
)->setName('coursesDoProxyRegister')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/proxy-unregister',
    [RegistrationsController::class, 'doProxyUnregister']
)->setName('coursesDoProxyUnregister')->add(Authenticate::class);

// Parent registration (inscrire ses enfants)
$app->post(
    '/session/{id:[0-9]+}/parent-register',
    [RegistrationsController::class, 'doParentRegister']
)->setName('coursesDoParentRegister')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/parent-unregister',
    [RegistrationsController::class, 'doParentUnregister']
)->setName('coursesDoParentUnregister')->add(Authenticate::class);

$app->get(
    '/my-registrations',
    [RegistrationsController::class, 'myRegistrations']
)->setName('coursesMyRegistrations')->add(Authenticate::class);

$app->get(
    '/my-instructor-sessions',
    [SessionsController::class, 'myInstructorSessions']
)->setName('coursesMyInstructorSessions')->add(Authenticate::class);

$app->post(
    '/my-availability/add',
    [InstructorAvailabilityController::class, 'doAdd']
)->setName('coursesDoAddAvailability')->add(Authenticate::class);

$app->post(
    '/my-availability/{id:[0-9]+}/remove',
    [InstructorAvailabilityController::class, 'doRemove']
)->setName('coursesDoRemoveAvailability')->add(Authenticate::class);

// Instructor planning: every instructor over several weeks
$app->get(
    '/instructor-planning',
    [InstructorPlanningController::class, 'show']
)->setName('coursesInstructorPlanning')->add(Authenticate::class);

$app->post(
    '/instructor-planning/day',
    [InstructorAvailabilityController::class, 'doSetDay']
)->setName('coursesDoSetAvailabilityDay')->add(Authenticate::class);

$app->post(
    '/instructor-planning/note',
    [InstructorPlanningController::class, 'doSetNote']
)->setName('coursesDoSetPlanningNote')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/solicit-instructor',
    [InstructorSolicitationController::class, 'doSolicit']
)->setName('coursesDoSolicitInstructor')->add(Authenticate::class);

$app->post(
    '/solicitation/{id:[0-9]+}/accept',
    [InstructorSolicitationController::class, 'doAccept']
)->setName('coursesDoAcceptSolicitation')->add(Authenticate::class);

$app->post(
    '/solicitation/{id:[0-9]+}/decline',
    [InstructorSolicitationController::class, 'doDecline']
)->setName('coursesDoDeclineSolicitation')->add(Authenticate::class);

$app->get(
    '/registrations[/{option}/{value}]',
    [RegistrationsController::class, 'list']
)->setName('coursesRegistrations')->add(Authenticate::class);

$app->post(
    '/registrations/filter',
    [RegistrationsController::class, 'filter']
)->setName('coursesRegistrationsFilter')->add(Authenticate::class);

// iCal exports
$app->get(
    '/session/{id:[0-9]+}/ical',
    [ICalController::class, 'sessionIcal']
)->setName('coursesSessionIcal')->add(Authenticate::class);

// CSV export of registrations + waitlist
$app->get(
    '/session/{id:[0-9]+}/export-registrations',
    [SessionsController::class, 'exportRegistrations']
)->setName('coursesSessionExportRegistrations')->add(Authenticate::class);

$app->get(
    '/session/{id:[0-9]+}/mail',
    [SessionsController::class, 'mailSession']
)->setName('coursesMailSession')->add(Authenticate::class);

// Phase 76: a registered (or waitlisted) member contacts the session's
// instructors -- or the organizer when the event opted out of instructors.
// Form, then sending by the plugin (the core mailing page needs mailing:send).
$app->get(
    '/session/{id:[0-9]+}/mail-instructors',
    [SessionsController::class, 'mailInstructors']
)->setName('coursesMailInstructors')->add(Authenticate::class);

$app->post(
    '/session/{id:[0-9]+}/mail-instructors',
    [SessionsController::class, 'doMailInstructors']
)->setName('coursesDoMailInstructors')->add(Authenticate::class);

$app->get(
    '/my-registrations/ical',
    [ICalController::class, 'myRegistrationsIcal']
)->setName('coursesMyRegistrationsIcal')->add(Authenticate::class);

// Statistics
$app->get(
    '/stats',
    [StatsController::class, 'show']
)->setName('coursesStats')->add(Authenticate::class);

// Plugin Preferences (admin only)
$app->get(
    '/preferences',
    [GaletteCourses\Controllers\PreferencesController::class, 'show']
)->setName('coursesPreferences')->add(Authenticate::class);

$app->post(
    '/preferences',
    [GaletteCourses\Controllers\PreferencesController::class, 'doSave']
)->setName('coursesDoPreferences')->add(Authenticate::class);

$app->post(
    '/preferences/regenerate-cron-token',
    [GaletteCourses\Controllers\PreferencesController::class, 'doRegenerateCronToken']
)->setName('coursesDoRegenerateCronToken')->add(Authenticate::class);

// Cron: auto-generate sessions (no auth, token-protected)
$app->get(
    '/cron/generate-sessions',
    [GaletteCourses\Controllers\CronController::class, 'generateSessions']
)->setName('coursesCronGenerateSessions');

// Cron: send daily digest of pending session-invitations to group managers
// (also runs at the end of generate-sessions; this endpoint exists for setups
// that schedule the digest separately).
$app->get(
    '/cron/send-digest',
    [GaletteCourses\Controllers\CronController::class, 'sendDigest']
)->setName('coursesCronSendDigest');

// Cron: send the weekly member digest (Phase 59). Skipped unless today matches
// the configured day-of-week (see Préférences > Digest hebdomadaire). Use
// `?force=1` for an out-of-band manual trigger.
$app->get(
    '/cron/send-weekly-digest',
    [GaletteCourses\Controllers\CronController::class, 'sendWeeklyDigest']
)->setName('coursesCronSendWeeklyDigest');

// Email templates (admin)
$app->get(
    '/admin/mail-templates',
    [MailTemplatesController::class, 'show']
)->setName('coursesMailTemplates')->add(Authenticate::class);

$app->post(
    '/admin/mail-templates',
    [MailTemplatesController::class, 'doSave']
)->setName('coursesDoMailTemplates')->add(Authenticate::class);

$app->post(
    '/admin/mail-templates/{ref}/reset',
    [MailTemplatesController::class, 'doReset']
)->setName('coursesDoMailTemplateReset')->add(Authenticate::class);

// Member notification preferences
$app->get(
    '/my-preferences',
    [GaletteCourses\Controllers\MemberPreferencesController::class, 'show']
)->setName('coursesMemberPreferences')->add(Authenticate::class);

$app->post(
    '/my-preferences',
    [GaletteCourses\Controllers\MemberPreferencesController::class, 'doSave']
)->setName('coursesDoMemberPreferences')->add(Authenticate::class);

// One-click unsubscribe (no auth required — token acts as credential)
$app->get(
    '/unsubscribe/{token:[a-f0-9]{48}}',
    [UnsubscribeController::class, 'unsubscribe']
)->setName('coursesUnsubscribe');
