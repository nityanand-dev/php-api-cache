<?php
// Returns a rate as JSON. Replace $url with your own API.
declare(strict_types=1);
use NityanandDev\ApiCache;

require __DIR__ . '/../src/ApiCache.php';

$url = 'https://api.example.com/rates';

// Keep the cache folder outside your public website folder.
$cache = new ApiCache(sys_get_temp_dir() . '/my-site-cache', maxStale: 3600);

header('Content-Type: application/json');

try {
    $result = $cache->get('rates', 60, function () use ($url): array {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($body === false || $status !== 200) {
            throw new RuntimeException("API returned status $status");
        }
        return json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    });
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Rates are not available right now']);
}
