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
use Galette\Core\GalettePlugin;
use Galette\Core\I18n;
use Galette\Core\Login;
use Galette\Core\ObjectFactory;
use Galette\Core\Translator;
use Galette\Core\Plugins\MenuProviderInterface;
use Galette\Core\Plugins\DashboardProviderInterface;
use Galette\Core\Plugins\MemberActionProviderInterface;
use Galette\Core\Plugins\ScheduledTasksProviderInterface;
use Galette\Entity\Adherent;
use GaletteCourses\Controllers\InstructorAvailabilityController;
use GaletteCourses\Entity\InstructorSolicitation;
use GaletteCourses\Entity\Session;
use GaletteCourses\Entity\SessionInstructor;
use GaletteCourses\Notification\CourseNotification;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class PluginGaletteCourses extends GalettePlugin implements
    MenuProviderInterface,
    DashboardProviderInterface,
    MemberActionProviderInterface,
    ScheduledTasksProviderInterface
{
    /**
     * Galette 1.4 no longer sets the $login and $zdb globals: the plugin class
     * is built by the container, which injects them (as it does for the core
     * MainMenu). Reading the globals left $login null and broke every page
     * rendering a menu.
     *
     * Nor does it set $translator and $i18n: they are handed here to the
     * classes that need them outside a controller, the email translation
     * (CourseNotification::tr()) and the locale of dates (Session). The
     * object factory goes to CourseNotification as well, which builds its
     * GaletteMail through it (five injected services in 1.4). The core
     * builds this class while loading plugins, on every request, cron
     * included, before any of them runs.
     */
    public function __construct(
        private readonly Login $login,
        private readonly Db $zdb,
        Translator $translator,
        I18n $i18n,
        ObjectFactory $factory
    ) {
        CourseNotification::useTranslator($translator);
        CourseNotification::useFactory($factory);
        Session::useI18n($i18n);
    }

    /**
     * Galette 2.0: the daily work (recurring sessions, digests) runs from the
     * single cron job of the instance, `bin/console cron`.
     */
    public function getScheduledTasks(): array
    {
        return [ScheduledTasks\DailyTask::class];
    }

    public function getMenus(): array
    {
        $login = $this->login;
        $zdb = $this->zdb;

        $menus = [];

        if (!$login->isLogged()) {
            return $menus;
        }

        // --- Menu membre : accessible à tous les adhérents ---
        $memberItems = [];

        // Phase 47.1: super admin / non-member accounts have no Adherent record
        // (login.id === 0). Hide member-only entries that have no meaning for them.
        $hasMemberAccount = !$login->isSuperAdmin() && (int)$login->id > 0;

        if ($hasMemberAccount) {
            $memberItems[] = [
                'label' => _T('My registrations', 'courses'),
                'route' => ['name' => 'coursesMyRegistrations'],
                'icon'  => 'calendar check',
            ];
        }

        // Lien "Mes seances comme moniteur" : visible si le membre
        //  - est responsable de groupe pur (ni admin ni staff) — peut se
        //    proposer volontaire via l'onglet "Trouver une seance" meme
        //    sans affectation, OU
        //  - est deja moniteur d'au moins une seance (preserve la
        //    visibilite pour les regulars affectes manuellement, et
        //    pour les admin/staff exceptionnellement affectes).
        // Les admin et staff ne voient pas l'entree par defaut (ils gerent
        // les affectations via "Gestion des inscriptions"), meme s'ils sont
        // groupManager — sauf s'ils sont eux-memes affectes comme moniteur.
        $memberId = (int)$login->id;
        $isPureGroupManager = $login->isGroupManager()
            && !$login->isAdmin()
            && !$login->isStaff();
        $canSeeInstructorPage = $isPureGroupManager
            || ($memberId > 0 && SessionInstructor::countSessionsForMember($zdb, $memberId) > 0)
            || ($memberId > 0 && !empty(InstructorSolicitation::getPendingForMember($zdb, $memberId)));
        if ($canSeeInstructorPage) {
            $memberItems[] = [
                'label' => _T('My instructor sessions', 'courses'),
                'route' => ['name' => 'coursesMyInstructorSessions'],
                'icon'  => 'chalkboard teacher',
            ];
        }

        if ($hasMemberAccount) {
            $memberItems[] = [
                'label' => _T('My notifications', 'courses'),
                'route' => ['name' => 'coursesMemberPreferences'],
                'icon'  => 'bell',
            ];
        }

        if (!empty($memberItems)) {
            $menus[_T('My registrations', 'courses')] = [
                'title' => _T('My registrations', 'courses'),
                'icon'  => 'graduation cap',
                'items' => $memberItems,
            ];
        }

        // --- Menu gestion : admin, staff, responsable de groupe, ou moniteur ---
        // Phase 46 : un membre affecte comme moniteur sur au moins une seance
        // peut creer/editer ses propres evenements. La condition d'affichage du
        // menu reflete cette extension.
        $isInstructorAnywhere = $memberId > 0
            && SessionInstructor::countSessionsForMember($zdb, $memberId) > 0;
        if ($login->isAdmin() || $login->isStaff() || $login->isGroupManager() || $isInstructorAnywhere) {
            $mgmtItems = [];

            $mgmtItems[] = [
                'label' => _T('Events', 'courses'),
                'route' => ['name' => 'coursesEvents'],
                'icon'  => 'calendar alternate',
            ];
            $mgmtItems[] = [
                'label' => _T('Sessions', 'courses'),
                'route' => ['name' => 'coursesSessions'],
                'icon'  => 'clock',
            ];
            $mgmtItems[] = [
                'label' => _T('Instructor planning', 'courses'),
                'route' => ['name' => 'coursesInstructorPlanning'],
                'icon'  => 'calendar alternate outline',
            ];
            // Registrations management requires groupmanager+ (route ACL).
            // Pure instructors do not have access.
            if ($login->isAdmin() || $login->isStaff() || $login->isGroupManager()) {
                $mgmtItems[] = [
                    'label' => _T('Registrations management', 'courses'),
                    'route' => ['name' => 'coursesRegistrations'],
                    'icon'  => 'list',
                ];
            }

            // Les statistiques sont ouvertes aux moniteurs (meme gate que
            // StatsController::show) ; les preferences restent staff+.
            if ($login->isAdmin() || $login->isStaff() || $isInstructorAnywhere) {
                $mgmtItems[] = [
                    'label' => _T('Statistics', 'courses'),
                    'route' => ['name' => 'coursesStats'],
                    'icon'  => 'chart bar',
                ];
            }

            $menus[_T('Registrations management', 'courses')] = [
                'title' => _T('Registrations management', 'courses'),
                'icon'  => 'tasks',
                'items' => $mgmtItems,
            ];
        }

        // Galette 2.0: settings pages belong to the core "Configuration" menu
        // ("Plugin settings" section), named after the plugin. That menu is
        // shown to whoever a plugin gives an entry, staff included.
        $settingsItems = [];
        if ($login->isAdmin() || $login->isStaff()) {
            $settingsItems[] = [
                'label' => _T('Courses', 'courses'),
                'title' => _T('Courses plugin preferences', 'courses'),
                'route' => ['name' => 'coursesPreferences'],
                'icon'  => 'cog',
            ];
        }
        if ($login->isAdmin() || $login->isSuperAdmin()) {
            $settingsItems[] = [
                'label' => _T('Courses email templates', 'courses'),
                'route' => ['name' => 'coursesMailTemplates'],
                'icon'  => 'envelope',
            ];
        }
        if ($settingsItems !== []) {
            $menus['configuration'] = ['items' => $settingsItems];
        }

        return $menus;
    }

    public function getPublicMenus(): array
    {
        return [];
    }

    public function getDashboards(): array
    {
        $login = $this->login;

        $dashboards = [];
        if ($login->isAdmin() || $login->isStaff()) {
            $dashboards[] = [
                'label' => _T('Registrations management', 'courses'),
                'title' => _T('Your created courses and events', 'courses'),
                'route' => [
                    'name' => 'coursesEvents',
                ],
                'icon' => 'mortar_board',
            ];
            $dashboards[] = self::planningDashboard();
        }

        return $dashboards;
    }

    public function getMyDashboards(): array
    {
        $login = $this->login;
        $zdb = $this->zdb;

        // Phase 47.1: same gate as the menu — super admin / accounts without
        // an Adherent record do not see the "My registrations" tile.
        $hasMemberAccount = $login !== null
            && $login->isLogged()
            && !$login->isSuperAdmin()
            && (int)$login->id > 0;

        $tiles = [];
        if ($hasMemberAccount) {
            $tiles[] = [
                'label' => _T('My registrations', 'courses'),
                'title' => _T('Register for sessions and view your registrations', 'courses'),
                'route' => [
                    'name' => 'coursesMyRegistrations',
                ],
                'icon' => 'calendar_spiral',
            ];
        }

        // Tuile "Mes seances comme moniteur" — visible si l'adherent
        //  - est responsable de groupe pur (ni admin ni staff) — peut se
        //    proposer volontaire, OU
        //  - est deja moniteur d'au moins une seance.
        // Les admin et staff ne voient pas la tuile par defaut, meme s'ils
        // sont aussi groupManager — sauf s'ils sont affectes comme moniteur.
        if ($login !== null && $login->isLogged()) {
            $memberId = (int)$login->id;
            $isPureGroupManager = $login->isGroupManager()
                && !$login->isAdmin()
                && !$login->isStaff();
            $canSeeInstructorPage = $isPureGroupManager
                || ($memberId > 0 && SessionInstructor::countSessionsForMember($zdb, $memberId) > 0)
                || ($memberId > 0 && !empty(InstructorSolicitation::getPendingForMember($zdb, $memberId)));
            if ($canSeeInstructorPage) {
                $tiles[] = [
                    'label' => _T('My instructor sessions', 'courses'),
                    'title' => _T('View the sessions where you are registered as instructor', 'courses'),
                    'route' => [
                        'name' => 'coursesMyInstructorSessions',
                    ],
                    'icon' => 'clipboard',
                ];
            }

            // Le staff a la tuile dans "Activites" (getDashboards).
            if (
                !$login->isAdmin() && !$login->isStaff()
                && InstructorAvailabilityController::canDeclare($zdb, $login)
            ) {
                $tiles[] = self::planningDashboard();
            }
        }

        return $tiles;
    }

    /**
     * @return array<string, mixed>
     */
    private static function planningDashboard(): array
    {
        return [
            'label' => _T('Instructor planning', 'courses'),
            'title' => _T('Who leads which session, who is available and who is absent, day by day', 'courses'),
            'route' => [
                'name' => 'coursesInstructorPlanning',
            ],
            'icon' => 'date',
        ];
    }

    public function getListActions(Adherent $member): array
    {
        return [];
    }

    public function getDetailedActions(Adherent $member): array
    {
        return [];
    }

    public function getBatchActions(): array
    {
        return [];
    }

    public function isInstalled(): bool
    {
        try {
            $select = $this->zdb->select('courses_events');
            $select->limit(1);
            $this->zdb->execute($select);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
