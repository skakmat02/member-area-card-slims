<?php
// check if member already logged in
$is_member_login = utility::isMemberLogin();

if ($is_member_login == false) {
    header('Location: ?p=member');
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$member_q = $dbs->query('SELECT m.member_name, m.member_id, m.member_image, m.member_address, m.member_email, m.inst_name, m.postal_code, m.pin, m.member_phone, m.expire_date, m.register_date, mt.member_type_name FROM member AS m
        LEFT JOIN mst_member_type AS mt ON m.member_type_id=mt.member_type_id
        WHERE m.member_id = \'' . $dbs->escape_string($_SESSION['mid']) . '\'');

$member_datas = [];
$member_data = $member_q ? $member_q->fetch_assoc() : null;
if (!$member_data) {
    http_response_code(404);
    exit('Data anggota tidak ditemukan.');
}
$member_datas[] = $member_data;

// include printed settings configuration file
include SB.'admin'.DS.'admin_template'.DS.'printed_settings.inc.php';

// Load overrides from the active admin theme, as done by SLiMS 9.5.1.
$custom_settings = SB.'admin'.DS.$sysconf['admin_template']['dir'].DS.$sysconf['template']['theme'].DS.'printed_settings.inc.php';
if (file_exists($custom_settings)) {
    include $custom_settings;
}

// load print settings from database to override value from printed_settings file
loadPrintSettings($dbs, 'membercard');

// SLiMS 9.5.1 also exposes the active admin selection under this key.
// Prefer it so OPAC printing uses the same theme shown as active in admin.
$active_admin_settings = $sysconf['membercard_print_settings'] ?? [];
if (is_array($active_admin_settings) && $active_admin_settings) {
    $sysconf['print']['membercard'] = array_replace(
        $sysconf['print']['membercard'],
        $active_admin_settings
    );
}

// Allow the selected member-card theme/plugin to prepare its print data.
\SLiMS\Plugins::getInstance()->execute('membercard_theme_print', [$member_datas]);

$card_conf = $sysconf['print']['membercard'];
$requested_template = basename((string) ($card_conf['template'] ?? ''));
$card_template = $requested_template;
$membercard_root = UPLOAD.'membercard'.DS;

// Resolve the selected directory case-insensitively without silently changing themes.
if (is_dir($membercard_root) && !is_dir($membercard_root.$card_template)) {
    foreach (scandir($membercard_root) as $available_template) {
        if (strcasecmp($available_template, $card_template) === 0 && is_dir($membercard_root.$available_template)) {
            $card_template = $available_template;
            break;
        }
    }
}
$membercard_root_real = realpath($membercard_root);
$card_template_file = realpath($membercard_root.$card_template.DS.'membercard.php');
$valid_template_path = $membercard_root_real !== false
    && $card_template_file !== false
    && strpos($card_template_file, $membercard_root_real.DIRECTORY_SEPARATOR) === 0;
if (!$valid_template_path || !is_file($card_template_file)) {
    http_response_code(500);
    exit('Template kartu anggota "'.htmlspecialchars($requested_template, ENT_QUOTES, 'UTF-8').'" tidak ditemukan atau tidak memiliki membercard.php. Silakan aktifkan kembali desain kartu melalui menu konfigurasi kartu anggota.');
}
$card_conf['template'] = $card_template;

// chunk cards array
$items_per_row = max(1, (int) ($card_conf['items_per_row'] ?? 1));
$chunked_card_arrays = array_chunk($member_datas, $items_per_row);

// create html ouput
ob_start();
$card_path = SWB.FLS.DS.'membercard'.DS.$card_template.DS;
$card_logo = $card_path.IMG.DS.($card_conf['logo'] ?? 'logo.png');
$card_stamp = $card_path.IMG.DS.($card_conf['stamp_file'] ?? 'stamp.png');
$card_signature = $card_path.IMG.DS.($card_conf['signature_file'] ?? 'signature.png');

require $card_template_file;
exit(ob_get_clean());
