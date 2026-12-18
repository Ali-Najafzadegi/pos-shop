<?php

declare(strict_types=1);

namespace Tests\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\OsposConfigFixtureTrait;

class PackageHelperTest extends CIUnitTestCase
{
    use OsposConfigFixtureTrait;

    private const HALF_KG = 1;
    private const ONE_KG = 2;
    private const TIN = 3;

    private array $packages = [
        self::HALF_KG => ['content_qty' => '0.500'],
        self::ONE_KG  => ['content_qty' => '1.000'],
        self::TIN     => ['content_qty' => '10.000'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        helper(['package', 'locale']);
        $this->injectOsposSettings(['number_locale' => 'en_US', 'thousands_separator' => '1', 'currency_symbol' => '', 'currency_decimals' => 0]);
    }

    public function testIsValidUnitQuantity_AcceptsWholeCountsAndGrams(): void
    {
        $this->assertTrue(is_valid_unit_quantity(3, UNIT_COUNT));
        $this->assertFalse(is_valid_unit_quantity(2.5, UNIT_COUNT));
        $this->assertTrue(is_valid_unit_quantity(0.4, UNIT_WEIGHT));
        $this->assertTrue(is_valid_unit_quantity('1.235', UNIT_VOLUME));
        $this->assertFalse(is_valid_unit_quantity(0.4005, UNIT_WEIGHT));
    }

    public function testSellableQuantity_AddsSealedContentToLooseStock(): void
    {
        $sellable = sellable_quantity(0.6, $this->packages, [self::HALF_KG => 40, self::ONE_KG => 28]);

        $this->assertEqualsWithDelta(48.6, $sellable, 0.0001);
    }

    public function testResolvePackageOpenings_RequiresOpeningWhenLooseStockIsShort(): void
    {
        $result = resolve_package_openings(0.4, 0.0, $this->packages, [self::ONE_KG => 50], []);

        $this->assertEqualsWithDelta(0.4, $result['shortage'], 0.0001);
        $this->assertTrue($result['can_open']);
        $this->assertSame([], $result['chosen']);
    }

    public function testResolvePackageOpenings_AcceptsChosenPackageThatCoversShortage(): void
    {
        $result = resolve_package_openings(0.4, 0.0, $this->packages, [self::ONE_KG => 50], [self::ONE_KG => 1]);

        $this->assertSame(0.0, $result['shortage']);
        $this->assertSame([self::ONE_KG => 1.0], $result['chosen']);
    }

    public function testResolvePackageOpenings_DropsOpeningsNoLongerNeeded(): void
    {
        // Quantity went down from 1.6 kg to 0.4 kg with 0.6 kg loose: no package needs opening
        $result = resolve_package_openings(0.4, 0.6, $this->packages, [self::ONE_KG => 50], [self::ONE_KG => 2]);

        $this->assertSame(0.0, $result['shortage']);
        $this->assertSame([], $result['chosen']);
    }

    public function testResolvePackageOpenings_RejectsOpeningMorePackagesThanAvailable(): void
    {
        $result = resolve_package_openings(3.0, 0.0, $this->packages, [self::ONE_KG => 1], [self::ONE_KG => 3]);

        $this->assertSame([self::ONE_KG => 1.0], $result['chosen']);
        $this->assertEqualsWithDelta(2.0, $result['shortage'], 0.0001);
        $this->assertFalse($result['can_open']);
    }

    public function testSuggestPackageOpenings_AcceptsSmallestSinglePackageThatCovers(): void
    {
        $available = [self::HALF_KG => 40, self::ONE_KG => 30, self::TIN => 2];

        $this->assertSame([self::HALF_KG => 1], suggest_package_openings(0.4, $this->packages, $available));
        $this->assertSame([self::ONE_KG => 1], suggest_package_openings(0.7, $this->packages, $available));
        $this->assertSame([self::TIN => 1], suggest_package_openings(4.0, $this->packages, $available));
    }

    public function testSuggestPackageOpenings_AcceptsCombinationWhenNoSinglePackageCovers(): void
    {
        $suggestion = suggest_package_openings(2.3, $this->packages, [self::HALF_KG => 5, self::ONE_KG => 2]);

        $this->assertSame([self::HALF_KG => 1, self::ONE_KG => 2], $suggestion);
    }

    public function testSuggestPackageOpenings_RejectsWhenNothingIsAvailable(): void
    {
        $this->assertSame([], suggest_package_openings(1.0, $this->packages, [self::ONE_KG => 0]));
    }

    public function testFormatUnitQuantity_AcceptsUnitPrecisionWithoutTrailingZeros(): void
    {
        $this->assertSame('0.4', format_unit_quantity('0.400', UNIT_WEIGHT));
        $this->assertSame('12', format_unit_quantity('12.000', UNIT_COUNT));
        $this->assertSame('1.25', format_unit_quantity(1.25, UNIT_VOLUME));
    }

    public function testLineQuantityLabel_AcceptsPackagesAndUnits(): void
    {
        $this->assertSame('2 ' . lang('Sales.package_unit'), line_quantity_label(['quantity' => 2, 'package_id' => 5]));
        $this->assertSame('0.4 ' . lang('Items.unit_kg'), line_quantity_label(['quantity' => '0.400', 'base_unit' => UNIT_WEIGHT]));
        $this->assertSame('3', line_quantity_label(['quantity' => '3.000', 'base_unit' => UNIT_COUNT]));
    }

    public function testScaleJsSettings_RequiresValidBaudRateAndUnit(): void
    {
        $settings = scale_js_settings(['scale_enabled' => '1', 'scale_baud_rate' => '999999', 'scale_unit' => 'lb']);

        $this->assertTrue($settings['enabled']);
        $this->assertSame(115200, $settings['baudRate']);
        $this->assertSame('kg', $settings['unit']);
    }
}
