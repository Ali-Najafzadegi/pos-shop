<?php
/**
 * @var string $dbVersion
 * @var array $config
 */

use Config\OSPOS;

?>

<?php
$statusOk = static fn(string $key): string => '<span class="text-success">&#x2713; ' . lang("Config.$key") . '</span>';
$statusBad = static fn(string $key): string => '<span class="text-danger">&#x2717; ' . lang("Config.$key") . '</span>';
$permissions = static fn(string $path): string => '<span class="ltr-digits">' . substr(sprintf('%o', fileperms($path)), -4) . '</span>';

if (!function_exists('getBrowserNameAndVersion')) {
function getBrowserNameAndVersion(string $userAgent): string
{
    $browser = match (true) {
        strpos($userAgent, 'Opera')   !== false || strpos($userAgent, 'OPR/') !== false => 'Opera',
        strpos($userAgent, 'Edge')    !== false => 'Edge',
        strpos($userAgent, 'Chrome')  !== false => 'Chrome',
        strpos($userAgent, 'Safari')  !== false => 'Safari',
        strpos($userAgent, 'Firefox') !== false => 'Firefox',
        strpos($userAgent, 'MSIE')    !== false || strpos($userAgent, 'Trident/7') !== false => 'Internet Explorer',
        default                       => lang('Config.sysinfo_other_browser'),
    };

    $version = match ($browser) {
        'Opera'             => preg_match('/(Opera|OPR)\/([0-9.]+)/', $userAgent, $matches) ? $matches[2] : '',
        'Edge'              => preg_match('/Edge\/([0-9.]+)/', $userAgent, $matches) ? $matches[1] : '',
        'Chrome'            => preg_match('/Chrome\/([0-9.]+)/', $userAgent, $matches) ? $matches[1] : '',
        'Safari'            => preg_match('/Version\/([0-9.]+)/', $userAgent, $matches) ? $matches[1] : '',
        'Firefox'           => preg_match('/Firefox\/([0-9.]+)/', $userAgent, $matches) ? $matches[1] : '',
        'Internet Explorer' => preg_match('/(MSIE|rv:)([0-9.]+)/', $userAgent, $matches) ? $matches[2] : '',
        default             => '',
    };

    return $browser . ($version ? ' ' . $version : '');
}
}

$logs = WRITEPATH . 'logs/';
$uploads = FCPATH . 'uploads/';
$images = FCPATH . 'uploads/item_pics/';
$importCustomers = WRITEPATH . '/uploads/importCustomers.csv';
$directories = [
    'writable/logs'            => [$logs, true],
    'public/uploads'           => [$uploads, true],
    'public/uploads/item_pics' => [$images, false],
];
?>

<form id="config_wrapper" class="form-horizontal">
    <p><?= lang('Config.server_notice') ?></p>

    <div id="issuetemplate">
        <div class="form-group form-group-sm">
            <label class="control-label col-xs-3 col-sm-2"><?= lang('Config.sysinfo_general') ?></label>
            <div class="text-left col-xs-9 col-sm-10">
                <?= lang('Config.ospos_info') . ':' ?>
                <span class="ltr-digits"><?= esc(config('App')->application_version) ?> - <?= esc(substr(config(OSPOS::class)->commit_sha1, 0, 6)) ?></span><br>
                <?= lang('Config.sysinfo_language_code') ?>: <?= current_language_code() ?><br><br>
                <div id="timeerror"></div>
                <?= lang('Config.sysinfo_extensions') ?>:<br>
                <?php
                $extensions = ['GD' => 'gd', 'BC Math' => 'bcmath', 'intl' => 'intl', 'OpenSSL' => 'openssl', 'Multibyte String' => 'mbstring', 'cURL' => 'curl', 'JSON' => 'json', 'XML' => 'xml'];
                foreach ($extensions as $label => $extension) {
                    echo '&#187; ' . $label . ': ' . (extension_loaded($extension) ? $statusOk('sysinfo_enabled') : $statusBad('sysinfo_disabled')) . '<br>';
                }
                ?>
                <br>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <label class="control-label col-xs-3 col-sm-2"><?= lang('Config.sysinfo_user_setup') ?></label>
            <div class="text-left col-xs-9 col-sm-10">
                <?= lang('Config.sysinfo_browser') ?>: <?= esc(getBrowserNameAndVersion($_SERVER['HTTP_USER_AGENT'] ?? '')) ?><br>
                <?= lang('Config.sysinfo_server_software') ?>: <?= esc($_SERVER['SERVER_SOFTWARE'] ?? '') ?><br>
                <?= lang('Config.sysinfo_php_version') ?>: <?= PHP_VERSION ?><br>
                <?= lang('Config.sysinfo_db_version') ?>: <?= esc($dbVersion) ?><br>
                <?= lang('Config.sysinfo_server_port') ?>: <?= esc($_SERVER['SERVER_PORT'] ?? '') ?><br>
                <?= lang('Config.sysinfo_os') ?>: <?= php_uname('s') . ' ' . php_uname('r') ?><br><br>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <label class="control-label col-xs-3 col-sm-2"><?= lang('Config.sysinfo_permissions') ?></label>
            <div class="text-left col-xs-9 col-sm-10">
                <?php
                foreach ($directories as $name => [$path, $onlyWhenWritable]) {
                    echo '&#187; <code>[' . $name . ']</code> ' . $permissions($path) . ' · ';
                    echo is_writable($path) ? $statusOk('sysinfo_writable') : $statusBad('sysinfo_not_writable');
                    clearstatcache();
                    $wrongPermissions = substr(decoct(fileperms($path)), -4) != 750;
                    if ($onlyWhenWritable) {
                        $wrongPermissions = is_writable($path) && $wrongPermissions;
                    }
                    echo ' · ' . ($wrongPermissions ? $statusBad('sysinfo_vulnerable') : $statusOk('sysinfo_security_passed')) . '<br>';
                    clearstatcache();
                }

                echo '&#187; <code>[importCustomers.csv]</code> ' . $permissions($importCustomers) . ' · ';
                echo is_readable($importCustomers) ? $statusOk('sysinfo_readable') : $statusBad('sysinfo_not_readable');
                clearstatcache();
                $csvPermissions = substr(decoct(fileperms($importCustomers)), -4);
                echo ' · ' . (in_array($csvPermissions, ['640', '660'], false) ? $statusOk('sysinfo_security_passed') : $statusBad('sysinfo_vulnerable')) . '<br>';
                clearstatcache();

                $allSecure = substr(decoct(fileperms($logs)), -4) == 750
                    && substr(decoct(fileperms($uploads)), -4) == 750
                    && substr(decoct(fileperms($images)), -4) == 750
                    && in_array($csvPermissions, ['640', '660'], false);

                if (!$allSecure) {
                    echo '<br><span class="text-danger"><strong>' . lang('Config.security_issue') . '</strong><br>' . lang('Config.perm_risk') . '</span><br>';
                } else {
                    echo '<br><span class="text-success"><strong>' . lang('Config.no_risk') . '</strong></span><br>';
                }

                foreach ($directories as $name => [$path]) {
                    if (substr(decoct(fileperms($path)), -4) != 750) {
                        echo '<br><span class="text-danger">&#187; <code>[' . $name . ']</code> ' . lang('Config.is_writable') . '</span>';
                    }
                }

                if (!in_array($csvPermissions, ['640', '660'], false)) {
                    echo '<br><span class="text-danger">&#187; <code>[importCustomers.csv]</code> ' . lang('Config.is_readable') . '</span>';
                }
                ?>
            </div>
        </div>
    </div>

</form>

<div class="row">
    <div class="col-xs-12 text-center">
        <br>
        <a class="copy" role="button" data-clipboard-action="copy" data-clipboard-target="#issuetemplate"><?= lang('Config.system_info_copy') ?></a> | <a href="https://github.com/opensourcepos/opensourcepos/issues/new?template=bug+report.yml" target="_blank"> <?= lang('Config.report_an_issue') ?></a>
        <script type="text/javascript">
            const clipboard = new ClipboardJS('.copy');

            clipboard.on('success', function(e) {
                document.getSelection().removeAllRanges();
                $.notify({
                    message: '<?= esc(lang('Config.system_info_copy_success'), 'js') ?>'
                }, {
                    type: 'success'
                });
            });

            clipboard.on('error', function(e) {
                $.notify({
                    message: '<?= esc(lang('Config.system_info_copy_error'), 'js') ?>'
                }, {
                    type: 'danger'
                });
            });

            const userTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            const osTimezone = '<?= esc(!empty($config['timezone']) ? $config['timezone'] : date_default_timezone_get()) ?>';

            if (userTimezone !== osTimezone) {
                document.getElementById("timeerror").innerHTML = '<div><span class="text-danger"><?= lang('Config.timezone_error') ?></span><br><?= lang('Config.user_timezone') ?> <strong>' + userTimezone + '</strong><br><?= lang('Config.os_timezone') ?> <strong>' + osTimezone + '</strong></div><br>';
            }
        </script>
    </div>
</div>
