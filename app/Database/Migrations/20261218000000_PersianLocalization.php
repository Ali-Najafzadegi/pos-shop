<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Persian (Iran) defaults for the «ترازو» edition.
 *
 * Adds the settings this edition introduces (calendar, digits, brand) and
 * replaces the stock English/US sample values with Iranian ones. Each value is
 * only replaced while it still equals the original sample value, so settings a
 * shop has already chosen are never overwritten.
 */
class PersianLocalization extends Migration
{
    /**
     * New settings: key => value.
     */
    private const NEW_SETTINGS = [
        'calendar'       => 'jalali',
        'persian_digits' => '1',
        'app_brand'      => 'ترازو',
    ];

    /**
     * Sample values to replace: key => [original values, Persian value].
     */
    private const REPLACEMENTS = [
        'language'                 => [['english'], 'persian'],
        'language_code'            => [['en'], 'fa'],
        'company'                  => [['Open Source Point of Sale'], 'فروشگاه من'],
        'address'                  => [['123 Nowhere street'], 'نشانی فروشگاه'],
        'phone'                    => [['555-555-5555'], '021-00000000'],
        'return_policy'            => [['Test'], 'کالای فروخته‌شده تا ۷ روز با ارائه رسید و سالم بودن بسته‌بندی قابل تعویض است.'],
        'timezone'                 => [['America/New_York'], 'Asia/Tehran'],
        'dateformat'               => [['m/d/Y'], 'Y/m/d'],
        'currency_symbol'          => [['$'], 'ریال'],
        'currency_code'            => [['', 'USD'], 'IRR'],
        'number_locale'            => [['en_US'], 'fa_IR@numbers=latn'],
        'currency_decimals'        => [['2'], '0'],
        'tax_decimals'             => [['2'], '0'],
        'cash_decimals'            => [['2'], '0'],
        'country_codes'            => [['us'], 'ir'],
        'default_tax_rate'         => [['8'], '10'],
        'tax_included'             => [['0'], '1'],
        'default_tax_1_name'       => [['', 'Sales Tax'], 'ارزش افزوده'],
        'default_tax_1_rate'       => [[''], '10'],
        'enforce_privacy'          => [['1'], '0'],
        'invoice_email_message'    => [['Dear {CU}, In attachment the receipt for sale {ISEQ}', 'Dear $CU, In attachment the receipt for sale $INV'], '{CU} گرامی، رسید خرید شماره {ISEQ} به پیوست ارسال شده است. با تشکر از خرید شما.'],
        'invoice_default_comments' => [['This is a default comment'], 'با تشکر از خرید شما'],
        'quote_default_comments'   => [['This is a default quote comment'], 'این پیش‌فاکتور تا ۷ روز اعتبار دارد.'],
    ];

    /**
     * Expense categories created on a fresh install: name => description.
     */
    private const EXPENSE_CATEGORIES = [
        'اجاره'          => 'اجاره و شارژ محل کسب',
        'قبوض'           => 'آب، برق، گاز، تلفن و اینترنت',
        'حقوق و دستمزد'  => 'حقوق، دستمزد و بیمه کارکنان',
        'حمل و نقل'      => 'کرایه حمل کالا و پیک',
        'تعمیر و نگهداری' => 'تعمیر تجهیزات و نگهداری فروشگاه',
        'متفرقه'         => 'سایر هزینه‌ها',
    ];

    public function up(): void
    {
        $config = $this->db->table('app_config');

        foreach (self::NEW_SETTINGS as $key => $value) {
            if ($this->db->table('app_config')->where('key', $key)->countAllResults() === 0) {
                $config->insert(['key' => $key, 'value' => $value]);
            }
        }

        foreach (self::REPLACEMENTS as $key => [$originals, $value]) {
            $this->db->table('app_config')
                ->where('key', $key)
                ->whereIn('value', $originals)
                ->update(['value' => $value]);
        }

        $this->db->table('stock_locations')
            ->where('location_name', 'stock')
            ->update(['location_name' => 'انبار اصلی']);

        $this->db->table('people')
            ->where('first_name', 'John')
            ->where('last_name', 'Doe')
            ->update(['first_name' => 'مدیر', 'last_name' => 'سیستم']);

        $this->db->table('employees')
            ->where('username', 'admin')
            ->where('language_code', 'en')
            ->update(['language_code' => 'fa', 'language' => 'persian']);

        if ($this->db->table('expense_categories')->countAllResults() === 0) {
            foreach (self::EXPENSE_CATEGORIES as $name => $description) {
                $this->db->table('expense_categories')->insert([
                    'category_name'        => $name,
                    'category_description' => $description,
                    'deleted'              => 0,
                ]);
            }
        }

        // Settings are cached once loaded; drop the cache so the new values apply immediately
        service('cache')->delete('settings');
    }

    public function down(): void
    {
        $this->db->table('app_config')->whereIn('key', array_keys(self::NEW_SETTINGS))->delete();
    }
}
