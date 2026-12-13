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
use Galette\Entity\Adherent;
use Throwable;

/**
 * Name, nickname and email of a member, read straight from the members table.
 *
 * The plugin only ever needed these three fields from `new Adherent($zdb, $id)`.
 * Galette 1.4 builds members through the container (a dozen injected services),
 * so that call throws a TypeError; it was caught everywhere, which silently
 * emptied names, dropped the household on "My registrations" and lost the
 * event creator's email. One light query also beats loading a full member.
 *
 * @author Team CCAG <contact@ccag42.org>
 */
final class MemberInfo
{
    /**
     * Galette's short name: last name upper-cased, first name capitalised.
     */
    public static function formatSName(?string $name, ?string $surname): string
    {
        return trim(
            mb_strtoupper((string)$name, 'UTF-8')
            . ' '
            . ucwords(mb_strtolower((string)$surname, 'UTF-8'), " \t\r\n\f\v-")
        );
    }

    /**
     * @return array{sname: string, nickname: string, email: string}|null null when the member does not exist
     */
    public static function get(Db $zdb, int $memberId): ?array
    {
        if ($memberId <= 0) {
            return null;
        }
        return self::getMany($zdb, [$memberId])[$memberId] ?? null;
    }

    /**
     * @param int[] $memberIds
     * @return array<int, array{sname: string, nickname: string, email: string}>
     */
    public static function getMany(Db $zdb, array $memberIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $result = [];
        try {
            $select = $zdb->select(Adherent::TABLE);
            $select->columns([Adherent::PK, 'nom_adh', 'prenom_adh', 'pseudo_adh', 'email_adh']);
            $select->where->in(Adherent::PK, $ids);
            foreach ($zdb->execute($select) as $row) {
                $result[(int)$row->{Adherent::PK}] = [
                    'sname'    => self::formatSName($row->nom_adh ?? '', $row->prenom_adh ?? ''),
                    'nickname' => (string)($row->pseudo_adh ?? ''),
                    'email'    => (string)($row->email_adh ?? ''),
                ];
            }
        } catch (Throwable $e) {
            Analog::log('MemberInfo: cannot load members ' . implode(',', $ids) . ': ' . $e->getMessage(), Analog::ERROR);
        }
        return $result;
    }

    /**
     * Short name of a member, '' when unknown.
     */
    public static function sname(Db $zdb, int $memberId): string
    {
        return self::get($zdb, $memberId)['sname'] ?? '';
    }
}
