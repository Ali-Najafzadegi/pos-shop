<?php

/**
 * Base units, sealed packages and the arithmetic of opening packages into loose stock.
 * Quantities of weight items are kilograms and of volume items litres, with three
 * decimals (grams / millilitres).
 */

function base_unit_options(): array
{
    return [
        UNIT_COUNT  => lang('Items.unit_count'),
        UNIT_WEIGHT => lang('Items.unit_weight'),
        UNIT_VOLUME => lang('Items.unit_volume'),
    ];
}

function normalize_base_unit(int|string|null $baseUnit): int
{
    $baseUnit = (int) $baseUnit;

    return in_array($baseUnit, [UNIT_COUNT, UNIT_WEIGHT, UNIT_VOLUME], true) ? $baseUnit : UNIT_COUNT;
}

/**
 * Short unit name shown next to quantities: «کیلوگرم», «لیتر», «عدد».
 */
function unit_label(int|string|null $baseUnit): string
{
    return match (normalize_base_unit($baseUnit)) {
        UNIT_WEIGHT => lang('Items.unit_kg'),
        UNIT_VOLUME => lang('Items.unit_litre'),
        default     => lang('Items.unit_piece'),
    };
}

function package_kind_options(): array
{
    return [
        PACKAGE_KIND_PACK   => lang('Items.package_kind_pack'),
        PACKAGE_KIND_CARTON => lang('Items.package_kind_carton'),
    ];
}

function unit_decimals(int|string|null $baseUnit): int
{
    return normalize_base_unit($baseUnit) === UNIT_COUNT ? 0 : 3;
}

/**
 * Quantity in the unit's own precision, without trailing zeros (0.4, 12, 1.25).
 */
function format_unit_quantity(float|int|string|null $quantity, int|string|null $baseUnit): string
{
    return to_decimals((string) (float) $quantity, null, NumberFormatter::DECIMAL, 0, unit_decimals($baseUnit));
}

function format_unit_quantity_with_label(float|int|string|null $quantity, int|string|null $baseUnit): string
{
    return format_unit_quantity($quantity, $baseUnit) . ' ' . unit_label($baseUnit);
}

/**
 * Whether a quantity is valid for the unit: counts must be whole numbers.
 */
function is_valid_unit_quantity(float|int|string $quantity, int|string|null $baseUnit): bool
{
    $quantity = (float) $quantity;

    if (normalize_base_unit($baseUnit) === UNIT_COUNT) {
        return abs($quantity - round($quantity)) < 0.0005;
    }

    return abs($quantity * 1000 - round($quantity * 1000)) < 0.0005;
}

/**
 * Total sellable amount in base units: loose stock plus the content of sealed packages.
 *
 * @param array<int, array> $packages package_id => package (content_qty)
 * @param array<int, float> $sealed   package_id => sealed count
 */
function sellable_quantity(float $open, array $packages, array $sealed): float
{
    $total = $open;

    foreach ($packages as $packageId => $package) {
        $total += (float) ($sealed[$packageId] ?? 0) * (float) $package['content_qty'];
    }

    return round($total, 3);
}

/**
 * Works out whether loose stock covers the bulk quantity being sold and keeps only
 * the chosen openings that are still needed (a package is always opened whole, so a
 * quantity that went down can make an opening unnecessary).
 *
 * @param array<int, array> $packages  package_id => package (content_qty)
 * @param array<int, float> $available package_id => sealed packages that can still be opened
 * @param array<int, float> $chosen    package_id => packages the seller chose to open
 *
 * @return array{shortage: float, chosen: array<int, float>, can_open: bool}
 *               shortage: base units still missing after the chosen openings (0 if covered)
 */
function resolve_package_openings(float $needed, float $open, array $packages, array $available, array $chosen): array
{
    $chosen = array_filter(
        array_map('floatval', array_intersect_key($chosen, $packages)),
        static fn (float $count): bool => $count > 0
    );

    foreach ($chosen as $packageId => $count) {
        $chosen[$packageId] = min($count, max(0.0, (float) ($available[$packageId] ?? 0)));
    }
    $chosen = array_filter($chosen, static fn (float $count): bool => $count > 0);

    $covered = static function (array $openings) use ($needed, $open, $packages): float {
        $amount = $open;
        foreach ($openings as $packageId => $count) {
            $amount += $count * (float) $packages[$packageId]['content_qty'];
        }

        return round($needed - $amount, 3);
    };

    // Drop openings that are no longer needed, largest packages first.
    uksort($chosen, static fn (int $a, int $b): int => (float) $packages[$b]['content_qty'] <=> (float) $packages[$a]['content_qty']);
    foreach (array_keys($chosen) as $packageId) {
        while ($chosen[$packageId] > 0) {
            $trial = $chosen;
            $trial[$packageId]--;

            if ($covered($trial) > 0) {
                break;
            }
            $chosen = $trial;
        }
    }
    $chosen = array_filter($chosen, static fn (float $count): bool => $count > 0);

    $shortage = max(0.0, $covered($chosen));
    $canOpen = false;

    foreach ($available as $packageId => $count) {
        if (isset($packages[$packageId]) && $count - ($chosen[$packageId] ?? 0) > 0) {
            $canOpen = true;
            break;
        }
    }

    ksort($chosen);

    return ['shortage' => $shortage, 'chosen' => $chosen, 'can_open' => $canOpen];
}

/**
 * Proposal shown to the seller: the smallest single package that covers the
 * shortage, otherwise the largest packages first and then the smallest that covers
 * the rest. The seller confirms or changes it.
 *
 * @param array<int, array> $packages  package_id => package (content_qty)
 * @param array<int, float> $available package_id => sealed packages that can be opened
 * @return array<int, int> package_id => count
 */
function suggest_package_openings(float $shortage, array $packages, array $available): array
{
    $candidates = [];
    foreach ($packages as $packageId => $package) {
        $count = (int) floor((float) ($available[$packageId] ?? 0));
        if ($count > 0 && (float) $package['content_qty'] > 0) {
            $candidates[$packageId] = ['content' => (float) $package['content_qty'], 'count' => $count];
        }
    }

    if ($shortage <= 0 || empty($candidates)) {
        return [];
    }

    uasort($candidates, static fn (array $a, array $b): int => $a['content'] <=> $b['content']);

    foreach ($candidates as $packageId => $candidate) {
        if ($candidate['content'] >= $shortage) {
            return [$packageId => 1];
        }
    }

    $suggestion = [];
    $remaining = $shortage;

    foreach (array_reverse($candidates, true) as $packageId => $candidate) {
        while ($remaining > 0 && $candidates[$packageId]['count'] > 0) {
            $fitting = null;
            foreach ($candidates as $smallId => $small) {
                if ($small['count'] > 0 && $small['content'] >= $remaining) {
                    $fitting = $smallId;
                    break;
                }
            }

            $use = $fitting ?? $packageId;
            $suggestion[$use] = ($suggestion[$use] ?? 0) + 1;
            $candidates[$use]['count']--;
            $remaining = round($remaining - $candidates[$use]['content'], 3);
        }
    }

    ksort($suggestion);

    return $suggestion;
}

/**
 * Settings of the scale connected to the till (read in the browser over Web Serial).
 */
function scale_js_settings(array $config): array
{
    $unit = ($config['scale_unit'] ?? 'kg') === 'g' ? 'g' : 'kg';

    return [
        'enabled'  => (string) ($config['scale_enabled'] ?? '0') === '1',
        'baudRate' => max(300, min(115200, (int) ($config['scale_baud_rate'] ?? 9600))),
        'pattern'  => (string) ($config['scale_pattern'] ?? ''),
        'unit'     => $unit,
        'messages' => [
            'unsupported' => lang('Sales.scale_unsupported'),
            'no_reading'  => lang('Sales.scale_no_reading'),
            'failed'      => lang('Sales.scale_failed'),
        ],
    ];
}

/**
 * Quantity of a sale or receiving line with its unit: «۰٫۴ کیلوگرم», «۲ بسته», «۳».
 */
function line_quantity_label(array $line): string
{
    if (!empty($line['package_id'])) {
        return format_unit_quantity($line['quantity'], UNIT_COUNT) . ' ' . lang('Sales.package_unit');
    }

    $baseUnit = normalize_base_unit($line['base_unit'] ?? UNIT_COUNT);

    return $baseUnit === UNIT_COUNT
        ? format_unit_quantity($line['quantity'], UNIT_COUNT)
        : format_unit_quantity_with_label($line['quantity'], $baseUnit);
}

/**
 * Stock column of the items table: the sellable total, followed by the loose stock and
 * the sealed packages when the item has package sizes.
 */
function item_stock_summary(object $item): string
{
    $baseUnit = normalize_base_unit($item->base_unit ?? UNIT_COUNT);
    $open = (float) ($item->quantity ?? 0);
    $sealed = $item->sealed_packages ?? [];

    if (empty($sealed)) {
        return format_unit_quantity($open, $baseUnit) . ($baseUnit === UNIT_COUNT ? '' : ' ' . unit_label($baseUnit));
    }

    $total = $open;
    $parts = [lang('Items.stock_loose', ['quantity' => format_unit_quantity($open, $baseUnit)])];

    foreach ($sealed as $package) {
        $total += $package['count'] * $package['content_qty'];
        $parts[] = lang('Items.stock_sealed', ['count' => format_unit_quantity($package['count'], UNIT_COUNT), 'package' => $package['name']]);
    }

    return format_unit_quantity_with_label($total, $baseUnit) . ' (' . implode(is_rtl() ? '، ' : ', ', $parts) . ')';
}
