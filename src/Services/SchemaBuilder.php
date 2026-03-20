<?php

namespace LaraGraph\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

class SchemaBuilder
{
    private const CACHE_KEY = 'laragraph.graph';
    private const CACHE_TTL = 300; // 5 minutes

    public function __construct(
        private readonly ModelScanner  $scanner,
        private readonly RelationParser $parser,
    ) {}

    /**
     * Build the complete graph map, with optional cache busting.
     *
     * @return array{nodes: array, edges: array, groups: array}
     */
    public function build(bool $forceRefresh = false): array
    {
        // In local env, never cache by default — devs add models constantly.
        // Cache only if explicitly enabled in config.
        $useCache = config('laragraph.cache_graph', false);

        if ($forceRefresh || ! $useCache) {
            Cache::forget(self::CACHE_KEY);
        }

        if ($useCache && ! $forceRefresh) {
            $cached = Cache::get(self::CACHE_KEY);
            if ($cached) {
                return $cached;
            }
        }

        $result = $this->buildFresh();

        if ($useCache) {
            Cache::put(self::CACHE_KEY, $result, self::CACHE_TTL);
        }

        return $result;
    }

    /**
     * Actually scan and build — no cache involved.
     */
    private function buildFresh(): array
    {
        $modelClasses = $this->scanner->scan();

        $nodes  = [];
        $edges  = [];
        $groups = [];

        foreach ($modelClasses as $class) {
            $node = $this->buildNode($class);
            if ($node) {
                $nodes[]  = $node;
                $groups[] = $this->resolveGroup($node['table']);
            }
        }

        // Assign initial Force-Directed positions (approximated grid)
        $nodes = $this->assignInitialPositions($nodes);

        // Build a set of known node IDs to filter orphan edges
        $knownNodeIds = array_flip(array_column($nodes, 'id'));

        // Build edges from relations
        foreach ($modelClasses as $class) {
            $relations = $this->parser->parse($class);
            $sourceId  = $this->classToId($class);

            foreach ($relations as $relation) {
                if (! $relation['related']) {
                    continue;
                }

                $targetId = $this->classToId($relation['related']);

                // Skip edges pointing to models outside the scanned graph
                // (e.g. Illuminate\Notifications\DatabaseNotification, vendor models)
                if (! isset($knownNodeIds[$sourceId]) || ! isset($knownNodeIds[$targetId])) {
                    continue;
                }

                // Skip self-referencing edges — Cytoscape cannot draw them cleanly
                if ($sourceId === $targetId) {
                    continue;
                }

                // Avoid duplicate bidirectional edges for the same pair
                $edgeId = $this->edgeId($sourceId, $targetId, $relation['type']);

                $edges[] = [
                    'id'          => $edgeId,
                    'source'      => $sourceId,
                    'target'      => $targetId,
                    'label'       => $relation['type'],
                    'method'      => $relation['method'],
                    'foreign_key' => $relation['foreign_key'],
                    'local_key'   => $relation['local_key'],
                    'pivot_table' => $relation['pivot_table'],
                    'cardinality' => $this->toCardinality($relation['type']),
                ];
            }
        }

        return [
            'nodes'  => array_values($nodes),
            'edges'  => array_values($edges),
            'groups' => array_unique($groups),
            'meta'   => [
                'total_models'    => count($nodes),
                'total_relations' => count($edges),
                'generated_at'   => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * Build a single node descriptor for a model class.
     */
    private function buildNode(string $class): ?array
    {
        try {
            /** @var Model $instance */
            $instance = app($class);
            $table    = $instance->getTable();
            $shortName = class_basename($class);

            // Get columns (lazy if configured)
            $columns = config('laragraph.lazy_details', true)
                ? []
                : $this->getColumnsForModel($class);

            return [
                'id'         => $this->classToId($class),
                'class'      => $class,
                'label'      => $shortName,
                'table'      => $table,
                'group'      => $this->resolveGroup($table),
                'columns'    => $columns,
                'primary_key'=> $instance->getKeyName(),
                'timestamps' => $instance->usesTimestamps(),
                'soft_deletes'=> $this->usesSoftDeletes($class),
                'pos'        => ['x' => 0, 'y' => 0], // assigned later
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Use Laravel's native `model:show --json` to retrieve model attributes.
     *
     * @param  class-string<Model>  $modelClass
     * @return array<string, mixed>|null
     */
    private function modelShow(string $modelClass, ?string $database = null): ?array
    {
        if (! config('laragraph.use_model_show', true)) {
            return null;
        }

        try {
            $output = new BufferedOutput();
            $params = [
                'model'  => $modelClass,
                '--json' => true,
            ];

            if ($database) {
                $params['--database'] = $database;
            }

            $exitCode = Artisan::call('model:show', $params, $output);

            if ($exitCode !== 0) {
                return null;
            }

            $json = trim($output->fetch());
            if ($json === '') {
                return null;
            }

            $decoded = json_decode($json, true);
            if (! is_array($decoded)) {
                return null;
            }

            return $decoded;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Get columns for a model using Laravel's native `php artisan model:show --json`.
     *
     * @param  class-string<Model>  $modelClass
     * @return array<int, array{name: string, type: string, nullable: bool, default: mixed, primary: bool}>
     */
    public function getColumnsForModel(string $modelClass): array
    {
        try {
            /** @var Model $instance */
            $instance  = app($modelClass);
            $database  = $instance->getConnectionName();
            $modelShow = $this->modelShow($modelClass, $database);
            // Laravel versions differ: some expose `attributes`, others `columns`.
            $attributes = null;
            if (is_array($modelShow)) {
                if (isset($modelShow['attributes']) && is_array($modelShow['attributes'])) {
                    $attributes = $modelShow['attributes'];
                } elseif (isset($modelShow['columns']) && is_array($modelShow['columns'])) {
                    $attributes = $modelShow['columns'];
                }
            }

            if (is_array($attributes)) {
                $pkName   = $instance->getKeyName();

                $columns = [];
                foreach ($attributes as $attr) {
                    if (! is_array($attr) || ! isset($attr['name'])) {
                        continue;
                    }

                    $name = (string) $attr['name'];

                    $columns[] = [
                        'name'     => $name,
                        'type'     => (string) ($attr['type'] ?? 'unknown'),
                        'nullable' => (bool) ($attr['nullable'] ?? false),
                        'default'  => $attr['default'] ?? null,
                        'primary'  => $name === $pkName || (bool) ($attr['increments'] ?? false),
                    ];
                }

                if (! empty($columns)) {
                    return $columns;
                }
            }

            // Fallback: DB schema column listing (names only, types may be unknown).
            return $this->getColumnsFromSchema($instance);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Fallback column extraction via Schema facade.
     *
     * @return array<int, array{name: string, type: string, nullable: bool, default: mixed, primary: bool}>
     */
    private function getColumnsFromSchema(Model $instance): array
    {
        try {
            $connection = $instance->getConnectionName();
            $table      = $instance->getTable();
            $pkName     = $instance->getKeyName();

            $names = Schema::connection($connection)->getColumnListing($table);
            if (! is_array($names) || empty($names)) {
                return [];
            }

            return array_values(array_map(fn(string $name) => [
                'name'     => $name,
                'type'     => 'unknown',
                'nullable' => false,
                'default'  => null,
                'primary'  => $name === $pkName,
            ], $names));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Get a page of records for a model (Data Inspector).
     *
     * Pagination is "simple": we fetch limit+1 to determine `has_more` without running COUNT(*).
     *
     * @return array{records: array<int, array<string, mixed>>, has_more: bool}|array{error: string}
     */
    public function getRecordsPage(string $modelClass, int $limit, int $page, bool $includeHidden = true): array
    {
        try {
            $defaultLimit = (int) config('laragraph.inspector_limit', 10);
            $maxLimit     = (int) config('laragraph.inspector_max_limit', $defaultLimit);
            $maxPages     = (int) config('laragraph.inspector_max_pages', 200);
            $maxOffset    = (int) config('laragraph.inspector_max_offset', 100000);

            $limit = (int) $limit;
            if ($limit <= 0) {
                $limit = $defaultLimit;
            }
            $limit = max(1, min($limit, $maxLimit));

            $page = (int) $page;
            if ($page <= 0) {
                $page = 1;
            }
            if ($maxPages > 0) {
                $page = min($page, $maxPages);
            }

            $offset = ($page - 1) * $limit;
            if ($maxOffset > 0) {
                $offset = min($offset, $maxOffset);
            }

            /** @var Model $model */
            $model = app($modelClass);

            // Ordering by primary key is the safest generic default.
            $key = $model->getKeyName();

            $rows = $model->newQuery()
                ->orderByDesc($key)
                ->skip($offset)
                ->limit($limit + 1)
                ->get();

            $hasMore = $rows->count() > $limit;
            $rows    = $rows->take($limit);

            $records = $rows->map(function (Model $r) use ($includeHidden) {
                if (! $includeHidden) {
                    return $r->toArray();
                }

                // `toArray()` respects $hidden/$visible. For an inspector, we want raw attributes.
                $attrs = $r->getAttributes();

                // Ensure JSON serializable values.
                foreach ($attrs as $k => $v) {
                    if (is_object($v)) {
                        $attrs[$k] = method_exists($v, '__toString') ? (string) $v : json_encode($v);
                    }
                }

                return $attrs;
            })->toArray();

            return [
                'records'  => $records,
                'has_more' => $hasMore,
            ];
        } catch (Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Assign approximate grid positions for initial rendering.
     * The frontend Force-Directed algorithm will refine these.
     */
    private function assignInitialPositions(array $nodes): array
    {
        $cols    = max(1, (int) ceil(sqrt(count($nodes))));
        $spacing = 280;

        foreach ($nodes as $i => &$node) {
            $node['pos'] = [
                'x' => ($i % $cols) * $spacing,
                'y' => (int) floor($i / $cols) * $spacing,
            ];
        }
        unset($node);

        return $nodes;
    }

    /**
     * Resolve the visual group of a table by matching configured prefixes.
     */
    private function resolveGroup(string $table): string
    {
        $prefixes = config('laragraph.group_prefixes', []);

        foreach ($prefixes as $prefix) {
            if (Str::startsWith($table, $prefix)) {
                return rtrim($prefix, '_');
            }
        }

        return 'default';
    }

    /**
     * Convert a model class FQN to a short identifier safe for use as a graph node ID.
     */
    private function classToId(string $class): string
    {
        return str_replace('\\', '_', $class);
    }

    /**
     * Build a deterministic edge ID.
     */
    private function edgeId(string $source, string $target, string $type): string
    {
        return $source . '--' . $type . '--' . $target;
    }

    /**
     * Map relation type to UML-style cardinality label.
     */
    private function toCardinality(string $type): string
    {
        return match ($type) {
            'HasOne', 'HasOneThrough', 'MorphOne'   => '1:1',
            'HasMany', 'HasManyThrough', 'MorphMany' => '1:N',
            'BelongsTo'                              => 'N:1',
            'BelongsToMany', 'MorphToMany'           => 'N:N',
            default                                  => '?',
        };
    }

    /**
     * Check if a model uses SoftDeletes.
     */
    private function usesSoftDeletes(string $class): bool
    {
        return in_array(
            \Illuminate\Database\Eloquent\SoftDeletes::class,
            class_uses_recursive($class),
            true
        );
    }
}
