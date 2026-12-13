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

namespace GaletteCourses\Tests\Unit\Entity;

use Galette\Core\Db;
use GaletteCourses\Entity\Event;
use GaletteCourses\Entity\EventType;
use GaletteCourses\Entity\Session;
use PHPUnit\Framework\TestCase;

/**
 * Head count per registration (dbver 0.8): the event checkbox, the clamping
 * of the posted number, and the capacity check counting people.
 *
 * @author Team CCAG <contact@ccag42.org>
 */
final class NbPersonsTest extends TestCase
{
    /**
     * @param array<string, string> $extra
     */
    private function event(array $extra = []): Event
    {
        $event = new Event($this->createMock(Db::class));
        $event->check(['name' => 'Soirée de Noël', 'type_id' => '7'] + $extra);
        return $event;
    }

    private function session(?int $capacity, int $current): Session
    {
        $session = new Session($this->createMock(Db::class));
        (new \ReflectionProperty(Session::class, 'max_capacity'))->setValue($session, $capacity);
        (new \ReflectionProperty(Session::class, 'current_registrations'))->setValue($session, $current);
        return $session;
    }

    public function testEventDoesNotAskByDefault(): void
    {
        $event = $this->event();

        self::assertFalse($event->asksNbPersons());
        self::assertNull($event->getMaxPersonsPerRegistration());
    }

    public function testPostedCountIsIgnoredWhenEventDoesNotAsk(): void
    {
        $event = $this->event(['max_persons_per_registration' => '5']);

        self::assertSame(1, $event->normalizeNbPersons('4'));
        // The cap is meaningless without the checkbox and is not kept.
        self::assertNull($event->getMaxPersonsPerRegistration());
    }

    public function testPostedCountIsClampedToOneAndToTheCap(): void
    {
        $event = $this->event(['ask_nb_persons' => '1', 'max_persons_per_registration' => '5']);

        self::assertTrue($event->asksNbPersons());
        self::assertSame(5, $event->getMaxPersonsPerRegistration());
        self::assertSame(3, $event->normalizeNbPersons('3'));
        self::assertSame(5, $event->normalizeNbPersons('12'));
        self::assertSame(1, $event->normalizeNbPersons('0'));
        self::assertSame(1, $event->normalizeNbPersons('-2'));
        self::assertSame(1, $event->normalizeNbPersons('abc'));
        self::assertSame(1, $event->normalizeNbPersons(null));
    }

    public function testNoCapLeavesTheCountFree(): void
    {
        $event = $this->event(['ask_nb_persons' => '1', 'max_persons_per_registration' => '']);

        self::assertNull($event->getMaxPersonsPerRegistration());
        self::assertSame(40, $event->normalizeNbPersons('40'));
    }

    public function testUnlimitedSessionHasRoomForAnyParty(): void
    {
        self::assertTrue($this->session(null, 500)->hasRoomFor(50));
    }

    public function testWholePartyMustFit(): void
    {
        $session = $this->session(30, 27);

        self::assertFalse($session->isFull());
        self::assertTrue($session->hasRoomFor(3));
        self::assertFalse($session->hasRoomFor(4));
        self::assertSame(3, $session->getRemainingSpots());
    }

    public function testFullSessionHasNoRoomEvenForOne(): void
    {
        $session = $this->session(30, 30);

        self::assertTrue($session->isFull());
        self::assertFalse($session->hasRoomFor(1));
    }

    /**
     * Statistics leave out the catch-all type, found by label because its id
     * depends on the installation.
     */
    public function testOtherTypeIsRecognisedByLabel(): void
    {
        self::assertTrue(EventType::isOtherLabel('Autre'));
        self::assertTrue(EventType::isOtherLabel(' autre '));
        self::assertTrue(EventType::isOtherLabel('AUTRE'));
        self::assertTrue(EventType::isOtherLabel('Other'));
        self::assertFalse(EventType::isOtherLabel('Cours'));
        self::assertFalse(EventType::isOtherLabel('Autres activités'));
    }
}
