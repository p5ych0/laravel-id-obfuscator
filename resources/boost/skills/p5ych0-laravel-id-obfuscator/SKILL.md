---
name: p5ych0-laravel-id-obfuscator
description: Use p5ych0/laravel-id-obfuscator to add public IDs to Eloquent models, migrate numeric URLs, scope nested route bindings, or validate incoming public IDs.
---

# Laravel ID Obfuscator

## Inspect the application

Read `config/id-obfuscator.php`, routes, model traits and policies first. For a
fresh setup, `php artisan obfuscator:install` creates a versioned profile.
Use `php artisan obfuscator:install --short-url` instead for a new compact profile.
Keep issued compact settings unchanged.

Map each exact model class in `models` to a distinct, configured URL profile.
For public routes add both `HasPublicId` and `UsesPublicRouteKey` from
`P5ych0\LaravelIdObfuscator\Concerns`. Keep numeric primary and foreign keys.
Expose `$order->toPublicId()` in the API resource. The computed `public_id`
is read-only.

## Bind and authorize

For a project with an `orders()` relationship, use both model traits on
`Project` and `Order`. Define the scoped route in `routes/web.php`.

```php
use App\Models\Order;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/orders/{order}', static function (Project $project, Order $order): array {
    Gate::authorize('view', $order);

    return ['id' => $order->toPublicId()];
})->middleware('auth')->scopeBindings()->name('projects.orders.show');
```

Pass both models to `route('projects.orders.show', compact('project', 'order'))`.
Keep tenant scopes. A fresh lookup by order ID would discard the parent constraint.

When migrating existing routes, keep `/orders/{legacyOrderId}` with
`->whereNumber('legacyOrderId')`. Take `string $legacyOrderId` in the handler
and use a tenant-scoped query to find the order by primary key. Give public
links a distinct path such as `/orders/p/{order}`. Authorize both paths.
With the README compact settings, `/orders/157` refers
to order 157 while `/orders/p/157` refers to order 458. Never guess the format
from the digits or fall back to a primary key after decoding fails.

## Validate request data

For format checks without SQL, use `['bail', 'required', 'string', new ValidPublicId(Order::class)]`.
For existence within an already authorized project, use the following rule
instead. Both rules live in `P5ych0\LaravelIdObfuscator\Rules`.

```php
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use P5ych0\LaravelIdObfuscator\Rules\PublicIdExists;

return [
    'order_id' => [
        'bail', 'required', 'string',
        new PublicIdExists(Order::class, static fn (Builder $query): Builder =>
            $query->where('project_id', $project->getKey())),
    ],
];
```

Choose the model in application code. Preserve case and leading zeros.
Authorize the requested action separately.

## Verify the change

Run `php artisan obfuscator:doctor --json` and the application's feature tests.
Cover a generated URL, a malformed code, a wrong parent (404), a denied policy
(403), and an all-digit compact code alongside a legacy numeric URL.
