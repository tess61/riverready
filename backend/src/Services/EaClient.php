<?php
declare(strict_types=1);

namespace RiverReady\Services;

// Talks to the EA Flood Monitoring API. Never throws: every call returns
// ['status' => ok|empty|not_found|unavailable|timeout, 'data' => ..., 'fetchedAt' => ISO time|null].
final class EaClient
{
    private const INDEX_TTL     = 86400; // station list cached for 24h
    private const INDEX_TIMEOUT = 10;    // the full list is ~5MB (usually ~2s); the user has already waited for live search

    private string $base;
    private int $connectTimeout;
    private int $timeout;
    private EaCache $cache;

    public function __construct(array $cfg)
    {
        $this->base           = rtrim((string) ($cfg['base_url'] ?? 'https://environment.data.gov.uk/flood-monitoring'), '/');
        $this->connectTimeout = (int) ($cfg['connect_timeout'] ?? 3);
        $this->timeout        = (int) ($cfg['timeout'] ?? 6);
        $this->cache          = new EaCache((string) ($cfg['cache_dir'] ?? sys_get_temp_dir() . '/riverready_cache'), (int) ($cfg['cache_ttl'] ?? 300));
    }

    /**
     * Live EA search first. Only if EA is slow or down do we search our cached station list,
     * and the result says so with 'source' => 'cache' so the UI can tell the user.
     */
    public function searchStations(string $term, int $limit): array
    {
        // EA search is case-sensitive, so a lowercase term is title-cased ("colwick" -> "Colwick").
        $liveTerm = $term === strtolower($term) ? ucwords($term) : $term;
        $r = $this->fetch('/id/stations', ['search' => $liveTerm, '_limit' => $limit]);
        if ($r['status'] === 'ok') {
            $items = EaNormaliser::stationList($r['data']);
            return ['status' => $items === [] ? 'empty' : 'ok', 'data' => $items, 'fetchedAt' => $r['fetchedAt'], 'source' => 'live'];
        }

        $index = $this->stationIndex();
        if ($index['status'] !== 'ok') {
            return $r; // no cached list either: report the original live failure (timeout/unavailable)
        }
        $items = StationSearch::filter($index['data'], $term, $limit);
        return ['status' => $items === [] ? 'empty' : 'ok', 'data' => $items, 'fetchedAt' => $index['fetchedAt'], 'source' => 'cache'];
    }

    /**
     * Fallback for search: all ~5,500 EA stations, normalised, cached for a day (stations rarely change).
     * The full list downloads in ~2s even when EA's ?search= takes 10-30s.
     */
    private function stationIndex(): array
    {
        $key = 'station-index-v1';
        $hit = $this->cache->get($key, self::INDEX_TTL);
        if ($hit !== null) {
            return $this->result('ok', $hit['data'], $hit['fetchedAt']);
        }
        // Raw 5MB response is not cached; only our compact normalised list is.
        $r = $this->fetch('/id/stations', ['_limit' => 10000], self::INDEX_TIMEOUT, false);
        $stations = $r['status'] === 'ok' ? EaNormaliser::stationList($r['data']) : [];
        if ($stations !== []) {
            $this->cache->put($key, $stations, self::INDEX_TTL);
            return $this->result('ok', $stations, time());
        }
        // EA down: an out-of-date station list is still far better than no search at all.
        $old = $this->cache->get($key, PHP_INT_MAX);
        return $old !== null ? $this->result('ok', $old['data'], $old['fetchedAt']) : $r;
    }

    /** One station with its measures and latest readings (EA embeds latestReading in the station). */
    public function station(string $ref): array
    {
        $r = $this->fetch('/id/stations/' . rawurlencode($ref));
        if ($r['status'] !== 'ok') {
            return $r;
        }
        $station = EaNormaliser::station($r['data']['items'] ?? null);
        if ($station === null) {
            return ['status' => 'not_found', 'data' => null, 'fetchedAt' => $r['fetchedAt']];
        }
        $hasLatest = array_filter($station['measures'], static fn (array $m) => $m['latest'] !== null);
        return ['status' => $hasLatest ? 'ok' : 'empty', 'data' => $station, 'fetchedAt' => $r['fetchedAt']];
    }

    /** Recent readings of ONE measure, oldest first, for the trend sparkline. */
    public function readings(string $measureId, int $hours): array
    {
        // `since` limits to the window; 100 rows covers 24h of 15-minute readings.
        $r = $this->fetch('/id/measures/' . rawurlencode($measureId) . '/readings', [
            'since'   => gmdate('Y-m-d\TH:i:s\Z', time() - $hours * 3600),
            '_sorted' => '',
            '_limit'  => 100 * (int) ceil($hours / 24),
        ]);
        if ($r['status'] !== 'ok') {
            return $r;
        }
        $points = EaNormaliser::readings($r['data']);
        return ['status' => $points === [] ? 'empty' : 'ok', 'data' => $points, 'fetchedAt' => $r['fetchedAt']];
    }

    /** Cached GET + JSON decode. Only successful responses are cached (unless $useCache is false). */
    private function fetch(string $path, array $query = [], ?int $timeout = null, bool $useCache = true): array
    {
        $url = $this->base . $path . ($query ? '?' . http_build_query($query) : '');

        $hit = $useCache ? $this->cache->get($url) : null;
        if ($hit !== null) {
            return $this->result('ok', $hit['data'], $hit['fetchedAt']);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT        => $timeout ?? $this->timeout,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'RiverReady-student-project',
        ]);
        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        // (no curl_close: the handle is freed automatically; the function is deprecated in PHP 8.5)
        $code  = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($errno !== 0 || !is_string($body)) {
            error_log("[riverready] EA request failed (curl errno $errno) for $path");
            return $this->result($errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'unavailable');
        }
        if ($code === 404) {
            return $this->result('not_found');
        }
        $data = $code === 200 ? json_decode($body, true) : null;
        if (!is_array($data)) {
            error_log("[riverready] EA bad response (HTTP $code) for $path");
            return $this->result('unavailable');
        }
        if ($useCache) {
            $this->cache->put($url, $data);
        }
        return $this->result('ok', $data, time());
    }

    private function result(string $status, $data = null, ?int $at = null): array
    {
        return ['status' => $status, 'data' => $data, 'fetchedAt' => $at === null ? null : gmdate('c', $at)];
    }
}
