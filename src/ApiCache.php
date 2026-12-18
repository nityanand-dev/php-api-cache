<?php
declare(strict_types=1);

namespace NityanandDev;

/**
 * Small file cache for slow or rate-limited APIs.
 *
 * - Fresh data comes from the cache.
 * - When it expires, one request refreshes it and the others wait or get the old copy.
 * - If the API fails, the last good copy is returned.
 */
final class ApiCache
{
    private string $dir;

    /** @param int $maxStale How long, in seconds, an expired copy may still be used if the API fails */
    public function __construct(string $dir, private int $maxStale = 86400)
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create cache folder: $dir");
        }
        $this->dir = rtrim($dir, '/\\');
    }

    /**
     * @param callable():mixed $fetch Must return JSON-friendly data, or throw on failure
     * @return array{data:mixed, stale:bool, age:int}
     */
    public function get(string $key, int $ttl, callable $fetch): array
    {
        $file = $this->dir . '/' . hash('sha256', $key) . '.json';
        $saved = $this->read($file);
        if ($saved && $this->age($saved) < $ttl) {
            return $this->result($saved, false);
        }

        $lock = fopen($file . '.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Cannot open the cache lock file');
        }

        try {
            $usable = $saved && $this->age($saved) < $ttl + $this->maxStale;
            // Another request is already refreshing: use the old copy if there is one, otherwise wait.
            if (!flock($lock, $usable ? LOCK_EX | LOCK_NB : LOCK_EX)) {
                return $this->result($saved, true);
            }

            $saved = $this->read($file) ?? $saved;
            if ($saved && $this->age($saved) < $ttl) {
                return $this->result($saved, false);
            }

            try {
                $new = ['time' => time(), 'data' => $fetch()];
                $this->write($file, $new);
                return $this->result($new, false);
            } catch (\Throwable $error) {
                if ($saved && $this->age($saved) < $ttl + $this->maxStale) {
                    error_log('ApiCache: using the old copy. ' . $error->getMessage());
                    return $this->result($saved, true);
                }
                throw $error;
            }
        } finally {
            fclose($lock); // also releases the lock
        }
    }

    private function read(string $file): ?array
    {
        $json = is_file($file) ? @file_get_contents($file) : false;
        $saved = $json ? json_decode($json, true) : null;
        return is_array($saved) && isset($saved['time']) && array_key_exists('data', $saved) ? $saved : null;
    }

    /** Writes to a temporary file first, so readers never see half a file. */
    private function write(string $file, array $saved): void
    {
        $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($saved, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (file_put_contents($temp, $json) === false || !rename($temp, $file)) {
            @unlink($temp);
            throw new \RuntimeException('Cannot write the cache file');
        }
    }

    private function age(array $saved): int
    {
        return max(0, time() - (int) $saved['time']);
    }

    private function result(array $saved, bool $stale): array
    {
        return ['data' => $saved['data'], 'stale' => $stale, 'age' => $this->age($saved)];
    }
}
