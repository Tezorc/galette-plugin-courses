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

namespace GaletteCourses\ScheduledTasks;

use Galette\Core\Db;
use Galette\Core\History;
use Galette\Core\I18n;
use Galette\Core\Preferences;
use Galette\Core\ScheduledTasks\ScheduledTaskInterface;
use Galette\Core\ScheduledTasks\SendingHour;
use GaletteCourses\DailyRun;
use GaletteCourses\PluginPreferences;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Daily work of the plugin, run by the Galette `cron` command (Galette 2.0).
 *
 * The command runs every few minutes: the task works once a day, from the
 * hour set in the plugin preferences (`cron --now` lifts the hour), and
 * remembers the day of its last run. That day is written before the work,
 * so a failing run is not retried every few minutes, mailing the same
 * people again; the failure is reported and the next day runs normally.
 *
 * @author Team CCAG <contact@ccag42.org>
 */
final class DailyTask implements ScheduledTaskInterface
{
    public function __construct(
        private readonly Db $zdb,
        private readonly Preferences $preferences,
        private readonly History $history,
        private readonly I18n $i18n,
        private readonly SendingHour $sendingHour
    ) {
    }

    public function getName(): string
    {
        return 'courses:daily';
    }

    public function getDescription(): string
    {
        return 'Generate the sessions of recurring events, send the courses digests';
    }

    public function run(OutputInterface $output): int
    {
        $pluginPrefs = new PluginPreferences($this->zdb);
        $today       = date('Y-m-d');

        if ($pluginPrefs->getLastDailyRun() === $today) {
            $output->writeln('Courses daily work already done today.', OutputInterface::VERBOSITY_VERBOSE);
            return Command::SUCCESS;
        }

        $hour = $pluginPrefs->getDailyHour();
        if (!$this->sendingHour->isReached($hour)) {
            $output->writeln(
                sprintf('Courses daily work does not start before %02d:00.', $hour),
                OutputInterface::VERBOSITY_VERBOSE
            );
            return Command::SUCCESS;
        }

        // Unsubscribe links of the emails need the instance URL, and there is
        // no request to guess it from.
        if (empty($this->preferences->getConfigValue('pref_galette_url'))) {
            $output->writeln(
                'Courses daily work cannot run: set the instance URL from the advanced configuration,'
                . ' or define the "GALETTE_URI" constant.'
            );
            return Command::FAILURE;
        }

        if (!$pluginPrefs->setLastDailyRun($today)) {
            $output->writeln('Courses daily work not run: the day of the run cannot be stored.');
            return Command::FAILURE;
        }

        // No request, no session: I18n is in its default language, while the
        // emails and history entries are in the association one.
        $lang = (string)($this->preferences->pref_lang ?? '');
        if ($lang !== '') {
            try {
                $this->i18n->changeLanguage($lang);
            } catch (Throwable $e) {
                $output->writeln('Courses: cannot switch to ' . $lang . ': ' . $e->getMessage(), OutputInterface::VERBOSITY_VERBOSE);
            }
        }

        $result = (new DailyRun($this->zdb, $this->preferences, $this->history))->run($pluginPrefs);
        $errors = $result['digest']['errors'] + ($result['weekly']['errors'] ?? 0);
        if ($errors > 0) {
            $output->writeln(DailyRun::summary($result));
            return Command::FAILURE;
        }
        $output->writeln(DailyRun::summary($result), OutputInterface::VERBOSITY_VERBOSE);
        return Command::SUCCESS;
    }
}
