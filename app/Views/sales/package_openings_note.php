<?php
/**
 * Note on a receipt or invoice listing the sealed packages opened for this sale.
 *
 * @var array $package_openings
 */
if (!empty($package_openings)) { ?>
    <div class="package-openings-note" style="margin-top: 6px; font-size: 90%;">
        <strong><?= lang('Sales.packages_opened') ?></strong>
        <?php foreach ($package_openings as $opening) { ?>
            <div><?= esc(lang('Sales.package_opened_line', [
                'count'   => format_unit_quantity($opening['quantity'], UNIT_COUNT),
                'package' => $opening['package_name'],
                'item'    => $opening['item_name'],
            ])) ?></div>
        <?php } ?>
    </div>
<?php }
