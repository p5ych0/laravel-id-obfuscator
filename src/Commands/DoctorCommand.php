<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Commands;

use Illuminate\Routing\Router;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use RuntimeException;

final class DoctorCommand extends ObfuscatorCommand
{
    protected $signature = 'obfuscator:doctor {--schema : Check database columns} {--json}';
    protected $description = 'Verify profile, model and visible route configuration';

    protected function executeAction(): array
    {
        $registry = $this->laravel->make(Registry::class);
        $models = $this->laravel->make(ModelProfiles::class);
        $schema = (bool) $this->option('schema');
        $this->verifyProfiles($registry);
        $this->verifyAttributes($models, $schema);
        $bindings = new RouteBindingInspector($models);

        return [
            'ok' => true,
            'profiles' => $registry->names(),
            'models' => count($models->all()),
            'schema_checked' => $schema,
            'unchecked_bindings' => $bindings->inspect($this->laravel->make(Router::class)),
        ];
    }

    private function verifyProfiles(Registry $registry): void
    {
        $config = $this->laravel['config']->get('id-obfuscator');
        $source = ['default' => $config['default'], 'profiles' => $config['profiles']];
        foreach ($registry->names() as $name) {
            $reader = $registry->profile($name);
            $this->verifyWriter($registry, $name, $reader);
            // Historical writers must use their own bounds without changing the shared registry.
            foreach ($registry->describe($name)['versions'] as $version) {
                $candidate = $source;
                $candidate['profiles'][$name]['current'] = $version;
                $this->verifyWriter(Registry::fromArray($candidate), $name, $reader);
            }
        }
    }

    private function verifyWriter(Registry $registry, string $name, PublicIdCodec $reader): void
    {
        $writer = $registry->profile($name);
        $maximum = $registry->describe($name)['max_id'];
        foreach (array_unique([1, min(42, $maximum), $maximum]) as $id) {
            if ($reader->decode($writer->encode($id)) !== $id) {
                throw new RuntimeException('Round trip failed.');
            }
        }
    }

    private function verifyAttributes(ModelProfiles $models, bool $schema): void
    {
        foreach (array_keys($models->all()) as $class) {
            $model = new $class();
            if (
                array_key_exists('public_id', $model->getAttributes())
                || array_key_exists('public_id', $model->getCasts())
            ) {
                throw new RuntimeException('Conflicting public_id attribute or cast.');
            }
            if ($schema && $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'public_id')) {
                throw new RuntimeException('Conflicting public_id column.');
            }
        }
    }
}
