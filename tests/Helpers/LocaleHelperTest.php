<?php

declare(strict_types=1);

namespace Tests\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\OsposConfigFixtureTrait;

class LocaleHelperTest extends CIUnitTestCase
{
    use OsposConfigFixtureTrait;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../app/Helpers/locale_helper.php';

        $this->injectOsposSettings(['dateformat' => 'Y-m-d']);
    }

    public function testValidDateReturnsTrue(): void
    {
        $this->assertTrue(isValidDate('2024-06-10'));
    }

    public function testInvalidDateFormatReturnsFalse(): void
    {
        $this->assertFalse(isValidDate('10/06/2024'));
    }

    public function testImpossibleDateReturnsFalse(): void
    {
        $this->assertFalse(isValidDate('2024-13-01'));
    }

    public function testPhpDateOverflowReturnsFalse(): void
    {
        // PHP silently overflows Feb 30 → Mar 1; the format()===candidate check catches this
        $this->assertFalse(isValidDate('2024-02-30'));
    }

    public function testEmptyStringReturnsFalse(): void
    {
        $this->assertFalse(isValidDate(''));
    }

    public function testLeapDayValidReturnsTrue(): void
    {
        $this->assertTrue(isValidDate('2024-02-29'));
    }

    public function testLeapDayInvalidYearReturnsFalse(): void
    {
        $this->assertFalse(isValidDate('2023-02-29'));
    }

    public function testPartialDateReturnsFalse(): void
    {
        $this->assertFalse(isValidDate('2024-06'));
    }

    private function injectTomanSettings(): void
    {
        $this->injectOsposSettings([
            'number_locale'        => 'en_US',
            'thousands_separator'  => '1',
            'currency_symbol'      => 'T',
            'currency_decimals'    => '0',
            'tax_included'         => '0',
            'money_display_factor' => '10',
        ]);
    }

    public function testParseCurrency_AcceptsTomanAndStoresRial(): void
    {
        $this->injectTomanSettings();

        $this->assertSame(1250000.0, parse_currency('125,000'));
        $this->assertSame(1250005.0, parse_currency('125,000.5'));
        $this->assertSame(1250000.0, parse_currency('۱۲۵٬۰۰۰'));
        $this->assertFalse(parse_currency('abc'));
    }

    public function testToCurrencyNoMoney_AcceptsRialAndShowsToman(): void
    {
        $this->injectTomanSettings();

        $this->assertSame('125,000', to_currency_no_money('1250000'));
        $this->assertSame('4,938.5', to_currency_no_money('49385'));
    }

    public function testParseDiscount_RequiresFixedTypeForCurrencyConversion(): void
    {
        $this->injectTomanSettings();

        $this->assertSame(50000.0, parse_discount('5,000', FIXED));
        $this->assertSame(10.0, parse_discount('10', PERCENT));
    }

    public function testMoneyDisplayFactor_RequiresPositiveFactor(): void
    {
        $this->injectOsposSettings(['money_display_factor' => '0']);

        $this->assertSame(1, money_display_factor());
    }
}
