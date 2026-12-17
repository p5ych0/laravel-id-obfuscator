<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use ReflectionNamedType;
use RuntimeException;

final class DoctorCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:doctor {--schema : Check database columns} {--json}';
    protected $description = 'Verify profile, model and visible route configuration';
    protected function executeAction(): array
    {
        $registry = $this->laravel->make(Registry::class);
        $models = $this->laravel->make(ModelProfiles::class);
        foreach ($registry->names() as $name) {
            $profile = $registry->profile($name);
            foreach (self::sampleIds($registry->describe($name)['max_id']) as $id) {
                if ($profile->decode($profile->encode($id)) !== $id) {
                    throw new RuntimeException('Round trip failed.');
                }
            }
            // Check each historical writer too, without changing the application's singleton.
            $config = $this->laravel['config']->get('id-obfuscator');
            foreach ($registry->describe($name)['versions'] as $version) {
                $config['profiles'][$name]['current'] = $version;
                $candidate = Registry::fromArray(['default' => $config['default'], 'profiles' => $config['profiles']]);
                foreach (self::sampleIds($candidate->describe($name)['max_id']) as $id) {
                    $code = $candidate->profile($name)->encode($id);
                    if ($profile->decode($code) !== $id) {
                        throw new RuntimeException('Historical round trip failed.');
                    }
                }
            }
        }
        foreach ($models->all() as $class => $name) {
            $model = new $class();
            if (array_key_exists('public_id', $model->getAttributes()) || array_key_exists('public_id', $model->getCasts())) {
                throw new RuntimeException('Conflicting public_id attribute or cast.');
            }
            if ($this->option('schema') && $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'public_id')) {
                throw new RuntimeException('Conflicting public_id column.');
            }
        }
        $router = $this->laravel->make(Router::class);
        $unchecked = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $known = [];
            foreach ($route->signatureParameters() as $parameter) {
                $type = $parameter->getType();
                if (!$type instanceof ReflectionNamedType || !is_subclass_of($type->getName(), Model::class)) {
                    continue;
                }
                $class = $type->getName();
                $parameterName = in_array($parameter->getName(), $route->parameterNames(), true) ? $parameter->getName() : Str::snake($parameter->getName());
                $known[] = $parameterName;
                if (!in_array(UsesPublicRouteKey::class, class_uses_recursive($class), true)) {
                    continue;
                }
                $models->for($class);
                if (in_array($route->bindingFieldFor($parameterName), [(new $class())->getKeyName(), (new $class())->getQualifiedKeyName()], true)) {
                    throw new RuntimeException('A public model route explicitly exposes its primary key.');
                }
            }
            foreach ($route->parameterNames() as $parameter) {
                if (!in_array($parameter, $known, true) || $router->getBindingCallback($parameter) !== null) {
                    $unchecked[] = $route->uri().':'.$parameter;
                }
            }
        }
        return ['ok' => true, 'profiles' => $registry->names(), 'models' => count($models->all()), 'schema_checked' => (bool) $this->option('schema'), 'unchecked_bindings' => array_values(array_unique($unchecked))];
    }

    /** @return list<int> */
    private static function sampleIds(int $maximum): array
    {
        return array_values(array_unique([1, min(42, $maximum), $maximum]));
    }
}
