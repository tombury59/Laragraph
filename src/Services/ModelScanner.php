<?php

namespace LaraGraph\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionClass;
use Throwable;

class ModelScanner
{
    private array $modelsPath;
    private array $excludedModels;

    public function __construct(string|array $modelsPath, array $excludedModels = [])
    {
        $this->modelsPath    = (array) $modelsPath;
        $this->excludedModels = $excludedModels;
    }

    /**
     * Scan all configured paths and return discovered model classes.
     *
     * @return array<class-string<Model>>
     */
    public function scan(): array
    {
        $models = [];

        foreach ($this->modelsPath as $path) {
            $models = array_merge($models, $this->scanDirectory($path));
        }

        return array_unique($models);
    }

    /**
     * Recursively scan a directory for Eloquent model files.
     */
    private function scanDirectory(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $models = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory)
        );

        foreach ($iterator as $file) {
            if ($file->isDir() || $file->getExtension() !== 'php') {
                continue;
            }

            $class = $this->fileToClass($file->getRealPath());

            if (! $class) {
                continue;
            }

            if (in_array($class, $this->excludedModels, true)) {
                continue;
            }

            if ($this->isEloquentModel($class)) {
                $models[] = $class;
            }
        }

        return $models;
    }

    /**
     * Convert a file path to a fully-qualified class name via PSR-4 mapping.
     */
    private function fileToClass(string $filePath): ?string
    {
        // Read the file to extract namespace and class name
        $content = file_get_contents($filePath);

        if (! $content) {
            return null;
        }

        $namespace = null;
        $class     = null;

        foreach (token_get_all($content) as $i => $token) {
            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_NAMESPACE) {
                // Next non-whitespace tokens form the namespace
                $namespace = $this->extractFollowingName($content, $token[2]);
            }

            if ($token[0] === T_CLASS || $token[0] === T_INTERFACE || $token[0] === T_ABSTRACT) {
                $class = $this->extractClassName($filePath);
                break;
            }
        }

        if (! $class) {
            return null;
        }

        // Parse namespace via regex — simpler and more reliable
        if (preg_match('/^namespace\s+(.+?);/m', $content, $nsMatch)) {
            $namespace = trim($nsMatch[1]);
        }

        if (preg_match('/^(?:abstract\s+)?class\s+(\w+)/m', $content, $clMatch)) {
            $class = trim($clMatch[1]);
        }

        if (! $class) {
            return null;
        }

        return $namespace ? $namespace . '\\' . $class : $class;
    }

    /**
     * Extract a simple class name from a file path as fallback.
     */
    private function extractClassName(string $filePath): string
    {
        return pathinfo($filePath, PATHINFO_FILENAME);
    }

    /**
     * Placeholder for namespace token extraction (replaced by regex above).
     */
    private function extractFollowingName(string $content, int $line): ?string
    {
        return null;
    }

    /**
     * Check if the given class is a concrete Eloquent model.
     */
    private function isEloquentModel(string $class): bool
    {
        try {
            if (! class_exists($class)) {
                return false;
            }

            $reflection = new ReflectionClass($class);

            return $reflection->isSubclassOf(Model::class)
                && ! $reflection->isAbstract()
                && ! $reflection->isInterface()
                && ! $reflection->isTrait();
        } catch (Throwable) {
            return false;
        }
    }
}
