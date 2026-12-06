<?php
use SLiMS\Cache;

if (!function_exists('vwc_get_client_ip')) {
    function vwc_get_client_ip(): string
    {
        if (function_exists('ip')) {
            $detected = (string)ip()->get();
            if (!empty($detected)) {
                return $detected;
            }
        }

        $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
        foreach ($headers as $key) {
            if (!empty($_SERVER[$key])) {
                $ips = explode(',', $_SERVER[$key]);
                $candidate = trim($ips[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return '127.0.0.1';
    }
}

if (!function_exists('vwc_country_name')) {
    function vwc_country_name(string $code, ?string $fallbackName = null): string
    {
        $code = strtoupper(trim($code));
        if ($code === 'LOCAL') return 'Jaringan Lokal / Intranet';
        if ($code === '' || $code === 'UN' || $code === 'XX') return 'Tidak Diketahui';

        if (class_exists('Locale')) {
            $localeName = \Locale::getDisplayRegion('-' . $code, 'id');
            if (!empty($localeName) && strtoupper($localeName) !== $code) {
                return $localeName;
            }
        }

        $countries = [
            'ID' => 'Indonesia', 'MY' => 'Malaysia', 'SG' => 'Singapura',
            'BN' => 'Brunei Darussalam', 'TH' => 'Thailand', 'PH' => 'Filipina',
            'VN' => 'Vietnam', 'JP' => 'Jepang', 'KR' => 'Korea Selatan',
            'CN' => 'Tiongkok', 'TW' => 'Taiwan', 'HK' => 'Hong Kong',
            'IN' => 'India', 'AU' => 'Australia', 'NZ' => 'Selandia Baru',
            'US' => 'Amerika Serikat', 'CA' => 'Kanada', 'GB' => 'Inggris',
            'DE' => 'Jerman', 'FR' => 'Prancis', 'NL' => 'Belanda',
            'IT' => 'Italia', 'ES' => 'Spanyol', 'RU' => 'Rusia',
            'SA' => 'Arab Saudi', 'AE' => 'Uni Emirat Arab', 'TR' => 'Turki',
            'BR' => 'Brasil', 'SE' => 'Swedia', 'CH' => 'Swiss',
            'PL' => 'Polandia', 'UA' => 'Ukraina', 'ZA' => 'Afrika Selatan',
            'EG' => 'Mesir', 'NG' => 'Nigeria', 'MA' => 'Maroko'
        ];

        return $countries[$code] ?? ($fallbackName ?: $code);
    }
}

if (!function_exists('vwc_resolve_country')) {
    function vwc_resolve_country(?string $clientIp = null): array
    {
        $ip = trim((string)($clientIp ?: vwc_get_client_ip()));

        // 1. Cek IP Lokal / Privat
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['code' => 'LOCAL', 'name' => 'Jaringan Lokal / Intranet'];
        }

        // 2. Cek Header Reverse Proxy (Cloudflare / Nginx GeoIP)
        $serverGeo = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['GEOIP_COUNTRY_CODE'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? '';
        if (!empty($serverGeo) && strlen(trim($serverGeo)) === 2 && strtoupper($serverGeo) !== 'XX') {
            $code = strtoupper(trim($serverGeo));
            return ['code' => $code, 'name' => vwc_country_name($code)];
        }

        // 3. Cek Cache SLiMS
        $cacheKey = 'vwc_geo_v3_' . md5($ip);
        if (Cache::isExists($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && !empty($cached['code']) && $cached['code'] !== 'UN') {
                return $cached;
            }
        }

        $result = ['code' => 'UN', 'name' => 'Tidak Diketahui'];

        // 4. Gunakan Ekstensi PHP GeoIP Lokal
        if (function_exists('geoip_country_code_by_name')) {
            $code = @geoip_country_code_by_name($ip);
            if (!empty($code) && strlen($code) === 2) {
                $code = strtoupper($code);
                $result = ['code' => $code, 'name' => vwc_country_name($code)];
            }
        }

        // 5. Fallback ke CLI geoiplookup Ubuntu (jika paket geoip-bin terpasang)
        if ($result['code'] === 'UN' && function_exists('shell_exec') && filter_var($ip, FILTER_VALIDATE_IP)) {
            $out = @shell_exec('geoiplookup ' . escapeshellarg($ip) . ' 2>/dev/null');
            if ($out && preg_match('/GeoIP Country Edition:\s*([A-Z]{2}),\s*(.+)/i', $out, $m)) {
                $code = strtoupper(trim($m[1]));
                $result = ['code' => $code, 'name' => vwc_country_name($code, trim($m[2]))];
            }
        }

        // 6. Fallback ke file array CIDR lokal (plugins/visitorwebcounter/data/ip2country.php)
        $localDb = __DIR__ . '/data/ip2country.php';
        if ($result['code'] === 'UN' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && file_exists($localDb)) {
            $ipLong = (float)sprintf('%u', ip2long($ip));
            $ranges = require $localDb;
            if (is_array($ranges)) {
                $low = 0;
                $high = count($ranges) - 1;
                while ($low <= $high) {
                    $mid = ($low + $high) >> 1;
                    if ($ipLong < $ranges[$mid][0]) {
                        $high = $mid - 1;
                    } elseif ($ipLong > $ranges[$mid][1]) {
                        $low = $mid + 1;
                    } else {
                        $code = strtoupper($ranges[$mid][2]);
                        $result = ['code' => $code, 'name' => vwc_country_name($code)];
                        break;
                    }
                }
            }
        }

        if ($result['code'] !== 'UN') {
            Cache::set($cacheKey, $result);
        }

        return $result;
    }
}