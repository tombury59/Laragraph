<?php

namespace LaraGraph\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaraGraphAssetController extends Controller
{
    public function serve(Request $request, string $type, string $file): BinaryFileResponse
    {
        $type = strtolower($type);

        if (! in_array($type, ['css', 'js'], true)) {
            abort(404);
        }

        // Prevent traversal and keep it simple: only allow file names.
        if (! preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
            abort(404);
        }

        $baseDir = realpath(__DIR__ . '/../../../resources/' . $type);
        if ($baseDir === false) {
            abort(404);
        }

        $candidate = realpath($baseDir . DIRECTORY_SEPARATOR . $file);
        if ($candidate === false) {
            abort(404);
        }

        // Ensure resolved file stays within the intended directory.
        if (strpos($candidate, $baseDir . DIRECTORY_SEPARATOR) !== 0 && $candidate !== $baseDir) {
            abort(404);
        }

        if (! is_file($candidate)) {
            abort(404);
        }

        $contentType = $type === 'css' ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8';

        return response()->file($candidate, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
