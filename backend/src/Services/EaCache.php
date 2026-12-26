<?php
declare(strict_types=1);

namespace RiverReady\Services;

// Tiny file cache for EA responses. One JSON file per URL; failures are never stored.
final class EaCache
{
    private string $dir;
    private int $ttl;

    public function __construct(string $dir, int $ttl)
    {
        $this->dir = $dir;
        $this->ttl = $ttl;
    }

    /**
     * @param int|null $ttl override the default lifetime (e.g. a day for the station list)
     * @return array{data: mixed, fetchedAt: int}|null  null when missing, expired or unreadable
     */
    public function get(string $url, ?int $ttl = null): ?array
    {
        $file = $this->path($url);
        $ttl ??= $this->ttl;
        if ($ttl <= 0 || !is_file($file) || time() - (int) @filemtime($file) > $ttl) {
            return null;
        }
        $raw = @file_get_contents($file);
        $entry = $raw === false ? null : json_decode($raw, true);
        return is_array($entry) && isset($entry['fetchedAt']) && array_key_exists('data', $entry) ? $entry : null;
    }

    /**
     * Best effort: if the directory is not writable the app simply works without a cache.
     * @param int|null $ttl same override as get(), so an entry with its own lifetime (the 24h station list)
     *                      is still saved when the default cache_ttl is 0 (caching of normal responses off).
     */
    public function put(string $url, $data, ?int $ttl = null): void
    {
        $ttl ??= $this->ttl;
        if ($ttl <= 0 || (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir))) {
            return;
        }
        $tmp = $this->path($url) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode(['fetchedAt' => time(), 'data' => $data]);
        // Write to a temp file then rename, so a reader never sees half a file.
        if ($json !== false && @file_put_contents($tmp, $json) !== false) {
            @rename($tmp, $this->path($url));
        }
        @unlink($tmp);
    }

    private function path(string $url): string
    {
        return rtrim($this->dir, '/\\') . '/ea_' . sha1($url) . '.json';
    }
}
