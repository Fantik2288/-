<?php

declare(strict_types=1);

/**
 * Local tracker bootstrap — keep this thin file on each redirect domain.
 * Fetches editable tracker source from ESP, writes it to a local cache file, then includes it.
 */
const ESP_BASE = 'https://sys-ops.pw';
const TRACKER_FILE_TOKEN = '9a889540b45f1653ebca92629b6b1f3aa6c92231838cf612';
const TRACKER_FETCH_TIMEOUT_SECONDS = 8;
const TRACKER_CACHE_SECONDS = 60;

error_reporting(0);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '0');

$cacheFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
    .DIRECTORY_SEPARATOR
    .'sysops-tracker-'.hash('sha256', TRACKER_FILE_TOKEN).'.php';

$cacheFresh = is_file($cacheFile)
    && ($mtime = filemtime($cacheFile)) !== false
    && $mtime >= (time() - TRACKER_CACHE_SECONDS)
    && filesize($cacheFile) > 0;

if (! $cacheFresh) {
    $url = rtrim(ESP_BASE, '/').'/tracker-file/'.rawurlencode(TRACKER_FILE_TOKEN);
    $ch = curl_init($url);

    if ($ch === false) {
        if (! is_file($cacheFile) || filesize($cacheFile) <= 0) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found.';
            exit;
        }
    } else {
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => TRACKER_FETCH_TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'SysOps-Mail-Edge-Bootstrap/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: text/plain, text/x-php, */*'],
        ]);

        $fetched = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (is_string($fetched) && $fetched !== '' && $status === 200) {
            $fetched = preg_replace('/^\xEF\xBB\xBF/', '', $fetched) ?? $fetched;
            if (! str_starts_with(ltrim($fetched), '<?php')) {
                $fetched = "<?php\n".$fetched;
            }

            $tempFile = $cacheFile.'.'.getmypid().'.tmp';
            if (@file_put_contents($tempFile, $fetched, LOCK_EX) !== false) {
                @rename($tempFile, $cacheFile);
            } else {
                @unlink($tempFile);
            }
        } elseif (! is_file($cacheFile) || filesize($cacheFile) <= 0) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found.';
            exit;
        }
    }
}

if (! is_file($cacheFile) || filesize($cacheFile) <= 0) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found.';
    exit;
}

require $cacheFile;