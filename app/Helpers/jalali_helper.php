<?php

/**
 * Persian (Jalali / Shamsi) calendar, digit and direction helpers.
 *
 * Dates are always stored in the database as Gregorian values. These helpers
 * only change how dates are shown to and read from the user, based on the
 * `calendar` setting ('jalali' or 'gregorian').
 *
 * The conversion algorithm is a port of jalaali-js (MIT licence,
 * https://github.com/jalaali/jalaali-js), which follows the official
 * Iranian calendar for the years 1178 to 1633 AP.
 */

use Config\OSPOS;

const JALALI_BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];

const RTL_LANGUAGE_CODES = ['fa', 'ar', 'ar-EG', 'ar-LB', 'he', 'ur', 'ckb'];

function jalali_div(int $a, int $b): int
{
    return intdiv($a, $b);
}

function jalali_mod(int $a, int $b): int
{
    return $a - intdiv($a, $b) * $b;
}

/**
 * @return array{leap: int, gy: int, march: int}
 */
function jalali_cal(int $jy): array
{
    $breaksCount = count(JALALI_BREAKS);
    $gy = $jy + 621;
    $leapJ = -14;
    $jp = JALALI_BREAKS[0];
    $jump = 0;

    if ($jy < $jp || $jy >= JALALI_BREAKS[$breaksCount - 1]) {
        throw new InvalidArgumentException("Invalid Jalali year $jy");
    }

    for ($i = 1; $i < $breaksCount; $i++) {
        $jm = JALALI_BREAKS[$i];
        $jump = $jm - $jp;
        if ($jy < $jm) {
            break;
        }
        $leapJ = $leapJ + jalali_div($jump, 33) * 8 + jalali_div(jalali_mod($jump, 33), 4);
        $jp = $jm;
    }

    $n = $jy - $jp;
    $leapJ = $leapJ + jalali_div($n, 33) * 8 + jalali_div(jalali_mod($n, 33) + 3, 4);
    if (jalali_mod($jump, 33) === 4 && $jump - $n === 4) {
        $leapJ++;
    }

    $leapG = jalali_div($gy, 4) - jalali_div((jalali_div($gy, 100) + 1) * 3, 4) - 150;
    $march = 20 + $leapJ - $leapG;

    if ($jump - $n < 6) {
        $n = $n - $jump + jalali_div($jump + 4, 33) * 33;
    }
    $leap = jalali_mod(jalali_mod($n + 1, 33) - 1, 4);
    if ($leap === -1) {
        $leap = 4;
    }

    return ['leap' => $leap, 'gy' => $gy, 'march' => $march];
}

function gregorian_to_day_number(int $gy, int $gm, int $gd): int
{
    $d = jalali_div(($gy + jalali_div($gm - 8, 6) + 100100) * 1461, 4)
        + jalali_div(153 * jalali_mod($gm + 9, 12) + 2, 5)
        + $gd - 34840408;

    return $d - jalali_div(jalali_div($gy + 100100 + jalali_div($gm - 8, 6), 100) * 3, 4) + 752;
}

/**
 * @return int[] [year, month, day]
 */
function day_number_to_gregorian(int $jdn): array
{
    $j = 4 * $jdn + 139361631;
    $j = $j + jalali_div(jalali_div(4 * $jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
    $i = jalali_div(jalali_mod($j, 1461), 4) * 5 + 308;
    $gd = jalali_div(jalali_mod($i, 153), 5) + 1;
    $gm = jalali_mod(jalali_div($i, 153), 12) + 1;
    $gy = jalali_div($j, 1461) - 100100 + jalali_div(8 - $gm, 6);

    return [$gy, $gm, $gd];
}

function jalali_to_day_number(int $jy, int $jm, int $jd): int
{
    $r = jalali_cal($jy);

    return gregorian_to_day_number($r['gy'], 3, $r['march']) + ($jm - 1) * 31 - jalali_div($jm, 7) * ($jm - 7) + $jd - 1;
}

/**
 * @return int[] [year, month, day]
 */
function day_number_to_jalali(int $jdn): array
{
    [$gy] = day_number_to_gregorian($jdn);
    $jy = $gy - 621;
    $r = jalali_cal($jy);
    $jdn1f = gregorian_to_day_number($gy, 3, $r['march']);
    $k = $jdn - $jdn1f;

    if ($k >= 0) {
        if ($k <= 185) {
            return [$jy, 1 + jalali_div($k, 31), jalali_mod($k, 31) + 1];
        }
        $k -= 186;
    } else {
        $jy--;
        $k += 179;
        if ($r['leap'] === 1) {
            $k++;
        }
    }

    return [$jy, 7 + jalali_div($k, 30), jalali_mod($k, 30) + 1];
}

/**
 * @return int[] [year, month, day]
 */
function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    return day_number_to_jalali(gregorian_to_day_number($gy, $gm, $gd));
}

/**
 * @return int[] [year, month, day]
 */
function jalali_to_gregorian(int $jy, int $jm, int $jd): array
{
    return day_number_to_gregorian(jalali_to_day_number($jy, $jm, $jd));
}

function is_jalali_leap_year(int $jy): bool
{
    return jalali_cal($jy)['leap'] === 0;
}

function jalali_month_length(int $jy, int $jm): int
{
    if ($jm <= 6) {
        return 31;
    }
    if ($jm <= 11) {
        return 30;
    }

    return is_jalali_leap_year($jy) ? 30 : 29;
}

function is_valid_jalali_date(int $jy, int $jm, int $jd): bool
{
    return $jy >= -61 && $jy <= 3177 && $jm >= 1 && $jm <= 12 && $jd >= 1 && $jd <= jalali_month_length($jy, $jm);
}

/**
 * @return string[] Jalali month names, index 1 = Farvardin
 */
function jalali_month_names(bool $persian = true): array
{
    if ($persian) {
        return [1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    }

    return [1 => 'Farvardin', 'Ordibehesht', 'Khordad', 'Tir', 'Mordad', 'Shahrivar', 'Mehr', 'Aban', 'Azar', 'Dey', 'Bahman', 'Esfand'];
}

/**
 * @return string[] Week day names indexed like PHP date('w'): 0 = Sunday
 */
function jalali_weekday_names(bool $short = false): array
{
    if ($short) {
        return ['ی', 'د', 'س', 'چ', 'پ', 'ج', 'ش'];
    }

    return ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
}

function calendar_setting(): string
{
    $config = config(OSPOS::class)->settings;

    return ($config['calendar'] ?? 'gregorian') === 'jalali' ? 'jalali' : 'gregorian';
}

function use_jalali(): bool
{
    return calendar_setting() === 'jalali';
}

function is_rtl(): bool
{
    return in_array(current_language_code(), RTL_LANGUAGE_CODES, true);
}

function html_dir(): string
{
    return is_rtl() ? 'rtl' : 'ltr';
}

/**
 * True when digits should be displayed as Persian digits (۰-۹).
 * The stored and submitted values always keep Latin digits; the conversion
 * happens in the display font (Vazirmatn FD) and in printed documents.
 */
function use_persian_digits(): bool
{
    $config = config(OSPOS::class)->settings;

    return ($config['persian_digits'] ?? '0') === '1';
}

/**
 * Converts Persian (۰-۹) and Arabic-Indic (٠-٩) digits and separators to Latin.
 */
function to_latin_digits(string $value): string
{
    static $map = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '٫' => '.', '٬' => ',',
    ];

    return strtr($value, $map);
}

/**
 * Converts Latin digits to Persian digits, for output channels that cannot rely
 * on the display font (e.g. SMS text or PDF documents).
 */
function to_persian_digits(string $value): string
{
    return strtr($value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

/**
 * Unifies Arabic variants of Persian letters (ي ك ة) and digits so that
 * searches match whatever keyboard layout the user typed with.
 */
function normalize_persian_text(string $value): string
{
    return strtr(to_latin_digits($value), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
}

/**
 * Formats a timestamp like PHP date(), using the Jalali calendar.
 */
function jdate(string $format, ?int $timestamp = null): string
{
    $timestamp ??= time();
    [$gy, $gm, $gd] = array_map('intval', explode('-', date('Y-n-j', $timestamp)));
    [$jy, $jm, $jd] = gregorian_to_jalali($gy, $gm, $gd);

    $persian = current_language_code() !== 'en' && current_language_code() !== 'en-GB';
    $months = jalali_month_names($persian);
    $weekday = (int) date('w', $timestamp);
    $dayOfYear = $jm <= 7 ? ($jm - 1) * 31 + $jd - 1 : 186 + ($jm - 7) * 30 + $jd - 1;

    $output = '';
    $length = strlen($format);

    for ($i = 0; $i < $length; $i++) {
        $char = $format[$i];

        if ($char === '\\') {
            $i++;
            $output .= $format[$i] ?? '';
            continue;
        }

        $output .= match ($char) {
            'd'     => str_pad((string) $jd, 2, '0', STR_PAD_LEFT),
            'j'     => (string) $jd,
            'D'     => $persian ? jalali_weekday_names(true)[$weekday] : date('D', $timestamp),
            'l'     => $persian ? jalali_weekday_names()[$weekday] : date('l', $timestamp),
            'N'     => (string) ((($weekday + 1) % 7) + 1),
            'w'     => (string) (($weekday + 1) % 7),
            'z'     => (string) $dayOfYear,
            'S'     => $persian ? 'م' : '',
            'F', 'M' => $months[$jm],
            'm'     => str_pad((string) $jm, 2, '0', STR_PAD_LEFT),
            'n'     => (string) $jm,
            't'     => (string) jalali_month_length($jy, $jm),
            'L'     => is_jalali_leap_year($jy) ? '1' : '0',
            'Y', 'o' => (string) $jy,
            'y'     => substr((string) $jy, -2),
            'a'     => $persian ? (date('a', $timestamp) === 'am' ? 'ق.ظ' : 'ب.ظ') : date('a', $timestamp),
            'A'     => $persian ? (date('a', $timestamp) === 'am' ? 'ق.ظ' : 'ب.ظ') : date('A', $timestamp),
            'c'     => sprintf('%04d-%02d-%02d', $jy, $jm, $jd) . date('\TH:i:sP', $timestamp),
            'r'     => jdate('D، j F Y H:i:s O', $timestamp),
            'B', 'g', 'G', 'h', 'H', 'i', 's', 'u', 'v', 'e', 'I', 'O', 'P', 'p', 'T', 'Z', 'U', 'W' => date($char, $timestamp),
            default => $char,
        };
    }

    return $output;
}

/**
 * Formats a timestamp for display using the configured calendar.
 */
function local_date(string $format, ?int $timestamp = null): string
{
    return use_jalali() ? jdate($format, $timestamp) : date($format, $timestamp ?? time());
}

/**
 * Parses a date string the user entered in the given PHP date() format,
 * using the configured calendar. Mirrors date_create_from_format(): fields
 * missing from the format take the current time.
 */
function parse_local_datetime(?string $value, string $format): DateTime|false
{
    if ($value === null) {
        return false;
    }

    $value = trim(to_latin_digits($value));

    if (!use_jalali()) {
        return date_create_from_format($format, $value);
    }

    $persianMonths = array_flip(jalali_month_names(true));
    $latinMonths = array_flip(array_map('strtolower', jalali_month_names(false)));
    $regex = '';
    $fields = [];
    $length = strlen($format);

    for ($i = 0; $i < $length; $i++) {
        $char = $format[$i];

        if ($char === '\\') {
            $i++;
            $regex .= preg_quote($format[$i] ?? '', '/');
            continue;
        }

        switch ($char) {
            case 'd':
            case 'j':
                $regex .= '(\d{1,2})';
                $fields[] = 'day';
                break;
            case 'm':
            case 'n':
                $regex .= '(\d{1,2})';
                $fields[] = 'month';
                break;
            case 'F':
            case 'M':
                $regex .= '([^\s\/\.\-,]+)';
                $fields[] = 'month_name';
                break;
            case 'Y':
                $regex .= '(\d{4})';
                $fields[] = 'year';
                break;
            case 'y':
                $regex .= '(\d{2})';
                $fields[] = 'short_year';
                break;
            case 'H':
            case 'G':
            case 'h':
            case 'g':
                $regex .= '(\d{1,2})';
                $fields[] = 'hour';
                break;
            case 'i':
                $regex .= '(\d{1,2})';
                $fields[] = 'minute';
                break;
            case 's':
                $regex .= '(\d{1,2})';
                $fields[] = 'second';
                break;
            case 'a':
            case 'A':
                $regex .= '(am|pm|AM|PM|ق\.ظ|ب\.ظ)';
                $fields[] = 'meridiem';
                break;
            case 'D':
            case 'l':
                $regex .= '[^\s,،]+';
                break;
            case ' ':
                $regex .= '\s+';
                break;
            default:
                $regex .= preg_quote($char, '/');
        }
    }

    if (!preg_match('/^' . $regex . '$/u', $value, $matches)) {
        return false;
    }

    $parts = [];
    foreach ($fields as $index => $field) {
        $parts[$field] = $matches[$index + 1];
    }

    if (isset($parts['month_name'])) {
        $name = $parts['month_name'];
        $parts['month'] = $persianMonths[$name] ?? $latinMonths[strtolower($name)] ?? 0;
    }
    if (isset($parts['short_year'])) {
        $parts['year'] = 1400 + (int) $parts['short_year'];
    }

    $now = getdate();
    $currentJalali = gregorian_to_jalali($now['year'], $now['mon'], $now['mday']);
    $jy = (int) ($parts['year'] ?? $currentJalali[0]);
    $jm = (int) ($parts['month'] ?? $currentJalali[1]);
    $jd = (int) ($parts['day'] ?? $currentJalali[2]);

    if (!is_valid_jalali_date($jy, $jm, $jd)) {
        return false;
    }

    $hour = (int) ($parts['hour'] ?? $now['hours']);
    if (isset($parts['meridiem'])) {
        $pm = in_array($parts['meridiem'], ['pm', 'PM', 'ب.ظ'], true);
        $hour = $hour % 12 + ($pm ? 12 : 0);
    }
    $minute = (int) ($parts['minute'] ?? $now['minutes']);
    $second = (int) ($parts['second'] ?? $now['seconds']);

    if ($hour > 23 || $minute > 59 || $second > 59) {
        return false;
    }

    [$gy, $gm, $gd] = jalali_to_gregorian($jy, $jm, $jd);

    return (new DateTime())->setDate($gy, $gm, $gd)->setTime($hour, $minute, $second);
}

/**
 * Returns [start, end] Gregorian timestamps of the Jalali month or year that contains $timestamp.
 *
 * @return int[]
 */
function jalali_period_bounds(string $period, ?int $timestamp = null, int $yearOffset = 0, int $monthOffset = 0, int $fiscalStartMonth = 1): array
{
    $timestamp ??= time();
    [$gy, $gm, $gd] = array_map('intval', explode('-', date('Y-n-j', $timestamp)));
    [$jy, $jm] = gregorian_to_jalali($gy, $gm, $gd);

    if ($period === 'month') {
        $total = ($jy + $yearOffset) * 12 + ($jm - 1) + $monthOffset;
        $jy = intdiv($total, 12);
        $jm = $total % 12 + 1;
        $start = jalali_to_gregorian($jy, $jm, 1);
        $end = jalali_to_gregorian($jy, $jm, jalali_month_length($jy, $jm));
    } elseif ($period === 'fiscal') {
        $startYear = $jm >= $fiscalStartMonth ? $jy : $jy - 1;
        $startYear += $yearOffset;
        $start = jalali_to_gregorian($startYear, $fiscalStartMonth, 1);
        $endMonth = $fiscalStartMonth === 1 ? 12 : $fiscalStartMonth - 1;
        $endYear = $fiscalStartMonth === 1 ? $startYear : $startYear + 1;
        $end = jalali_to_gregorian($endYear, $endMonth, jalali_month_length($endYear, $endMonth));
    } else {
        $jy += $yearOffset;
        $start = jalali_to_gregorian($jy, 1, 1);
        $end = jalali_to_gregorian($jy, 12, jalali_month_length($jy, 12));
    }

    return [
        mktime(0, 0, 0, $start[1], $start[2], $start[0]),
        mktime(23, 59, 59, $end[1], $end[2], $end[0]),
    ];
}

/**
 * Replaces ISO dates (YYYY-MM-DD) inside a string produced by SQL with the
 * configured display format and calendar. Used for attribute date values that
 * MySQL formats, since MySQL cannot produce Jalali dates.
 */
function localize_sql_dates(?string $value): ?string
{
    if ($value === null || $value === '' || !use_jalali()) {
        return $value;
    }

    $format = config(OSPOS::class)->settings['dateformat'] ?? 'Y/m/d';

    return preg_replace_callback(
        '/\b(\d{4})-(\d{2})-(\d{2})\b/',
        static fn(array $m): string => jdate($format, mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1])),
        $value
    );
}

/**
 * Product name shown in the navigation bar, page titles and documents.
 * Set from Settings → Information; defaults to «ترازو».
 */
function app_brand(): string
{
    $brand = trim((string) (config(OSPOS::class)->settings['app_brand'] ?? ''));

    return $brand !== '' ? $brand : 'ترازو';
}

/**
 * Settings for public/js/jalali-calendar.js.
 */
function calendar_js_settings(): array
{
    $config = config(OSPOS::class)->settings;

    return [
        'calendar'   => calendar_setting(),
        'dateformat' => $config['dateformat'] ?? 'Y/m/d',
        'timeformat' => $config['timeformat'] ?? 'H:i:s',
        'persian'    => !in_array(current_language_code(), ['en', 'en-GB'], true),
        'firstDay'   => (int) lang('Datepicker.weekstart'),
        'labels'     => [
            'today'  => lang('Datepicker.today'),
            'apply'  => lang('Datepicker.apply'),
            'cancel' => lang('Datepicker.cancel'),
            'ok'     => lang('Common.submit'),
            'from'   => lang('Datepicker.from'),
            'to'     => lang('Datepicker.to'),
            'custom' => lang('Datepicker.custom'),
            'time'   => lang('Sales.sale_time'),
        ],
    ];
}

/**
 * Extra <head> tags for Persian: font, right-to-left styles and calendar settings.
 * Shared by the main layout and stand-alone pages such as receipts and barcodes.
 */
function persian_head_tags(bool $withScripts = true, bool $bootstrap3 = true): string
{
    $tags = '';
    $version = '?v=' . rawurlencode((string) config('App')->application_version);

    if (str_starts_with(current_language_code(), 'fa')) {
        $tags .= '<link rel="stylesheet" href="' . base_url('css/fonts-fa.css') . $version . '">' . "\n";
    }

    if (is_rtl() && $bootstrap3) {
        $tags .= '<link rel="stylesheet" href="' . base_url('resources/bootstrap-rtl/bootstrap-rtl.min.css') . $version . '">' . "\n";
        $tags .= '<link rel="stylesheet" href="' . base_url('css/rtl.css') . $version . '">' . "\n";
    }

    if ($withScripts) {
        $tags .= '<link rel="stylesheet" href="' . base_url('css/jalali-datepicker.css') . $version . '">' . "\n";
        $tags .= '<script>window.OSPOS_CALENDAR = ' . json_encode(calendar_js_settings(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>' . "\n";
        $tags .= '<script src="' . base_url('js/jalali-calendar.js') . $version . '"></script>' . "\n";
    }

    return $tags;
}

/**
 * CSS classes for the <html> element: language and digit style.
 */
function html_classes(): string
{
    $classes = ['lang-' . explode('-', current_language_code())[0]];

    if (use_persian_digits()) {
        $classes[] = 'fa-digits';
    }

    return implode(' ', $classes);
}

/**
 * Physical side where a line ends in the current text direction
 * ('right' for left-to-right languages, 'left' for Persian).
 * Used in inline styles of receipts and documents, which are also rendered
 * by PDF engines that do not understand logical CSS values such as "end".
 */
function align_end(): string
{
    return is_rtl() ? 'left' : 'right';
}

/**
 * Physical side where a line starts in the current text direction.
 */
function align_start(): string
{
    return is_rtl() ? 'right' : 'left';
}

/**
 * When a barcode scanner (which types like a keyboard) is used while the
 * operating system keyboard is set to Persian, letters in barcodes arrive as
 * Persian letters (e.g. "A1B2" → «ش1ذ2»). Returns the possible original codes for
 * the standard Persian layout (ISIRI 9147) and the legacy Windows Persian
 * layout. Returns [] when the text has no Persian characters.
 *
 * @return string[]
 */
function persian_keyboard_candidates(string $text): array
{
    if (!preg_match('/[\x{0600}-\x{06FF}\x{200C}]/u', $text)) {
        return [];
    }

    static $common = [
        'ض' => 'q', 'ص' => 'w', 'ث' => 'e', 'ق' => 'r', 'ف' => 't', 'غ' => 'y', 'ع' => 'u', 'ه' => 'i', 'خ' => 'o', 'ح' => 'p',
        'ج' => '[', 'چ' => ']', 'ش' => 'a', 'س' => 's', 'ی' => 'd', 'ب' => 'f', 'ل' => 'g', 'ا' => 'h', 'ت' => 'j', 'ن' => 'k',
        'م' => 'l', 'ک' => ';', 'گ' => "'", 'ظ' => 'z', 'ط' => 'x', 'ز' => 'c', 'ر' => 'v', 'ذ' => 'b', 'د' => 'n', 'و' => ',',
    ];
    // Standard layout: shifted keys give upper case letters
    static $standard = [
        'پ' => 'm', 'ْ' => 'Q', 'ٌ' => 'W', 'ٍ' => 'E', 'ً' => 'R', 'ُ' => 'T', 'ِ' => 'Y', 'َ' => 'U', 'ّ' => 'I',
        'ؤ' => 'A', 'ئ' => 'S', 'إ' => 'F', 'أ' => 'G', 'آ' => 'H', 'ة' => 'J', '»' => 'K', '«' => 'L',
        'ٓ' => 'X', 'ژ' => 'C', 'ٰ' => 'V', "\u{200C}" => 'B', 'ٔ' => 'N', 'ء' => 'M',
    ];
    // Legacy Windows "Persian" layout differences
    static $legacy = ['ئ' => 'm', 'پ' => '\\', 'ژ' => 'C'];

    $candidates = [
        strtr($text, $standard + $common),
        strtr($text, $legacy + $common),
    ];

    return array_values(array_unique(array_filter($candidates, static fn(string $c): bool => $c !== $text)));
}
