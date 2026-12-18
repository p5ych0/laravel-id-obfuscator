<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/** @internal Inspects signatures without executing application binding callbacks. */
final readonly class RouteBindingInspector
{
    public function __construct(private ModelProfiles $models)
    {
    }

    /** @return list<string> */
    public function inspect(Router $router): array
    {
        $unchecked = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $types = $this->parameterModels($route);
            foreach ($route->parameterNames() as $key) {
                $class = $types[$key] ?? null;
                $callback = $router->getBindingCallback($key);
                if ($class === null || !$this->verified($class, $route->bindingFieldFor($key), $callback !== null)) {
                    $unchecked[$route->uri() . ':' . $key] = true;
                }
            }
        }

        return array_keys($unchecked);
    }

    /** @return array<string, class-string<Model>> */
    private function parameterModels(Route $route): array
    {
        $types = [];
        foreach ($route->signatureParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class)) {
                $name = $parameter->getName();
                $key = in_array($name, $route->parameterNames(), true) ? $name : Str::snake($name);
                $types[$key] = $type->getName();
            }
        }

        return $types;
    }

    /** @param class-string<Model> $class */
    private function verified(string $class, ?string $field, bool $callback): bool
    {
        $public = in_array(UsesPublicRouteKey::class, class_uses_recursive($class), true);
        if ($public) {
            $this->models->for($class);
            $model = new $class();
            if (in_array($field, [$model->getKeyName(), $model->getQualifiedKeyName()], true)) {
                throw new RuntimeException('A public model route explicitly exposes its primary key.');
            }
        }
        if ($callback || !$this->standardBinding($class, $public)) {
            return false;
        }
        if (
            !$public && $field !== null && isset($this->models->all()[$class])
            && in_array($field, ['public_id', (new $class())->qualifyColumn('public_id')], true)
        ) {
            throw new RuntimeException('The computed public_id requires public route binding.');
        }

        return true;
    }

    /** @param class-string<Model> $class */
    private function standardBinding(string $class, bool $public): bool
    {
        // Reflection preserves the source location even for traits inherited from a parent.
        $methods = [
            'resolveRouteBinding' => Model::class,
            'resolveRouteBindingQuery' => $public ? UsesPublicRouteKey::class : Model::class,
        ];
        foreach ($methods as $method => $owner) {
            $actual = new ReflectionMethod($class, $method);
            $expected = new ReflectionMethod($owner, $method);
            if (
                $actual->getFileName() !== $expected->getFileName()
                || $actual->getStartLine() !== $expected->getStartLine()
            ) {
                return false;
            }
        }

        return true;
    }
}
