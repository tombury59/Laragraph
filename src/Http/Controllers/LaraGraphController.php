<?php

namespace LaraGraph\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use LaraGraph\Services\SchemaBuilder;
use LaraGraph\Services\N1Detector;

class LaraGraphController extends Controller
{
    public function __construct(
        private readonly SchemaBuilder $schema,
        private readonly N1Detector   $n1Detector,
    ) {}

    // ─────────────────────────────────────────
    //  UI Entry Point
    // ─────────────────────────────────────────

    /**
     * Serve the main LaraGraph SPA shell.
     */
    public function index()
    {
        return view('laragraph::app');
    }

    // ─────────────────────────────────────────
    //  API Endpoints
    // ─────────────────────────────────────────

    /**
     * GET /laragraph/api/graph
     * Returns the full nodes + edges map.
     */
    public function graph(Request $request): JsonResponse
    {
        $forceRefresh = $request->boolean('refresh');
        $graph = $this->schema->build($forceRefresh);

        return response()->json($graph);
    }

    /**
     * GET /laragraph/api/table/{model}
     * Returns columns + latest records for a specific model.
     * Used for lazy loading (V3 Data Inspector).
     */
    public function tableDetails(Request $request, string $modelId): JsonResponse
    {
        // Decode the model ID back to a class name
        $class = str_replace('_', '\\', $modelId);

        if (! class_exists($class)) {
            return response()->json(['error' => "Model class [{$class}] not found."], 404);
        }

        try {
            /** @var \Illuminate\Database\Eloquent\Model $instance */
            $instance = app($class);
            $table    = $instance->getTable();
            $columns  = $this->schema->getColumnsForModel($class);

            $defaultLimit  = (int) config('laragraph.inspector_limit', 10);
            $requestedLimit = (int) $request->query('limit', $defaultLimit);
            $requestedPage  = (int) $request->query('page', 1);
            $includeHidden = $request->boolean('include_hidden', (bool) config('laragraph.inspector_include_hidden', true));

            $pageResult = $this->schema->getRecordsPage($class, $requestedLimit, $requestedPage, $includeHidden);
            if (isset($pageResult['error'])) {
                return response()->json(['error' => $pageResult['error']], 500);
            }

            $records  = $pageResult['records'] ?? [];
            $hasMore  = (bool) ($pageResult['has_more'] ?? false);

            return response()->json([
                'class'   => $class,
                'table'   => $table,
                'columns' => $columns,
                'records' => $records,
                'meta'    => [
                    'limit'          => $requestedLimit,
                    'page'           => $requestedPage,
                    'has_more'       => $hasMore,
                    'include_hidden' => $includeHidden,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * GET /laragraph/api/n1
     * Returns the N+1 detection report.
     */
    public function n1Report(): JsonResponse
    {
        $report = $this->n1Detector->getReport();

        return response()->json([
            'flagged' => $report,
            'count'   => count($report),
        ]);
    }

    /**
     * DELETE /laragraph/api/n1
     * Clears the N+1 detection report.
     */
    public function n1Clear(): JsonResponse
    {
        $this->n1Detector->clearReport();

        return response()->json(['cleared' => true]);
    }
}
