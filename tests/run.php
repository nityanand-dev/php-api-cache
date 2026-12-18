<?php
// Run with: php tests/run.php
declare(strict_types=1);
use NityanandDev\ApiCache;

require __DIR__ . '/../src/ApiCache.php';
ini_set('error_log', '/dev/null');

$dir = sys_get_temp_dir() . '/apicache-test-' . bin2hex(random_bytes(4));
$failed = 0;
function check(string $name, bool $ok): void { global $failed; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; $failed += $ok ? 0 : 1; }

$cache = new ApiCache($dir, 100);
$calls = 0;
$fetch = function () use (&$calls) { $calls++; return ['rate' => 7000.0 + $calls]; };
$age = function (string $key, int $seconds) use ($dir): void {
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    $saved = json_decode(file_get_contents($file), true);
    $saved['time'] -= $seconds;
    file_put_contents($file, json_encode($saved));
};

check('first call fetches', $cache->get('a', 60, $fetch)['data']['rate'] === 7001.0);
check('second call uses the cache', $cache->get('a', 60, $fetch)['data']['rate'] === 7001.0 && $calls === 1);
$age('a', 70);
check('expired data is fetched again', $cache->get('a', 60, $fetch)['data']['rate'] == 7002.0 && $calls === 2);
$age('a', 70);
$old = $cache->get('a', 60, fn () => throw new RuntimeException('down'));
check('old copy is used when the API fails', $old['stale'] && $old['data']['rate'] == 7002.0 && $old['age'] >= 70);
$age('a', 200);
try { $cache->get('a', 60, fn () => throw new RuntimeException('down')); $threw = false; } catch (RuntimeException) { $threw = true; }
check('a copy that is too old is refused', $threw);
file_put_contents($dir . '/' . hash('sha256', 'b') . '.json', '{broken');
check('a damaged file is ignored', $cache->get('b', 60, fn () => 5)['data'] === 5);

$log = $dir . '/calls.log';
$worker = 'require ' . var_export(__DIR__ . '/../src/ApiCache.php', true) . '; $c = new \\NityanandDev\\ApiCache(' . var_export($dir, true) . ');'
    . ' echo $c->get("busy", 60, function () { file_put_contents(' . var_export($log, true) . ', "x", FILE_APPEND); usleep(300000); return "value"; })["data"];';
$running = [];
for ($i = 0; $i < 10; $i++) { $running[] = popen(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($worker), 'r'); }
$answers = array_map(function ($p) { $out = stream_get_contents($p); pclose($p); return $out; }, $running);
check('10 requests at once make 1 API call', file_get_contents($log) === 'x' && array_unique($answers) === ['value']);

array_map('unlink', glob($dir . '/*'));
rmdir($dir);
exit($failed ? 1 : 0);
