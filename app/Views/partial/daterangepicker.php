<?php
/**
 * @var array $config
 */

if (use_jalali()) {
    $withTime = !empty($config['date_or_time_format']);
    $isoFormat = $withTime ? 'Y-m-d H:i:s' : 'Y-m-d';
    $momentFormat = $withTime ? 'YYYY-MM-DD HH:mm:ss' : 'YYYY-MM-DD';
    $todayStart = mktime(0, 0, 0);
    $todayEnd = mktime(23, 59, 59);
    $fiscalStartMonth = max(1, min(12, (int) ($config['financial_year'] ?? 1)));

    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y'), (int) date('n'), (int) date('j'));
    $lastYearDay = min($jd, jalali_month_length($jy - 1, $jm));
    $todayLastYear = jalali_to_gregorian($jy - 1, $jm, $lastYearDay);
    $todayLastYearTs = mktime(0, 0, 0, $todayLastYear[1], $todayLastYear[2], $todayLastYear[0]);

    [$monthStart] = jalali_period_bounds('month');
    [$lastMonthStart, $lastMonthEnd] = jalali_period_bounds('month', null, 0, -1);
    [$sameMonthLastYearStart, $sameMonthLastYearEnd] = jalali_period_bounds('month', null, -1);
    [$yearStart] = jalali_period_bounds('year');
    [$lastYearStart, $lastYearEnd] = jalali_period_bounds('year', null, -1);
    [$fiscalStart] = jalali_period_bounds('fiscal', null, 0, 0, $fiscalStartMonth);
    [$lastFiscalStart, $lastFiscalEnd] = jalali_period_bounds('fiscal', null, -1, 0, $fiscalStartMonth);

    $ranges = [
        [lang('Datepicker.today'), $todayStart, $todayEnd],
        [lang('Datepicker.yesterday'), strtotime('-1 day', $todayStart), $todayStart - 1],
        [lang('Datepicker.last_7'), strtotime('-6 days', $todayStart), $todayEnd],
        [lang('Datepicker.last_30'), strtotime('-29 days', $todayStart), $todayEnd],
        [lang('Datepicker.this_month'), $monthStart, $todayEnd],
        [lang('Datepicker.last_month'), $lastMonthStart, $lastMonthEnd],
        [lang('Datepicker.this_year'), $yearStart, $todayEnd],
        [lang('Datepicker.last_year'), $lastYearStart, $lastYearEnd],
        [lang('Datepicker.this_financial_year'), $fiscalStart, $todayEnd],
        [lang('Datepicker.last_financial_year'), $lastFiscalStart, $lastFiscalEnd],
        [lang('Datepicker.today_last_year'), $todayLastYearTs, $todayLastYearTs + 86399],
        [lang('Datepicker.same_month_to_same_day_last_year'), $sameMonthLastYearStart, $todayLastYearTs + 86399],
        [lang('Datepicker.same_month_last_year'), $sameMonthLastYearStart, $sameMonthLastYearEnd],
        [lang('Datepicker.all_time'), mktime(0, 0, 0, 1, 1, 2010), $todayEnd],
    ];

    $rangeOptions = array_map(static fn(array $range): array => [
        'label' => $range[0],
        'start' => date('Y-m-d H:i:s', $range[1]),
        'end'   => date('Y-m-d H:i:s', $range[2]),
    ], $ranges);
?>
    $('#daterangepicker').css("width", "<?= $withTime ? 330 : 200 ?>");
    let start_date = "<?= date($isoFormat, $todayStart) ?>";
    let end_date = "<?= date($isoFormat, $todayEnd) ?>";

    $('#daterangepicker').jalaliRangePicker({
        withTime: <?= $withTime ? 'true' : 'false' ?>,
        ranges: <?= json_encode($rangeOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        startDate: "<?= date('Y-m-d H:i:s', $todayStart) ?>",
        endDate: "<?= date('Y-m-d H:i:s', $todayEnd) ?>",
        minDate: "2010-01-01 00:00:00",
        maxDate: "<?= date('Y-m-d H:i:s', $todayEnd) ?>"
    }, function(start, end, label) {
        start_date = start.format('<?= $momentFormat ?>');
        end_date = end.format('<?= $momentFormat ?>');
    });
    $('#daterangepicker').on('apply.daterangepicker', function(ev, picker) {
        start_date = picker.startDate.format('<?= $momentFormat ?>');
        end_date = picker.endDate.format('<?= $momentFormat ?>');
    });
<?php
    return;
}
?>

<?php if (empty($config['date_or_time_format'])) { ?>
    $('#daterangepicker').css("width", "180");
    let start_date = "<?= date('Y-m-d') ?>";
    let end_date = "<?= date('Y-m-d') ?>";

    $('#daterangepicker').daterangepicker({
    "ranges": {
    "<?= lang('Datepicker.today') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.today_last_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y") - 1)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y") - 1) - 1) ?>"
    ],
    "<?= lang('Datepicker.yesterday') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") - 1, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.last_7') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") - 6, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.last_30') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") - 29, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.this_month') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m") + 1, 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.same_month_to_same_day_last_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y") - 1) - 1) ?>"
    ],
    "<?= lang('Datepicker.same_month_last_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m") + 1, 1, date("Y") - 1) - 1) ?>"
    ],
    "<?= lang('Datepicker.last_month') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m") - 1, 1, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.this_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, 1, 1, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y") + 1) - 1) ?>"
    ],
    "<?= lang('Datepicker.last_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, 1, 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, 1, 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.this_financial_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, $config['financial_year'], 1, date("Y"))) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), 1, date("Y") + 1) - 1) ?>"
    ],
    "<?= lang('Datepicker.last_financial_year') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, $config['financial_year'], 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, $config['financial_year'], 1, date("Y")) - 1) ?>"
    ],
    "<?= lang('Datepicker.all_time') ?>": [
    "<?= date($config['dateformat'], mktime(0, 0, 0, 1, 1, 2010)) ?>",
    "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>"
    ],
    },
    "locale": {
    "format": '<?= dateformat_momentjs($config['dateformat']) ?>',
    "separator": " - ",
    "applyLabel": "<?= lang('Datepicker.apply') ?>",
    "cancelLabel": "<?= lang('Datepicker.cancel') ?>",
    "fromLabel": "<?= lang('Datepicker.from') ?>",
    "toLabel": "<?= lang('Datepicker.to') ?>",
    "customRangeLabel": "<?= lang('Datepicker.custom') ?>",
    "daysOfWeek": [
    "<?= lang('Calendar.su') ?>",
    "<?= lang('Calendar.mo') ?>",
    "<?= lang('Calendar.tu') ?>",
    "<?= lang('Calendar.we') ?>",
    "<?= lang('Calendar.th') ?>",
    "<?= lang('Calendar.fr') ?>",
    "<?= lang('Calendar.sa') ?>"
    ],
    "monthNames": [
    "<?= lang('Calendar.january') ?>",
    "<?= lang('Calendar.february') ?>",
    "<?= lang('Calendar.march') ?>",
    "<?= lang('Calendar.april') ?>",
    "<?= lang('Calendar.mayl') ?>",
    "<?= lang('Calendar.june') ?>",
    "<?= lang('Calendar.july') ?>",
    "<?= lang('Calendar.august') ?>",
    "<?= lang('Calendar.september') ?>",
    "<?= lang('Calendar.october') ?>",
    "<?= lang('Calendar.november') ?>",
    "<?= lang('Calendar.december') ?>"
    ],
    "firstDay": <?= lang('Datepicker.weekstart') ?>
    },
    "alwaysShowCalendars": true,
    "startDate": "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>",
    "endDate": "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>",
    "minDate": "<?= date($config['dateformat'], mktime(0, 0, 0, 01, 01, 2010)) ?>",
    "maxDate": "<?= date($config['dateformat'], mktime(0, 0, 0, date("m"), date("d") + 1, date("Y")) - 1) ?>"
    }, function(start, end, label) {
    start_date = start.format('YYYY-MM-DD');
    end_date = end.format('YYYY-MM-DD');
    });
    $('#daterangepicker').on('apply.daterangepicker', function(ev, picker) {
    start_date = picker.startDate.format('YYYY-MM-DD');
    end_date = picker.endDate.format('YYYY-MM-DD');
    });
<?php } else { ?>
    $('#daterangepicker').css("width", "305");
    let start_date = "<?= date('Y-m-d H:i:s', mktime(0, 0, 0, date("m"), date("d"), date("Y"))) ?>";
    let end_date = "<?= date('Y-m-d H:i:s', mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>";
    $('#daterangepicker').daterangepicker({
    "ranges": {
    "<?= lang('Datepicker.today') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['dateformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.today_last_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y") - 1)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y") - 1)) ?>"
    ],
    "<?= lang('Datepicker.yesterday') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), date("d") - 1, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d") - 1, date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.last_7') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), date("d") - 6, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.last_30') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), date("d") - 29, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.this_month') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), 1, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.same_month_to_same_day_last_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y") - 1)) ?>"
    ],
    "<?= lang('Datepicker.same_month_last_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m") + 1, 0, date("Y") - 1)) ?>"
    ],
    "<?= lang('Datepicker.last_month') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m") - 1, 1, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), 0, date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.this_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, 1, 1, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m") + 1, 0, date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.last_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, 1, 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, 12, 31, date("Y") - 1)) ?>"
    ],
    "<?= lang('Datepicker.this_financial_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, $config['financial_year'], 1, date("Y"))) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m") + 1, 0, date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.last_financial_year') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, $config['financial_year'], 1, date("Y") - 1)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, $config['financial_year'], 0, date("Y"))) ?>"
    ],
    "<?= lang('Datepicker.all_time') ?>": [
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, 1, 1, 2010)) ?>",
    "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    ],
    },
    "locale": {
    "format": '<?= dateformat_momentjs($config['dateformat'] . ' ' . $config['timeformat']) ?>',
    "separator": " - ",
    "applyLabel": "<?= lang('Datepicker.apply') ?>",
    "cancelLabel": "<?= lang('Datepicker.cancel') ?>",
    "fromLabel": "<?= lang('Datepicker.from') ?>",
    "toLabel": "<?= lang('Datepicker.to') ?>",
    "customRangeLabel": "<?= lang('Datepicker.custom') ?>",
    "daysOfWeek": [
    "<?= lang('Calendar.su') ?>",
    "<?= lang('Calendar.mo') ?>",
    "<?= lang('Calendar.tu') ?>",
    "<?= lang('Calendar.we') ?>",
    "<?= lang('Calendar.th') ?>",
    "<?= lang('Calendar.fr') ?>",
    "<?= lang('Calendar.sa') ?>"
    ],
    "monthNames": [
    "<?= lang('Calendar.january') ?>",
    "<?= lang('Calendar.february') ?>",
    "<?= lang('Calendar.march') ?>",
    "<?= lang('Calendar.april') ?>",
    "<?= lang('Calendar.mayl') ?>",
    "<?= lang('Calendar.june') ?>",
    "<?= lang('Calendar.july') ?>",
    "<?= lang('Calendar.august') ?>",
    "<?= lang('Calendar.september') ?>",
    "<?= lang('Calendar.october') ?>",
    "<?= lang('Calendar.november') ?>",
    "<?= lang('Calendar.december') ?>"
    ],
    "firstDay": <?= lang('Datepicker.weekstart') ?>
    },
    "timePicker": true,
    "timePickerSeconds": true,
    "alwaysShowCalendars": true,
    "startDate": "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, date("m"), date("d"), date("Y"))) ?>",
    "endDate": "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>",
    "minDate": "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(0, 0, 0, 01, 01, 2010)) ?>",
    "maxDate": "<?= date($config['dateformat'] . ' ' . $config['timeformat'], mktime(23, 59, 59, date("m"), date("d"), date("Y"))) ?>"
    }, function(start, end, label) {
    start_date = start.format('YYYY-MM-DD HH:mm:ss');
    end_date = end.format('YYYY-MM-DD HH:mm:ss');
    });
    $('#daterangepicker').on('apply.daterangepicker', function(ev, picker) {
    start_date = picker.startDate.format('YYYY-MM-DD HH:mm:ss');
    end_date = picker.endDate.format('YYYY-MM-DD HH:mm:ss');
    });
<?php } ?>
