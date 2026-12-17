# Laravel ID Obfuscator

**Public URLs and API IDs for Eloquent, without replacing your integer keys.**

`p5ych0/laravel-id-obfuscator` connects versioned public identifiers to Laravel
models, routes, validation and Artisan. Your database continues to use ordinary
integer keys. Your application can expose codes such as:

```text
/projects/prj_1_08H8p0LWgFH868/orders/ord_1_0498N2nk5qABTh
```

That URL identifies project **7** and order **42** with the example configuration
below. Laravel still resolves real models, scopes the order through its project
relationship and runs the application's authorization policy.

[Quick start](#quick-start) · [Model behavior](#what-changes-on-a-model) ·
[Routes and access](#routes-and-access) · [Search](#search-by-public-id) ·
[Validation](#validate-input) · [Commands](#artisan-commands) ·
[Format changes](#change-formats-without-breaking-links) · [Development](#development)

## What this package adds

| Application concern | Package behavior |
|---|---|
| Public links | Models generate a computed `public_id`; public route binding decodes it before querying |
| Existing database schema | Primary keys, foreign keys, joins and queue restoration stay numeric |
| Nested resources | The supplied relationship query is preserved for HasMany, BelongsToMany and HasManyThrough |
| Invalid input | Invalid codes produce a route 404 before a target-model query, or a validation error |
| Searching several IDs | Decode the list first, deduplicate keys and issue one constrained query |
| Operating the application | Inspect profiles, check configuration, encode/decode and diagnose route conflicts with Artisan |

Models opt in explicitly. The package creates no tables, columns, routes or global
middleware and does not rewrite every model's JSON. Encoding algorithms live in
`p5ych0/id-obfuscator`; use that package directly when Laravel integration is unnecessary.

> Public identifiers are not permissions, secret tokens or proof of ownership.
> Keep tenant/global scopes and authorization policies. Use signed or random
> tokens for expiring invitations and password resets.

## Requirements and installation

- PHP **8.3+**, 64-bit.
- Laravel **12 or 13** with matching Illuminate component major versions.
- `p5ych0/id-obfuscator:^1.1`, installed automatically.
- Sqids is optional; the default format requires no GMP or BCMath.

After a stable release is published:

```sh
composer require p5ych0/laravel-id-obfuscator:^1.1
php artisan obfuscator:install
```

The current tree is an unpublished release candidate. A project testing the
candidate must configure the supplied Composer repository metadata and allow the
candidate versions of both packages explicitly. No private repository path or
forced development stability is embedded in the package manifest.

Laravel discovers the provider automatically. `obfuscator:install` creates
configuration only when the file is absent. It does not edit `.env`, generate keys
or create migrations. Publishing with `vendor:publish --tag=id-obfuscator-config`
is also supported.

## Quick start

This example assumes existing `projects` and `orders` tables with integer primary
keys and an `orders.project_id` foreign key. No schema conversion is required.

### 1. Map models to profiles

Replace `config/id-obfuscator.php` with:

```php
<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Project;

return [
    'default' => 'orders',
    'profiles' => [
        'orders' => [
            'prefix' => 'ord', 'tag' => 1, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ],
        'projects' => [
            'prefix' => 'prj', 'tag' => 2, 'current' => 1,
            'versions' => [1 => ['driver' => 'radix-f1']],
        ],
        'tickets' => [
            'current' => 1,
            'versions' => [1 => ['driver' => 'serial-f1']],
        ],
    ],
    'models' => [Order::class => 'orders', Project::class => 'projects'],
];
```

A URL profile belongs to one exact model class. Unmapped models do not fall back
to `default`, and subclasses need their own explicit mapping. The shipped default
is one `public` profile with prefix `pub` and an empty model map. The application
replaces the complete `profiles` array; versions are not recursively merged.

### 2. Opt in on the models

`app/Models/Order.php`:

```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;

final class Order extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;
}
```

`app/Models/Project.php`:

```php
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use P5ych0\LaravelIdObfuscator\Concerns\HasPublicId;
use P5ych0\LaravelIdObfuscator\Concerns\UsesPublicRouteKey;

final class Project extends Model
{
    use HasPublicId;
    use UsesPublicRouteKey;

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
```

For existing models, add the traits while retaining their attributes, casts,
relationships, tenant scopes and business-specific configuration.

### 3. Bind a scoped route and authorize the result

In `routes/web.php`:

```php
use App\Http\Controllers\ShowOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/projects/{project}/orders/{order}', ShowOrderController::class)
    ->middleware('auth')
    ->scopeBindings()
    ->name('projects.orders.show');
```

`app/Http/Controllers/ShowOrderController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;

final class ShowOrderController
{
    public function __invoke(Project $project, Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order);
    }
}
```

Register the application's `OrderPolicy` through Laravel's normal policy discovery
or `Gate::policy(Order::class, OrderPolicy::class)`. Its `view` method decides who
may see the resolved order. A code must never be the reason a policy grants access.

### 4. Choose the public API fields

`app/Http/Resources/OrderResource.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->toPublicId(),
            'amount' => $this->resource->amount,
        ];
    }
}
```

The resource returns only reviewed public fields. It does not leak the numeric
primary key or `project_id`. A minimal template is available with
`php artisan vendor:publish --tag=id-obfuscator-resource`.

### 5. Generate a link and check the installation

```php
use App\Models\Order;
use App\Models\Project;

$project = Project::findOrFail(7);
$order = Order::findOrFail(42);
$path = route('projects.orders.show', [
    'project' => $project,
    'order' => $order,
], false);

assert($path === '/projects/prj_1_08H8p0LWgFH868/orders/ord_1_0498N2nk5qABTh');
```

Run `php artisan obfuscator:doctor --schema --json` before enabling the public
route. The schema option detects a conflicting real `public_id` column. Without
`--schema`, doctor does not query the database.

## What changes on a model?

| Operation | Result |
|---|---|
| `$order->getKey()` | Original numeric database key |
| `$order->public_id` | Computed public code; null for a model without a key |
| `$order->toPublicId()` | Public code, or `MissingModelKey` if no key exists |
| `Order::decodePublicId($code)` | Integer key without SQL |
| `$order->getRouteKey()` with both traits | Public code |
| Queue restoration through `SerializesModels` | Original numeric key |

`HasPublicId` adds the accessor and query helpers. `UsesPublicRouteKey` additionally
opts into public route binding and requires `HasPublicId`. A model using only
`HasPublicId` retains its existing routing behavior.

The accessor is read-only; assigning it throws `LogicException`. It is not added
to `$appends` automatically. Database decimal strings are checked for canonical
positive integer syntax and range before conversion. UUID, floating-point,
negative and composite model keys are unsupported.

## Routes and access

- A valid parent/child relationship and allowed policy reach the controller.
- A code for another parent or tenant produces 404 through the existing relation or scope.
- Invalid syntax, a numeric fallback, a wrong profile or unsupported version produces 404 before a target-model query. The parent query may already have run.
- A policy denial after successful binding normally produces 403; applications may deliberately hide existence with 404.
- Standard `missing()` callbacks, explicit `{order:slug}` routes and soft-delete binding behavior remain available. Nested `withTrashed()` uses Laravel's normal relationship handling.

For `{order:public_id}`, use both traits. Do not declare a numeric primary key in
a public route, such as `{order:id}`. Doctor detects visible typed routes with
explicit primary keys, including qualified keys and custom numeric primary-key
names. Dynamic bindings are reported as unchecked and require application review.

Existing `public_id` columns, casts or accessors, custom route-key methods and
Laravel 13's `RouteKey` attribute may conflict with these traits. Doctor and the
model map reject supported detectable conflicts. Keep tenant state in application
queries and policies, never in the package's immutable singleton configuration.

## Search by public ID

```php
use App\Models\Order;

$order = Order::findByPublicId('ord_1_0498N2nk5qABTh');
$required = Order::findByPublicIdOrFail('ord_1_0498N2nk5qABTh');

$orders = Order::query()
    ->where('project_id', 7)
    ->wherePublicIdIn([
        'ord_1_0498N2nk5qABTh',
        'ord_1_0496S2FPF4xW0E',
        'ord_1_0498N2nk5qABTh',
    ])
    ->orderBy('id')
    ->get();
```

The batch query returns IDs 42 and 43 once each if both are accessible through the
existing scopes. It uses one SELECT, not one query per code. SQL determines order.
The core's `decodeMany()` instead preserves input order and duplicate integers.

| Helper | Invalid input / missing record |
|---|---|
| `wherePublicId($code)` | Throws `InvalidCode` before SQL |
| `wherePublicIdIn($codes)` | First invalid list item throws `BatchFailure` before SQL |
| `findByPublicId(?string $code)` | Returns null; null/invalid input performs no query |
| `findByPublicIdOrFail(string $code)` | Throws `ModelNotFoundException` |

Batch queries accept lists of at most 500 codes. An empty list matches no rows.
All methods retain global scopes; configuration and database errors remain visible.

## Validate input

In a Form Request's `rules()` method, use a model class chosen by application code:

```php
use App\Models\Order;
use P5ych0\LaravelIdObfuscator\Rules\ValidPublicId;

return [
    'order_id' => [
        'bail', 'required', 'string', 'max:128',
        new ValidPublicId(Order::class),
    ],
];
```

`ValidPublicId` checks the model's profile and canonical format with zero SQL.
For a lookup constrained to an already-authorized project, use:

```php
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use P5ych0\LaravelIdObfuscator\Rules\PublicIdExists;

$rule = new PublicIdExists(
    Order::class,
    static fn (Builder $query): Builder => $query->where('project_id', $project->getKey()),
);
```

The existence rule performs one `exists()` query only after valid decoding and
preserves global scopes. It does not authorize an action. Use ordinary `required`
and `nullable` rules to control presence. English and Ukrainian messages treat
invalid and inaccessible IDs alike. For arrays, prefer the batch-query API over
one existence rule per item. Never take a model class name from request input.

## Artisan commands

With the quick-start `orders` profile:

```sh
php artisan obfuscator:inspect orders --json
php artisan obfuscator:encode orders 42
php artisan obfuscator:decode orders ord_1_0498N2nk5qABTh --json
php artisan obfuscator:doctor --json
```

| Command | Purpose |
|---|---|
| `install` | Create missing configuration; safe to repeat |
| `inspect` | Display versions, current driver, ID range, alphabet and dependencies |
| `encode` / `decode` | Convert values without querying models |
| `doctor [--schema]` | Validate all configured readers, model mappings, conflicts and visible routes |
| `benchmark orders --count=1000 --json` | Measure and verify one deterministic encode/decode batch |
| `generate-alphabet --base=62` | Generate an alphabet for a standalone core RadixCodec |

All commands support `--json`, which produces one JSON object. IDs and inspect
bounds are decimal strings. Exit codes are **0** for success, **1** for environment
or configuration errors and **2** for invalid arguments or codes. Missing arguments
and invalid options of a selected obfuscator command follow this contract. Native
Artisan command discovery and `--help` remain framework behavior.

Benchmark counts are canonical decimal integers in 1..100000. The dataset starts
with ID 1 and the profile maximum, then uses deterministic steps of 65537. JSON
reports `profile`, `count`, `encode_ms`, `decode_ms` and `peak_bytes`. Times exclude
dataset construction and profile setup; memory includes existing process
allocations. Measurements are local results, not latency guarantees.

Alphabet generation supports bases 32, 58 and 62. It returns a random permutation
of that standard alphabet, with a newline in text mode or `alphabet` and `base` in
JSON. Save the order when using it with a standalone RadixCodec. It does not change
the fixed alphabets of configured URL/serial formats or provide secrecy. Neither
utility modifies configuration or queries a database.

## Use the core through the container or facade

```php
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Facades\Obfuscator;

$number = Obfuscator::profile('tickets')->encode(42);
$code = app(Registry::class)->profile('orders')->encode(42);

assert($number === '25C9-YSQ0-H');
assert($code === 'ord_1_0498N2nk5qABTh');
```

Prefer constructor injection of `Registry` in services. Printed serial profiles
are used explicitly; they are not mapped automatically to HTTP models. The core's
UUIDv8/Base64URL ReferenceCodec API is also separate from Eloquent route binding.

## Change formats without breaking links

1. Add the new reader version to every application node while preserving `current`.
2. Rebuild configuration caches, restart long-running workers and run doctor.
3. After all readers accept both versions, switch the writer by changing `current`.
4. To roll back writing, restore the earlier `current` while retaining both readers.

See [migration and rollback](MIGRATION.md) for dependency and signed-URL details.
No automatic redirect rewrites signed URLs. Re-encoding an ID and redirecting is
an application decision made after checking access and any original signature.

## Development

A source checkout contains PHPUnit/Testbench tests and PHPStan configuration.
Distribution archives contain runtime code, configuration, translations, resource
templates and user documentation; tests, tooling, caches and locks are omitted.

Source development requires a Composer repository providing the matching core
version. In the monorepository, its workspace Composer wrapper provides the local
core override without embedding a sibling path in this package's manifest. Once
dependencies are installed, run in the development container:

```sh
composer test
composer analyse
```

Tests use in-memory SQLite by default. PostgreSQL tests drop and recreate fixture
tables and refuse any database name other than `obfuscator_test`. Use only a
dedicated disposable test database; never application data. PHPStan includes
concrete fixture models to analyze the traits.

The source suite covers nested relationships, tenant isolation, policies,
soft-deleted records, query counts, queues, BIGINT boundaries, commands and format
rollout/rollback. A separate consumer check verifies Composer discovery and actual
configuration/route caches. Hosted CI and production application behavior require
their own verification.

Public API changes follow SemVer. Any change to an issued code requires a new
format version even in a Composer patch. Old Laracrypt formats and APIs are outside
scope. See [the changelog](CHANGELOG.md).
