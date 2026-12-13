--
-- Copyright © 2026-2026 The Galette Team && The CCAG42 Team
--
-- This file is part of Galette Courses plugin (https://github.com/Tezorc/galette-plugin-courses).
--
-- Galette Courses Plugin is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- Galette Courses Plugin is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
--  GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with Galette Courses Plugin. If not, see <http://www.gnu.org/licenses/>.
--
-- Migration PostgreSQL du schema du plugin vers la version 0.8.
--
-- Equivalent de `upgrade-to-0.8-mysql.sql` : nombre de personnes par
-- inscription (case ask_nb_persons sur l'evenement, plafond
-- max_persons_per_registration, nb_persons / nb_present sur les inscriptions,
-- nb_persons sur la liste d'attente). Valeurs par defaut neutres : les
-- inscriptions existantes comptent toujours 1 personne.

ALTER TABLE galette_courses_events
    ADD COLUMN IF NOT EXISTS ask_nb_persons boolean NOT NULL DEFAULT false;
ALTER TABLE galette_courses_events
    ADD COLUMN IF NOT EXISTS max_persons_per_registration integer DEFAULT NULL;
ALTER TABLE galette_courses_registrations
    ADD COLUMN IF NOT EXISTS nb_persons integer NOT NULL DEFAULT 1;
ALTER TABLE galette_courses_registrations
    ADD COLUMN IF NOT EXISTS nb_present integer DEFAULT NULL;
ALTER TABLE galette_courses_waitlist
    ADD COLUMN IF NOT EXISTS nb_persons integer NOT NULL DEFAULT 1;
