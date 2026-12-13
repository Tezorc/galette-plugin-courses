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

namespace GaletteCourses\Tests\Unit;

use Galette\Core\Db;
use GaletteCourses\MemberInfo;
use PHPUnit\Framework\TestCase;

/**
 * MemberInfo replaces `new Adherent($zdb, $id)`, which Galette 1.4 no longer
 * allows: the short name must keep Galette's format.
 *
 * @author Team CCAG <contact@ccag42.org>
 */
final class MemberInfoTest extends TestCase
{
    public function testShortNameKeepsGaletteFormat(): void
    {
        self::assertSame('DUPONT Jean-Pierre', MemberInfo::formatSName('Dupont', 'jean-pierre'));
        self::assertSame('ÉLODIE Marie', MemberInfo::formatSName('élodie', 'MARIE'));
        self::assertSame('MARTIN', MemberInfo::formatSName('Martin', ''));
        self::assertSame('', MemberInfo::formatSName(null, null));
    }

    public function testNoQueryForMissingOrInvalidIds(): void
    {
        $db = $this->createMock(Db::class);
        $db->expects($this->never())->method('select');

        self::assertNull(MemberInfo::get($db, 0));
        self::assertSame([], MemberInfo::getMany($db, [0, -3]));
        self::assertSame('', MemberInfo::sname($db, -1));
    }
}
