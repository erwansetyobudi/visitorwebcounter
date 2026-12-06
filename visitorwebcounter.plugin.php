<?php
/**
 * Plugin Name: VisitorWebCounter
 * Plugin URI: https://github.com/drajathasan/visitorWebCounter/
 * Description: Pencatat kunjungan OPAC & statistik grafik pengunjung berdasarkan negara, perangkat, dan aktivitas tanpa CDN eksternal
 * Version: 1.2.0
 * Author: Drajat Hasan (Enhanced by Erwan Setyo Budi)
 * Author URI: https://github.com/drajathasan/
 */

// local vendor & helper
require_once __DIR__ . DS . 'vendor' . DS . 'autoload.php';
require_once __DIR__ . DS . 'helper.php';

// Load dependencies
use SLiMS\DB;
use WhichBrowser\Parser as BrowserParser;

// get plugin instance
$plugin = \SLiMS\Plugins::getInstance();

// registering menus
// registering menus
$plugin->registerMenu('reporting', 'Visitor Web Counter', __DIR__ . '/index.php');
$plugin->registerMenu('reporting', 'Visitor Web Counter Statistik', __DIR__ . '/visitorwebstatistik.php');
$plugin->registerMenu('opac', 'visitorcounterrest', __DIR__ . '/visitorcounterrest.php');
$plugin->registerMenu('opac', 'visitorwebcounter', __DIR__ . '/opac_statistik.php');

// Hook OPAC
$plugin->register('before_content_load', function () {
    if (!isset($_SESSION['webVisitor'])) {
        $_SESSION['webVisitor'] = utility::createRandomString(5);
    }

    // Browser & device detector
    $headers = function_exists('getallheaders') ? getallheaders() : $_SERVER;
    $Detector = new BrowserParser($headers, ['detectBots' => true]);

    // SLiMS Version
    $Version = str_replace(['v', '.'], '', SENAYAN_VERSION_TAG);

    if (!empty($Detector->browser->toString()) && $Version >= '940') {
        $DB = DB::getInstance();

        $clientIp = vwc_get_client_ip();
        $geo      = vwc_resolve_country($clientIp);
        $browser  = $Detector->browser->getName() ?: $Detector->browser->toString();
        $os       = $Detector->os->getName() ?: $Detector->os->toString();
        $devType  = ucfirst($Detector->device->type ?: 'desktop');

        $StoreData = [
            'uniqueuserid' => $_SESSION['webVisitor'],
            'ip_address'   => $clientIp,
            'country_code' => $geo['code'],
            'country_name' => $geo['name'],
            'browser'      => substr((string)$browser, 0, 80),
            'os'           => substr((string)$os, 0, 80),
            'device_type'  => substr((string)$devType, 0, 40),
            'activity'     => 'opac',
            'input'        => null,
            'querystring'  => null,
            'inputdate'    => date('Y-m-d H:i:s'),
        ];

        switch (true) {
            case (isset($_GET['search'])):
                if (isset($_GET['keywords'])) {
                    if (empty($_GET['keywords'])) {
                        return;
                    }
                    $StoreData['activity'] = 'search';
                    $StoreData['input'] = urldecode($_GET['keywords']);
                } elseif (isset($_GET['title'])) {
                    $StoreData['activity'] = 'advance';
                }
                break;

            case (isset($_GET['p']) && !empty($_GET['p'])):
                $StoreData['activity'] = 'page';
                $StoreData['input'] = trim($_GET['p']);

                if (strpos($StoreData['input'], 'api') !== false || $StoreData['input'] === 'visitorcounterrest') {
                    return;
                }

                if (isset($_GET['keywords']) && !empty($_GET['keywords'])) {
                    $StoreData['input'] = trim($_GET['p']) . '+' . trim(urldecode($_GET['keywords']));
                }
                break;
        }

        // encode get as query string in json
        $StoreData['querystring'] = count($_GET) ? json_encode(array_slice($_GET, 1)) : null;

        try {
            $StoreState = $DB->prepare(
                'INSERT INTO `vistor_log` SET 
                    uniqueuserid = :uniqueuserid,
                    ip_address = :ip_address,
                    country_code = :country_code,
                    country_name = :country_name,
                    browser = :browser,
                    os = :os,
                    device_type = :device_type,
                    activity = :activity,
                    input = :input,
                    querystring = :querystring,
                    inputdate = :inputdate'
            );
            $StoreState->execute($StoreData);
        } catch (\Throwable $e) {
            // Fallback jika migrasi kolom baru belum dijalankan
            $FallbackState = $DB->prepare(
                'INSERT INTO `vistor_log` SET 
                    uniqueuserid = :uniqueuserid,
                    activity = :activity,
                    input = :input,
                    querystring = :querystring,
                    inputdate = :inputdate'
            );
            $FallbackState->execute([
                'uniqueuserid' => $StoreData['uniqueuserid'],
                'activity'     => $StoreData['activity'],
                'input'        => $StoreData['input'],
                'querystring'  => $StoreData['querystring'],
                'inputdate'    => $StoreData['inputdate'],
            ]);
        }
    }
});