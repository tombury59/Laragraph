<?php

namespace LaraGraph\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

class RelationParser
{
    /**
     * All Eloquent relation base classes we recognise.
     */
    private const RELATION_TYPES = [
        HasOne::class         => 'HasOne',
        HasMany::class        => 'HasMany',
        BelongsTo::class      => 'BelongsTo',
        BelongsToMany::class  => 'BelongsToMany',
        HasManyThrough::class => 'HasManyThrough',
        HasOneThrough::class  => 'HasOneThrough',
        MorphTo::class        => 'MorphTo',
        MorphOne::class       => 'MorphOne',
        MorphMany::class      => 'MorphMany',
        MorphToMany::class    => 'MorphToMany',
    ];

    /**
     * Parse all relations defined on a model class.
     *
     * @param  class-string<Model>  $modelClass
     * @return array<int, array{method: string, type: string, related: string|null, foreign_key: string|null, local_key: string|null}>
     */
    public function parse(string $modelClass): array
    {
        $relations  = [];
        $reflection = new ReflectionClass($modelClass);

        // Instantiate without booting (we never save or query)
        $instance = $this->makeInstance($modelClass);
        if (! $instance) {
            return [];
        }

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            // Skip inherited methods from the Model base class itself
            if ($method->getDeclaringClass()->getName() === Model::class) {
                continue;
            }

            // Skip methods with required parameters
            if ($method->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $relation = $this->tryInvokeRelation($instance, $method);

            if ($relation === null) {
                continue;
            }

            $type = $this->resolveRelationType($relation);

            if ($type === null) {
                continue;
            }

            $relations[] = [
                'method'      => $method->getName(),
                'type'        => $type,
                'related'     => $this->resolveRelatedClass($relation),
                'foreign_key' => $this->resolveForeignKey($relation),
                'local_key'   => $this->resolveLocalKey($relation),
                'pivot_table' => $this->resolvePivotTable($relation),
                'through'     => $this->resolveThroughModel($relation),
            ];
        }

        return $relations;
    }

    /**
     * Try to invoke a method and check if it returns a Relation.
     */
    private function tryInvokeRelation(Model $instance, ReflectionMethod $method): ?Relation
    {
        $returnType = $method->getReturnType();

        // Case 1 — return type is declared and is a Relation subclass.
        // Invoke directly; the type hint is our ground truth.
        if ($returnType instanceof ReflectionNamedType) {
            $typeName = $returnType->getName();

            if (! is_a($typeName, Relation::class, true)) {
                return null; // declared non-Relation return — skip fast
            }

            // The method declares a Relation return type.
            // Invoke on a FRESH instance to avoid attribute-name collisions
            // (e.g. a method named country() on a model that also has a
            // $fillable column called "country" — Eloquent's magic __get()
            // intercepts the attribute before the method body runs when
            // called on a "dirty" instance with attributes already set).
            try {
                $fresh  = $this->makeInstance(get_class($instance));
                $result = $method->invoke($fresh ?? $instance);

                if ($result instanceof Relation) {
                    return $result;
                }

                // Return type said Relation but invocation returned something
                // else (attribute collision won). Build the relation manually
                // from the declared return type as a last resort.
                return $this->buildRelationFromType($typeName, $fresh ?? $instance, $method);
            } catch (Throwable) {
                return null;
            }
        }

        // Case 2 — no return type declared. Invoke and check at runtime.
        try {
            $result = $method->invoke($instance);

            if ($result instanceof Relation) {
                return $result;
            }
        } catch (Throwable) {
            // Method threw — ignore silently
        }

        return null;
    }

    /**
     * Last-resort: when a method declares a Relation return type but invocation
     * returns an attribute value instead (name collision), we call the parent
     * Model method directly via ReflectionMethod on the base class.
     */
    private function buildRelationFromType(string $typeName, Model $instance, ReflectionMethod $method): ?Relation
    {
        try {
            // Temporarily unset the colliding attribute so Eloquent does not
            // intercept via __get and lets the method body execute normally.
            $collidingKey = $method->getName();
            $backup       = null;

            if ($instance->offsetExists($collidingKey)) {
                $backup = $instance->getAttribute($collidingKey);
                $instance->offsetUnset($collidingKey);
            }

            $result = $method->invoke($instance);

            // Restore attribute
            if ($backup !== null) {
                $instance->setAttribute($collidingKey, $backup);
            }

            return $result instanceof Relation ? $result : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Resolve the human-readable relation type label.
     */
    private function resolveRelationType(Relation $relation): ?string
    {
        foreach (self::RELATION_TYPES as $class => $label) {
            if ($relation instanceof $class) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Get the fully-qualified class name of the related model.
     */
    private function resolveRelatedClass(Relation $relation): ?string
    {
        try {
            return get_class($relation->getRelated());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extract the foreign key if available.
     */
    private function resolveForeignKey(Relation $relation): ?string
    {
        try {
            if (method_exists($relation, 'getForeignKeyName')) {
                return $relation->getForeignKeyName();
            }
            if (method_exists($relation, 'getForeignKey')) {
                return $relation->getForeignKey();
            }
        } catch (Throwable) {}

        return null;
    }

    /**
     * Extract the local / owner key if available.
     */
    private function resolveLocalKey(Relation $relation): ?string
    {
        try {
            if (method_exists($relation, 'getLocalKeyName')) {
                return $relation->getLocalKeyName();
            }
            if (method_exists($relation, 'getOwnerKeyName')) {
                return $relation->getOwnerKeyName();
            }
        } catch (Throwable) {}

        return null;
    }

    /**
     * Extract the pivot / junction table for BelongsToMany.
     */
    private function resolvePivotTable(Relation $relation): ?string
    {
        try {
            if ($relation instanceof BelongsToMany || $relation instanceof MorphToMany) {
                return $relation->getTable();
            }
        } catch (Throwable) {}

        return null;
    }

    /**
     * Extract the "through" model for HasManyThrough / HasOneThrough.
     */
    private function resolveThroughModel(Relation $relation): ?string
    {
        try {
            if ($relation instanceof HasManyThrough || $relation instanceof HasOneThrough) {
                return get_class($relation->getParent());
            }
        } catch (Throwable) {}

        return null;
    }

    /**
     * Instantiate a model safely — without touching the database.
     */
    private function makeInstance(string $modelClass): ?Model
    {
        try {
            // Disable observers/events during construction
            Model::withoutEvents(function () use ($modelClass, &$instance) {
                $instance = new $modelClass();
            });

            return $instance ?? null;
        } catch (Throwable) {
            return null;
        }
    }
}
