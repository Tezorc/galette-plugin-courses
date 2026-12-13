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
-- Migration MySQL/MariaDB du schema du plugin vers la version 0.8.
--
-- Convention Galette : `scripts/upgrade-to-<version>-<db_type>.sql`. Le
-- plugin passe en Need update tant qu'un administrateur n'a pas lance la mise
-- a jour depuis Configuration > Plugins.
--
-- Nombre de personnes par inscription (soiree de Noel, repas...) :
-- - events.ask_nb_persons : case a cocher, l'inscription demande combien de
--   personnes viennent ; events.max_persons_per_registration plafonne ce nombre
--   (NULL = seule la capacite de la seance limite).
-- - registrations.nb_persons : personnes annoncees a l'inscription (1 par
--   defaut, donc les inscriptions existantes ne changent pas) ;
--   registrations.nb_present : personnes reellement venues, saisi au pointage
--   (NULL = pas saisi).
-- - waitlist.nb_persons : personnes annoncees en liste d'attente, reprises a la
--   promotion.
-- sessions.current_registrations compte desormais des personnes, pas des
-- lignes ; avec nb_persons = 1 partout, les compteurs existants restent justes.
--
-- Note : `executeSql()` decoupe le fichier sur `;` et remplace `galette_` par le
-- prefixe reel de la base. Ne pas utiliser DELIMITER ni de procedure stockee ici.

ALTER TABLE galette_courses_events
    ADD COLUMN ask_nb_persons tinyint(1) NOT NULL DEFAULT 0 AFTER register_deadline_days,
    ADD COLUMN max_persons_per_registration int(10) unsigned DEFAULT NULL AFTER ask_nb_persons;

ALTER TABLE galette_courses_registrations
    ADD COLUMN nb_persons int(10) unsigned NOT NULL DEFAULT 1 AFTER registered_by,
    ADD COLUMN nb_present int(10) unsigned DEFAULT NULL AFTER nb_persons;

ALTER TABLE galette_courses_waitlist
    ADD COLUMN nb_persons int(10) unsigned NOT NULL DEFAULT 1 AFTER added_date;
