<?php

namespace LaraGraph\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class N1Detector
{
    private const CACHE_KEY   = 'laragraph.n1_report';
    private const CACHE_TTL   = 3600; // 1 hour
    private const N1_THRESHOLD = 10;  // Same table query count to flag as N+1

    private array $queryLog    = [];
    private bool  $listening   = false;

    /**
     * Boot the detector — attach to Laravel's DB query event.
     */
    public function boot(): void
    {
        if ($this->listening) {
            return;
        }

        $this->listening = true;

        DB::listen(function (QueryExecuted $event) {
            $table = $this->extractTable($event->sql);

            if (! $table) {
                return;
            }

            $requestId = request()->header('X-Request-ID', session()->getId() ?? 'unknown');
            $key       = $requestId . ':' . $table;

            if (! isset($this->queryLog[$key])) {
                $this->queryLog[$key] = [
                    'table'   => $table,
                    'count'   => 0,
                    'time_ms' => 0,
                    'sql'     => [],
                ];
            }

            $this->queryLog[$key]['count']++;
            $this->queryLog[$key]['time_ms'] += $event->time;

            if (count($this->queryLog[$key]['sql']) < 3) {
                $this->queryLog[$key]['sql'][] = $event->sql;
            }

            // Persist report periodically
            if ($this->queryLog[$key]['count'] >= self::N1_THRESHOLD) {
                $this->persistReport($requestId);
            }
        });
    }

    /**
     * Get the current N+1 report.
     */
    public function getReport(): array
    {
        // Merge in-memory + cached
        $cached  = Cache::get(self::CACHE_KEY, []);
        $flagged = [];

        foreach ($this->queryLog as $key => $entry) {
            if ($entry['count'] >= self::N1_THRESHOLD) {
                $flagged[$entry['table']] = $entry;
            }
        }

        return array_merge($cached, $flagged);
    }

    /**
     * Clear the N+1 report.
     */
    public function clearReport(): void
    {
        $this->queryLog = [];
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Persist the current flagged tables to cache.
     */
    private function persistReport(string $requestId): void
    {
        $existing = Cache::get(self::CACHE_KEY, []);

        foreach ($this->queryLog as $key => $entry) {
            if ($entry['count'] >= self::N1_THRESHOLD) {
                $existing[$entry['table']] = [
                    'table'      => $entry['table'],
                    'count'      => $entry['count'],
                    'time_ms'    => round($entry['time_ms'], 2),
                    'request_id' => $requestId,
                    'flagged_at' => now()->toIso8601String(),
                    'example_sql'=> $entry['sql'][0] ?? null,
                ];
            }
        }

        Cache::put(self::CACHE_KEY, $existing, self::CACHE_TTL);
    }

    /**
     * Extract the main table name from a SQL query string.
     */
    private function extractTable(string $sql): ?string
    {
        $sql = trim(strtolower($sql));

        // SELECT ... FROM `table`
        if (preg_match('/\bfrom\s+[`"]?(\w+)[`"]?/i', $sql, $m)) {
            return $m[1];
        }

        // INSERT INTO `table`
        if (preg_match('/\binsert\s+into\s+[`"]?(\w+)[`"]?/i', $sql, $m)) {
            return $m[1];
        }

        // UPDATE `table`
        if (preg_match('/\bupdate\s+[`"]?(\w+)[`"]?/i', $sql, $m)) {
            return $m[1];
        }

        return null;
    }
}
