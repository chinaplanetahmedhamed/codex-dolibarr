<?php
define('CSRFCHECK_WITH_TOKEN', 1);
if (!isset($_SERVER['QUERY_STRING'])) $_SERVER['QUERY_STRING'] = '';

require_once __DIR__.'/lib/main.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || empty($user->id)) {
    accessforbidden();
}

$targetLang = GETPOST('lang', 'alpha');
if (!in_array($targetLang, array('en_US', 'ar_SA'), true)) {
    $targetLang = 'en_US';
}

// Persist in Dolibarr native user preference + active session.
if (function_exists('dol_set_user_param')) {
    dol_set_user_param($db, $conf, $user, array('MAIN_LANG_DEFAULT' => $targetLang));
}
if (!is_object($user->conf)) {
    $user->conf = new stdClass();
}
$user->conf->MAIN_LANG_DEFAULT = $targetLang;
$_SESSION['lang'] = $targetLang;

// Safe relative-only redirect back to the current portal page.
$returnUrl = (string) GETPOST('return_url', 'none');
$fallback = dol_buildpath('/chinaplanetcustomercenter/board.php', 1);
$redirect = $fallback;
if ($returnUrl !== '' && strpos($returnUrl, '/') === 0 && strpos($returnUrl, '//') !== 0 && strpos($returnUrl, "\r") === false && strpos($returnUrl, "\n") === false) {
    $parsedPath = (string) parse_url($returnUrl, PHP_URL_PATH);
    if ($parsedPath !== '' && strpos($parsedPath, '/custom/') !== false) {
        $redirect = $returnUrl;
    }
}

header('Location: '.$redirect);
exit;
