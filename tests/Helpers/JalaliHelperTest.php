<?php

declare(strict_types=1);

namespace Tests\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use IntlDateFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OsposConfigFixtureTrait;

class JalaliHelperTest extends CIUnitTestCase
{
    use OsposConfigFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();

        helper(['jalali', 'locale']);

        $this->injectOsposSettings(['calendar' => 'jalali', 'dateformat' => 'Y/m/d', 'timeformat' => 'H:i:s']);
    }

    /**
     * @return array<string, array{0: array{int, int, int}, 1: array{int, int, int}}>
     */
    public static function knownDatesProvider(): array
    {
        return [
            'Nowruz 1403'          => [[2024, 3, 20], [1403, 1, 1]],
            'Nowruz 1404'          => [[2025, 3, 21], [1404, 1, 1]],
            'Nowruz 1405'          => [[2026, 3, 21], [1405, 1, 1]],
            'leap day 1403'        => [[2025, 3, 20], [1403, 12, 30]],
            'last day of 1404'     => [[2026, 3, 20], [1404, 12, 29]],
            'Yalda 1405'           => [[2026, 12, 21], [1405, 9, 30]],
            'Gregorian leap day'   => [[2024, 2, 29], [1402, 12, 10]],
            'Unix epoch'           => [[1970, 1, 1], [1348, 10, 11]],
        ];
    }

    #[DataProvider('knownDatesProvider')]
    public function testConvertsBetweenCalendars(array $gregorian, array $jalali): void
    {
        $this->assertSame($jalali, gregorian_to_jalali(...$gregorian));
        $this->assertSame($gregorian, jalali_to_gregorian(...$jalali));
    }

    public function testMatchesIcuPersianCalendarOverSeveralYears(): void
    {
        $formatter = new IntlDateFormatter(
            'en_US@calendar=persian;numbers=latn',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            'UTC',
            IntlDateFormatter::TRADITIONAL,
            'y-M-d'
        );

        for ($day = 0; $day < 3 * 366; $day += 7) {
            $timestamp = gmmktime(12, 0, 0, 1, 1, 2024) + $day * 86400;
            [$gy, $gm, $gd] = array_map('intval', explode('-', gmdate('Y-n-j', $timestamp)));

            $this->assertSame($formatter->format($timestamp), implode('-', gregorian_to_jalali($gy, $gm, $gd)));
        }
    }

    public function testLeapYearsAndMonthLengths(): void
    {
        $this->assertTrue(is_jalali_leap_year(1399));
        $this->assertTrue(is_jalali_leap_year(1403));
        $this->assertFalse(is_jalali_leap_year(1404));
        $this->assertTrue(is_jalali_leap_year(1408));

        $this->assertSame(31, jalali_month_length(1405, 1));
        $this->assertSame(30, jalali_month_length(1405, 7));
        $this->assertSame(29, jalali_month_length(1404, 12));
        $this->assertSame(30, jalali_month_length(1403, 12));
    }

    public function testJdateFormatsLikeDate(): void
    {
        $timestamp = mktime(14, 5, 9, 12, 17, 2026);

        $this->assertSame('1405/09/26 14:05:09', jdate('Y/m/d H:i:s', $timestamp));
        $this->assertSame('26 آذر 1405', jdate('j F Y', $timestamp));
    }

    public function testParsesJalaliInputWithPersianDigits(): void
    {
        $date = parse_local_datetime('۱۴۰۵/۰۸/۱۰ ۰۹:۳۰:۰۰', 'Y/m/d H:i:s');

        $this->assertNotFalse($date);
        $this->assertSame('2026-11-01 09:30:00', $date->format('Y-m-d H:i:s'));
    }

    public function testRejectsInvalidJalaliInput(): void
    {
        $this->assertFalse(parse_local_datetime('1404/12/30', 'Y/m/d'));
        $this->assertFalse(parse_local_datetime('not a date', 'Y/m/d'));
        $this->assertFalse(parse_local_datetime(null, 'Y/m/d'));
    }

    public function testGregorianCalendarKeepsNativeParsing(): void
    {
        $this->injectOsposSettings(['calendar' => 'gregorian']);

        $date = parse_local_datetime('12/17/2026 10:00:00', 'm/d/Y H:i:s');

        $this->assertNotFalse($date);
        $this->assertSame('2026-12-17', $date->format('Y-m-d'));
        $this->assertSame('2026/12/17', local_date('Y/m/d', mktime(12, 0, 0, 12, 17, 2026)));
    }

    public function testMonthAndFiscalPeriodBounds(): void
    {
        $now = mktime(12, 0, 0, 12, 17, 2026); // 1405/09/26

        [$start, $end] = jalali_period_bounds('month', $now);
        $this->assertSame('2026-11-22 00:00:00', date('Y-m-d H:i:s', $start));
        $this->assertSame('2026-12-21 23:59:59', date('Y-m-d H:i:s', $end));

        [$start, $end] = jalali_period_bounds('year', $now);
        $this->assertSame('2026-03-21', date('Y-m-d', $start));
        $this->assertSame('2027-03-20', date('Y-m-d', $end));

        // Fiscal year starting in Mehr (month 7): 1405/07/01 to 1406/06/31.
        [$start, $end] = jalali_period_bounds('fiscal', $now, 0, 0, 7);
        $this->assertSame('1405/07/01', jdate('Y/m/d', $start));
        $this->assertSame('1406/06/31', jdate('Y/m/d', $end));
    }

    public function testDigitAndLetterNormalization(): void
    {
        $this->assertSame('1405', to_latin_digits('۱۴۰۵'));
        $this->assertSame('1405', to_latin_digits('١٤٠٥'));
        $this->assertSame('۲۵۰۰۰', to_persian_digits('25000'));
        $this->assertSame('علی کریمی 12', normalize_persian_text('علي كريمي ١٢'));
    }

    public function testLocalizesSqlDates(): void
    {
        $this->assertSame('1405/09/26', localize_sql_dates('2026-12-17'));

        $this->injectOsposSettings(['calendar' => 'gregorian']);
        $this->assertSame('2026-12-17', localize_sql_dates('2026-12-17'));
    }
}
