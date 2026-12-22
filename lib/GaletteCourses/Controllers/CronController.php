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

use Galette\Controllers\AbstractController;
use Galette\Core\PluginControllerTrait;
use GaletteCourses\DailyRun;
use GaletteCourses\Notification\CourseNotification;
use GaletteCourses\MemberPreferences;
use GaletteCourses\PluginPreferences;
use Slim\Psr7\Request;
use Slim\Psr7\Response;
use DI\Attribute\Inject;
use Analog\Analog;

/**
 * @author Team CCAG <contact@ccag42.org>
 */
class CronController extends AbstractController
{
    use PluginControllerTrait;

    /**
     * @var array<string, mixed>
     */
    #[Inject("Plugin Galette Courses")]
    protected array $module_info;

    /**
     * Constant-time cron token check. Returns null when the request is
     * authorized, or a ready-to-emit 403 Response otherwise.
     */
    private function verifyCronToken(
        Request $request,
        Response $response,
        PluginPreferences $pluginPrefs
    ): ?Response {
        $params        = $request->getQueryParams();
        $providedToken = (string)($params['token'] ?? '');
        $expectedToken = $pluginPrefs->getCronToken();

        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            $response->getBody()->write('Unauthorized');
            return $response->withStatus(403);
        }
        return null;
    }

    /**
     * Force the association default language for the whole cron run.
     *
     * Cron endpoints are hit unattended (curl: no session cookie, and usually
     * no Accept-Language header), so Galette builds its I18n from
     * I18n::DEFAULT_LANG — en_US. The plugin catalog is registered for the
     * 'courses' domain as usual, but every _T() lookup then resolves against
     * the en_US locale and returns the English msgid. Hence digests going out
     * with a French body (MailTemplate rows are stored in fr_FR) and an
     * English unsubscribe footer.
     *
     * Switching to pref_lang puts the whole run — emails, history entries,
     * response text — in the association language.
     * Wrapped: a failure can never break the cron.
     */
    private function applyAssociationLanguage(): void
    {
        try {
            $lang = (string)($this->preferences->pref_lang ?? '');
            if ($lang !== '') {
                $this->i18n->changeLanguage($lang);
            }
        } catch (\Throwable $e) {
            Analog::log(
                'Courses cron: could not switch to association language: ' . $e->getMessage(),
                Analog::WARNING
            );
        }
    }

    /**
     * Auto-generate sessions for all validated recurring events, then send the
     * digests (see DailyRun).
     * Called via cron: GET /plugins/courses/cron/generate-sessions?token=XXX
     *
     * Galette 2.0 runs the same work from its own cron command (task
     * `courses:daily`): this URL is for instances that do not run it. Do not
     * use both, the digests would only go out once anyway but sessions would
     * be generated at two different times.
     */
    public function generateSessions(Request $request, Response $response): Response
    {
        $pluginPrefs = new PluginPreferences($this->zdb);

        if (($denied = $this->verifyCronToken($request, $response, $pluginPrefs)) !== null) {
            return $denied;
        }

        $this->applyAssociationLanguage();

        try {
            $result = (new DailyRun($this->zdb, $this->preferences, $this->history))->run($pluginPrefs);
        } catch (\Throwable $e) {
            $response->getBody()->write('Internal server error');
            return $response->withStatus(500);
        }
        $body = DailyRun::summary($result);

        $response->getBody()->write($body);
        return $response->withHeader('Content-Type', 'text/plain');
    }

    /**
     * Sweep the pending-notifications queue and send the daily digest
     * (one consolidated email per group manager listing sessions still
     * waiting for an instructor).
     *
     * Called via cron: GET /plugins/courses/cron/send-digest?token=XXX
     *
     * Also runs at the end of /cron/generate-sessions, so projects that
     * already trigger that endpoint daily do not need to add a second cron.
     */
    public function sendDigest(Request $request, Response $response): Response
    {
        $pluginPrefs = new PluginPreferences($this->zdb);

        if (($denied = $this->verifyCronToken($request, $response, $pluginPrefs)) !== null) {
            return $denied;
        }

        $this->applyAssociationLanguage();

        $notification = new CourseNotification(
            $this->zdb,
            $this->preferences,
            $pluginPrefs,
            new MemberPreferences($this->zdb),
            $this->history
        );

        $digest = $notification->sendDailyDigest();

        $body = sprintf(
            "[%s] Digest sweep complete.\n%d email(s) sent, %d session(s) listed, %d error(s).\n",
            date('Y-m-d H:i:s'),
            $digest['recipients'],
            $digest['sessions'],
            $digest['errors']
        );

        Analog::log(
            'Cron send-digest: ' . $digest['recipients'] . ' email(s) sent, '
            . $digest['sessions'] . ' session(s) listed.',
            Analog::INFO
        );

        $response->getBody()->write($body);
        return $response->withHeader('Content-Type', 'text/plain');
    }

    /**
     * Phase 59: sweep the pending-notifications queue for member-targeted refs
     * (instructor_assigned, session_open) and send the weekly consolidated email.
     *
     * Parent/child grouping: the household head (parent if reachable, else the
     * member) receives a single mail covering all linked members; children with
     * their own distinct email also receive their own copy.
     *
     * Called via cron: GET /plugins/courses/cron/send-weekly-digest?token=XXX
     * Also runs at the end of /cron/generate-sessions when today matches the
     * configured day-of-week, so a single daily cron call covers both digests.
     *
     * Add `&force=1` to the URL to bypass the day-of-week check (manual trigger).
     */
    public function sendWeeklyDigest(Request $request, Response $response): Response
    {
        $pluginPrefs = new PluginPreferences($this->zdb);

        if (($denied = $this->verifyCronToken($request, $response, $pluginPrefs)) !== null) {
            return $denied;
        }

        $params   = $request->getQueryParams();
        $force    = !empty($params['force']);
        $todayDow = (int)date('N');
        $cfgDow   = $pluginPrefs->getWeeklyDigestDay();
        if (!$force && $todayDow !== $cfgDow) {
            $body = sprintf(
                "[%s] Weekly digest skipped: today is day %d, configured day is %d. Use ?force=1 to override.\n",
                date('Y-m-d H:i:s'),
                $todayDow,
                $cfgDow
            );
            $response->getBody()->write($body);
            return $response->withHeader('Content-Type', 'text/plain');
        }

        $this->applyAssociationLanguage();

        $notification = new CourseNotification(
            $this->zdb,
            $this->preferences,
            $pluginPrefs,
            new MemberPreferences($this->zdb),
            $this->history
        );

        $digest = $notification->sendWeeklyDigestMember();

        $body = sprintf(
            "[%s] Weekly member digest complete.\n%d email(s) sent, %d session(s) listed, %d error(s).\n",
            date('Y-m-d H:i:s'),
            $digest['recipients'],
            $digest['sessions'],
            $digest['errors']
        );

        Analog::log(
            'Cron send-weekly-digest: ' . $digest['recipients'] . ' email(s) sent, '
            . $digest['sessions'] . ' session(s) listed.',
            Analog::INFO
        );

        $response->getBody()->write($body);
        return $response->withHeader('Content-Type', 'text/plain');
    }
}
