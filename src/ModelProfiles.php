<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use P5ych0\IdObfuscator\Contracts\PublicIdCodec;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;
use ReflectionClass;
use ReflectionMethod;

final readonly class ModelProfiles
{
    /** @var array<class-string<Model>, string> */
    private array $models;

    public function __construct(private Registry $registry, mixed $models)
    {
        if (!is_array($models)) {
            throw new InvalidConfiguration('models: expected a model-to-profile map.');
        }
        $seen = [];
        foreach ($models as $class => $profile) {
            if (!is_string($class) || !is_subclass_of($class, Model::class) || !is_string($profile)) {
                throw new InvalidConfiguration('models: each entry must map an Eloquent class to a profile name.');
            }
            if (!in_array($profile, $registry->names(), true) || $registry->describe($profile)['family'] !== 'url') {
                throw new InvalidConfiguration("models.$class: expected an existing URL profile.");
            }
            if (isset($seen[$profile])) {
                throw new InvalidConfiguration("models.$class: URL profile already assigned to another model.");
            }
            $seen[$profile] = true;
            self::checkTraits($class);
        }
        $this->models = $models;
    }

    public function for(string $modelClass): PublicIdCodec
    {
        if (!isset($this->models[$modelClass])) {
            throw new InvalidConfiguration("models.$modelClass: explicit profile mapping required.");
        }
        return $this->registry->profile($this->models[$modelClass]);
    }

    /** @return array<class-string<Model>, string> */
    public function all(): array
    {
        return $this->models;
    }

    private static function checkTraits(string $class): void
    {
        $traits = class_uses_recursive($class);
        if (!in_array(HasPublicId::class, $traits, true)) {
            throw new InvalidConfiguration("models.$class: HasPublicId is required.");
        }
        $actual = new ReflectionMethod($class, 'publicId');
        $expected = new ReflectionMethod(HasPublicId::class, 'publicId');
        if ($actual->getFileName() !== $expected->getFileName() || $actual->getStartLine() !== $expected->getStartLine()
            || method_exists($class, 'getPublicIdAttribute') || method_exists($class, 'setPublicIdAttribute')) {
            throw new InvalidConfiguration("models.$class: conflicting public_id accessor.");
        }
        if (in_array(UsesPublicRouteKey::class, $traits, true)) {
            $routeKey = new ReflectionMethod($class, 'getRouteKey');
            $defaultRouteKey = new ReflectionMethod(Model::class, 'getRouteKey');
            if ($routeKey->getFileName() !== $defaultRouteKey->getFileName() || $routeKey->getStartLine() !== $defaultRouteKey->getStartLine()) {
                throw new InvalidConfiguration("models.$class: conflicting getRouteKey implementation.");
            }
            $actual = new ReflectionMethod($class, 'getRouteKeyName');
            $expected = new ReflectionMethod(UsesPublicRouteKey::class, 'getRouteKeyName');
            if ($actual->getFileName() !== $expected->getFileName() || $actual->getStartLine() !== $expected->getStartLine()) {
                throw new InvalidConfiguration("models.$class: conflicting route key.");
            }
            for ($reflection = new ReflectionClass($class); $reflection; $reflection = $reflection->getParentClass()) {
                foreach ($reflection->getAttributes() as $attribute) {
                    if (class_exists(RouteKey::class) && $attribute->getName() === RouteKey::class) {
                        throw new InvalidConfiguration("models.$class: RouteKey attribute conflicts with UsesPublicRouteKey.");
                    }
                }
            }
        }
    }
}
