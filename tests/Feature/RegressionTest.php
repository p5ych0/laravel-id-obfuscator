<?php

declare(strict_types=1);

namespace P5ych0\LaravelIdObfuscator\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use P5ych0\IdObfuscator\Exception\InvalidConfiguration;
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;
use P5ych0\LaravelIdObfuscator\ModelProfiles;
use P5ych0\LaravelIdObfuscator\Tests\Fixtures\CustomOrder;
use P5ych0\LaravelIdObfuscator\Tests\TestCase;

final class RegressionTest extends TestCase
{
    public function testTextErrorsReturnTheSpecifiedExitStatus(): void
    {
        self::assertSame(2, Artisan::call('obfuscator:encode', ['profile' => 'orders', 'id' => '0']));
        self::assertSame(2, Artisan::call('obfuscator:decode', ['profile' => 'orders', 'code' => '42']));
        self::assertSame(2, Artisan::call('obfuscator:inspect', ['profile' => 'unknown']));
    }

    public function testDoctorFindsExplicitPrimaryKeysWithSnakeCaseRouteParameters(): void
    {
        Route::middleware('web')->get('/unsafe/{custom_order:order_number}', RegressionRouteController::class);
        $this->getJson('/unsafe/42')->assertOk()->assertExactJson(['key' => 42]);
        self::assertSame(1, Artisan::call('obfuscator:doctor', ['--json' => true]));
    }

    public function testInspectPreservesBigintBoundsAsDecimalStrings(): void
    {
        self::assertSame(0, Artisan::call('obfuscator:inspect', ['profile' => 'orders', '--json' => true]));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame((string) PHP_INT_MAX, $result['max_id']);
        self::assertSame((string) PHP_INT_MAX, $result['version_details'][1]['max_id']);
    }

    public function testDoctorFindsQualifiedExplicitPrimaryKeys(): void
    {
        Route::middleware('web')
            ->get('/unsafe-qualified/{custom_order}', RegressionRouteController::class)
            ->setBindingFields(['custom_order' => 'custom_orders.order_number']);
        $this->getJson('/unsafe-qualified/42')->assertOk()->assertExactJson(['key' => 42]);
        self::assertSame(1, Artisan::call('obfuscator:doctor', ['--json' => true]));
    }

    public function testCustomRouteKeyImplementationIsRejected(): void
    {
        $this->expectException(InvalidConfiguration::class);
        new ModelProfiles(app(Registry::class), [RegressionConflictingRouteKeyModel::class => 'orders']);
    }
}

final class RegressionRouteController
{
    public function __invoke(CustomOrder $customOrder): JsonResponse
    {
        return response()->json(['key' => $customOrder->getKey()]);
    }
}

final class RegressionConflictingRouteKeyModel extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;

    public function getRouteKey(): string
    {
        return '42';
    }
}
