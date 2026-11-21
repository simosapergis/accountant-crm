<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once CRM_TEST_APP_ROOT . '/includes/functions.php';

final class GreekDateDisplayTest extends TestCase
{
    public function testDatabaseDateIsDisplayedWithDayMonthYearAndHyphens(): void
    {
        self::assertSame('12-03-1986', greekDateFromDb('1986-03-12'));
        self::assertSame('01-01-2026', greekDateFromDb('2026-01-01'));
        self::assertSame('31-12-2026', greekDateFromDb('2026-12-31'));
    }

    public function testAbsentAndZeroDatesHaveNoDisplayValue(): void
    {
        foreach ([null, '', '0000-00-00'] as $date) {
            self::assertSame('', greekDateFromDb($date));
        }
    }

    public function testOnlyStrictValidDatabaseDatesAreDisplayed(): void
    {
        foreach (['2026-02-29', '2024-02-30', '2026-13-01', '2026-00-01', '2026-01-00', '0000-01-01', '2026-1-01', '2026-01-1', '26-01-01', '2026/01/01', '01-01-2026', '2026-01-01 00:00:00', ' 2026-01-01', '2026-01-01 ', 'not-a-date'] as $date) {
            self::assertSame('', greekDateFromDb($date), 'Unexpected display for invalid database date: ' . $date);
        }
    }

    public function testLeapDayUsesGregorianCalendarRules(): void
    {
        self::assertSame('29-02-2024', greekDateFromDb('2024-02-29'));
        self::assertSame('29-02-2000', greekDateFromDb('2000-02-29'));
        self::assertSame('', greekDateFromDb('1900-02-29'));
    }
}
