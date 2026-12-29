<?php

declare(strict_types=1);

namespace Catlyn\DataImportBundle\Tests\Unit\Schedule;

use Catlyn\DataImportBundle\Schedule\CronExpression;
use PHPUnit\Framework\TestCase;

final class CronExpressionTest extends TestCase
{
    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    public function testMatches(): void
    {
        $workdays = new CronExpression('30 6 * * 1-5');
        self::assertTrue($workdays->matches(self::at('2026-12-29 06:30'))); // Tuesday
        self::assertFalse($workdays->matches(self::at('2026-12-27 06:30'))); // Sunday
        self::assertFalse($workdays->matches(self::at('2026-12-29 06:31')));

        self::assertTrue((new CronExpression('*/15 * * * *'))->matches(self::at('2026-01-01 10:45')));
        self::assertFalse((new CronExpression('*/15 * * * *'))->matches(self::at('2026-01-01 10:46')));
        self::assertTrue((new CronExpression('0 0 1 jan *'))->matches(self::at('2027-01-01 00:00')));
        self::assertTrue((new CronExpression('@daily'))->matches(self::at('2027-01-01 00:00')));
        self::assertTrue((new CronExpression('0 8 * * sun'))->matches(self::at('2026-12-27 08:00')));
        self::assertTrue((new CronExpression('0 8 * * 7'))->matches(self::at('2026-12-27 08:00')), '7 is Sunday too');
        // day and weekday both restricted: either one
        $either = new CronExpression('0 0 13 * 5');
        self::assertTrue($either->matches(self::at('2026-11-13 00:00')));
        self::assertTrue($either->matches(self::at('2026-12-04 00:00')));
    }

    public function testWasDueBetween(): void
    {
        $cron = new CronExpression('0 6 * * *');
        self::assertTrue($cron->wasDueBetween(self::at('2026-12-29 05:58'), self::at('2026-12-29 06:03')));
        self::assertFalse($cron->wasDueBetween(self::at('2026-12-29 06:00'), self::at('2026-12-29 06:03')), 'already started at 06:00');
        self::assertFalse($cron->wasDueBetween(self::at('2026-12-29 06:10'), self::at('2026-12-29 07:00')));
    }

    public function testInvalid(): void
    {
        self::assertFalse(CronExpression::isValid('every day'));
        self::assertFalse(CronExpression::isValid('61 * * * *'));
        self::assertFalse(CronExpression::isValid('* * * *'));
        self::assertTrue(CronExpression::isValid('0 6,18 * * mon-fri'));
    }
}
