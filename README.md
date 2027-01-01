# Laravel ID Obfuscator

[![Tests](https://github.com/p5ych0/laravel-id-obfuscator/actions/workflows/tests.yml/badge.svg)](https://github.com/p5ych0/laravel-id-obfuscator/actions/workflows/tests.yml)
[![Verified line coverage](https://img.shields.io/badge/verified_line_coverage-95.01%25-brightgreen)](#tests-and-coverage)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20)](https://laravel.com/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

**Use short public IDs in Laravel URLs while keeping integer keys in Eloquent.**

The [scoped route example](#3-bind-a-scoped-route-and-authorize-the-result) encodes both the parent project and its order.

```text
Project 7, order 42
→ /projects/qvj/orders/E09
```

Laravel resolves the order through the project’s relationship. If order `42` belongs to project `7`, requesting it under project `8` returns a 404. Your policy still controls who can view the order.

[Quick start](#quick-start) · [Laravel Boost](#laravel-boost-optional) · [Versioned URLs](#versioned-model-urls) · [Packagist](https://packagist.org/packages/p5ych0/laravel-id-obfuscator) · [PHP core](https://github.com/p5ych0/id-obfuscator)

## Requirements and installation

**Laravel 12 or 13 · 64-bit PHP 8.3+**. Composer installs the PHP core automatically.

```sh
composer require p5ych0/laravel-id-obfuscator:^1.3
```

> **Migrating existing links?** In this example the compact code `157` resolves to order `458`. Keep legacy URLs such as `/orders/157` separate from public links such as `/orders/p/157`. The route selects the profile because compact codes carry no type or version. Preserve case and leading zeros.

Laravel discovers the provider automatically. Choose **one** setup below for a fresh application. Both preserve an existing `config/id-obfuscator.php`. Running the other command later cannot switch formats. Neither edits `.env`, generates keys or creates migrations. The default template is also available through `vendor:publish --tag=id-obfuscator-config`.

### Option 1. Versioned links

```sh
php artisan obfuscator:install
php artisan obfuscator:encode public 42
```

The `public` profile uses `radix-f1`, prefix `pub`, tag 1 and version 1.
Order 42 becomes `pub_1_0492SWh6owAfZT`. The example `ord_1_0498N2nk5qABTh`
belongs to the separate [orders profile](#versioned-model-urls) with prefix `ord`.

### Option 2. Compact links and printed tickets

Use a readable application `.env` file with the [settings below](#install-configuration-from-env)
or omit those variables for the defaults. **Some compact codes are all digits.**
Keep old numeric links on their own path.

```sh
php artisan obfuscator:install --from-env
php artisan obfuscator:encode public 42
```

With the defaults, `public` uses `short-url` and returns `E09`. The separate
`tickets` profile uses `serial-feistel` and generates `DAP 3146072` for ID 42.
For a cached application, rebuild the configuration cache after installation
and again after editing the model map, before checking the result.

### Bind an order in either setup

Both installers leave the model map empty. In `config/id-obfuscator.php` keep
the generated profiles and set the `models` entry to
`'models' => [App\Models\Order::class => 'public'],`. Use both traits on
[the Order model](#2-opt-in-on-the-models). For an application with an existing
order 42 and a registered `OrderPolicy`, add this route in `routes/web.php`.

```php
use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Route::get('/orders/p/{order}', static function (Order $order): array {
    Gate::authorize('view', $order);

    return ['id' => $order->toPublicId()];
})->middleware('auth')->name('orders.public');
```

Generate a relative URL from the model in your application.

```php
use App\Models\Order;

$order = Order::findOrFail(42);
$path = route('orders.public', ['order' => $order], false);
assert($path === '/orders/p/' . $order->toPublicId());
```

The paths are `/orders/p/pub_1_0492SWh6owAfZT` and `/orders/p/E09` respectively.
Keep tenant scopes and policy checks in both cases. Obfuscation grants no access.
See [one-time installer options](#one-time-installer-options) for the new options in 1.2.0.

## Laravel Boost (optional)

Since 1.3.0 the adapter ships [guidelines](resources/boost/guidelines/core.blade.php)
and the [`p5ych0-laravel-id-obfuscator` skill](resources/boost/skills/p5ych0-laravel-id-obfuscator/SKILL.md)
for [Laravel Boost](https://laravel.com/docs/boost). The adapter works without Boost.

To set up Boost in your application, run these commands and select the package
guidelines and skill when prompted.

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Already using Boost? Run `php artisan boost:update` interactively after upgrading
the adapter. If `php artisan help boost:update` lists `--discover`, you can run
`php artisan boost:update --discover` to include new resources. Rerun
`php artisan boost:install` to change your selection.

Try this prompt in your coding agent.

> Use p5ych0-laravel-id-obfuscator to add public links for orders nested under
> projects. Keep /orders/157 working for the original order. Test that an order
> under the wrong project returns 404 and a denied policy returns 403.

## Overview

`p5ych0/laravel-id-obfuscator` connects compact and versioned public identifiers to Laravel
models, routes, validation and Artisan. Your database continues to use ordinary
integer keys. Your application can expose codes such as:

```text
/projects/qvj/orders/E09
```

That URL identifies project **7** and order **42** with the scoped example configuration
below. Laravel still resolves real models, scopes the order through its project
relationship and runs the application's authorization policy.

[Quick start](#quick-start) · [Choose a format](#choose-a-format-for-real-work) ·
[Model behavior](#what-changes-on-a-model) ·
[Routes and access](#routes-and-access) · [Search](#search-by-public-id) ·
[Validation](#validate-input) · [Commands](#artisan-commands) · [Printed numbers](#printed-serial-numbers) ·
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

## Quick start

Imagine a project dashboard where a customer opens order 42 belonging to project
7. This example assumes existing `projects` and `orders` tables with integer
primary keys and an `orders.project_id` foreign key. No schema conversion is
required. It gives the customer a compact link and keeps the application's
relationship checks and policy in control of access.

### 1. Map models to profiles

For this separate example, start with a fresh application before issuing any links.
Set `config/id-obfuscator.php` to the following configuration.

```php
<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Project;

$compactUrl = [
    'driver' => 'short-url',
    'alphabet' => 'CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i',
    'multiplier' => 47,
    'offset' => 2341,
];

return [
    'default' => 'orders',
    'profiles' => [
        'orders' => [
            'current' => 1,
            'versions' => [1 => $compactUrl],
        ],
        'projects' => [
            'current' => 1,
            'versions' => [1 => $compactUrl],
        ],
        'tickets' => [
            'current' => 1,
            'versions' => [1 => [
                'driver' => 'serial-feistel',
                'key' => 0xDC1FA093, 'mask' => 0x3FFFF, 'letters' => true,
                'letter_count' => 3, 'digit_count' => 7,
            ]],
        ],
    ],
    'models' => [Order::class => 'orders', Project::class => 'projects'],
];
```

A URL profile belongs to one exact model class. Unmapped models do not fall back
to `default`, and subclasses need their own explicit mapping. Two profiles may
share compact settings: order 42 and project 42 then both have code `E09`. The
`/orders/` or `/projects/` route supplies the model context; a bare compact code
does not identify its model or profile. With these compact parameters, the valid
ID range is **1..196241958230952626** on 64-bit PHP. Code length grows with the
encoded value; `E09` is an example, not a promise that every ID uses three symbols.

The plain `obfuscator:install` template starts with one versioned `public` profile
with prefix `pub`; `--from-env` creates the compact/Feistel configuration described
above. Both leave the model map empty. The application replaces the complete
`profiles` array; versions are not recursively merged.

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

assert($path === '/projects/qvj/orders/E09');
```

The wrong parent must fail. Project 8 has code `uw0`, so
`/projects/uw0/orders/E09` returns 404 when order 42 belongs to project 7.
A policy can still deny access to the correctly scoped order.

Run `php artisan obfuscator:doctor --schema --json` before enabling the public
route. The schema option detects a conflicting real `public_id` column. Without
`--schema`, doctor does not query the database.

## One-time installer options

**New in 1.2.0.** These options are absent from 1.1.0. Use each example
in a separate fresh application without `config/id-obfuscator.php`. The existing
template and [environment installer](#install-configuration-from-env) still work
without these options.

`--short-url` creates just `public` (version 1) with an empty model map. The
installer ignores `OBFUSCATOR_*` and `FEISTEL_*` and needs no environment file in
this mode. Its defaults are the 43-character alphabet below, 47 and 2341.
`--from-env` also creates `tickets`. A CLI value overrides only its corresponding
compact setting. The file must still parse and Feistel options must be valid.
Choose exactly one of these modes when supplying compact options.

For a manual choice, the following settings give `42 → p8b → 42`.

```sh
php artisan obfuscator:install --short-url --alphabet='0123456789abcdefghijklmnopqrstuvwxyz' --multiplier=53 --offset=2371
```

> **Warning. Generated compact codes can still look like numeric IDs.**
> Keep old numeric paths separate. Shuffling and prime numbers offer no
> cryptographic protection. Generate once, back up the complete file and deploy
> the identical configuration to every node. If the file is lost after issuing
> links, restore the original settings from backup. Never regenerate them.

Each of the following commands is an independent example. The first shuffles the
default alphabet and chooses both numbers. The second shuffles a custom alphabet
and keeps a zero offset. The last imports the environment and replaces only the offset.

```sh
php artisan obfuscator:install --short-url --shuffle-alphabet --multiplier=prime --offset=prime --json
php artisan obfuscator:install --short-url --alphabet='abcXYZ019_-' --shuffle-alphabet --multiplier=prime --offset=0
php artisan obfuscator:install --from-env --offset=prime
```

- `--alphabet` keeps the exact order of 2..64 unique ASCII letters, digits, `_`
  or `-`. `--shuffle-alphabet` shuffles only the selected set, once.
- `--multiplier` accepts positive canonical decimal integers. `--offset` accepts
  nonnegative ones, including `0`. Omit signs, spaces and extra leading zeros.
  Manual numbers may be composite and may share a divisor with the base.
- The CLI-only value `prime` independently selects a uniform prime in 17..47
  coprime to the alphabet length for the multiplier, or in 1009..2341 for the
  offset. For base 43, automatic selection excludes 43. A draw may match a default.
- Ensure `offset <= PHP_INT_MAX - multiplier`. The maximum ID is
  `intdiv(PHP_INT_MAX - offset, multiplier)`. A larger manual multiplier can reduce
  this range. With both numbers generated, the maximum is at least
  `196241958230952626` on 64-bit PHP. For the same base and ID the code will be no
  longer than with 47 and 2341, because neither generated number exceeds its default.

The file stores the literal alphabet and two integers. Repeating installation
preserves that file without drawing new values. Rebuild cached configuration with
`php artisan config:cache` after installation and restart long-running workers.

## Install configuration from .env

For an application that keeps its short-URL alphabet and Feistel settings in
`.env`, use the environment installer with the original setting names:

```dotenv
OBFUSCATOR_CHARS="CB1Aqayku37HspzE8olFgmxvjhdDw04962frcnbet5i"
OBFUSCATOR_SIMPLE=47
OBFUSCATOR_ADD=2341
FEISTEL_KEY=0xDC1FA093
FEISTEL_MASK=0x3FFFF
FEISTEL_MODE=true
FEISTEL_LETTER_COUNT=3
FEISTEL_DIGIT_COUNT=7
```

Compact codes can consist entirely of digits. Keep legacy numeric routes separate.

```sh
php artisan obfuscator:install --from-env --json
```

The command creates `config/id-obfuscator.php` with a `public` short-URL profile,
a `tickets` Feistel profile and an empty model map. Map application models
explicitly before enabling route binding. With these defaults, ID 42 becomes
`E09` for the compact URL or `DAP 3146072` for the printed serial. Both this
installer and the manual quick start select the configurable `serial-feistel`
driver for printed tickets.

| Environment setting | Meaning |
|---|---|
| `OBFUSCATOR_CHARS` | Ordered, unique URL-safe alphabet |
| `OBFUSCATOR_SIMPLE` | Positive integer multiplier for the short URL |
| `OBFUSCATOR_ADD` | Nonnegative integer offset for the short URL |
| `FEISTEL_KEY` | Unsigned 32-bit Feistel key, subject to the mask's minimum |
| `FEISTEL_MASK` | Consecutive low one bits; must fit the selected printed layout; if omitted, the table below selects a safe default |
| `FEISTEL_MODE` | `true` for letters and digits; `false` for fixed-width decimal output |
| `FEISTEL_LETTER_COUNT` | `2` or `3`; default `3` |
| `FEISTEL_DIGIT_COUNT` | `6` or `7`; default `7` |

When letter mode is enabled and `FEISTEL_MASK` is absent, installation selects the
largest supported Feistel mask whose entire output domain fits the chosen layout:

| Layout | Default mask | Maximum positive ID | ID 42 with the default key |
|---|---|---:|---|
| `AA 999999` | `0x3FFF` | 268435455 | `IF 475096` |
| `AA 9999999` | `0xFFFF` | 4294967295 | `CI 5836012` |
| `AAA 999999` | `0x1FFFF` | 17179869183 | `KJA 787919` |
| `AAA 9999999` | `0x3FFFF` | 68719476735 | `DAP 3146072` |

An explicit mask is never silently reduced. An oversized mask fails installation
without creating a partial configuration. For a new installation, choosing two
letters and six digits while omitting the mask is enough to select the first row.
In numeric mode, the default mask remains `0x3FFFF`; letter/digit counts are
validated but do not control the numeric output width.

With the updated installer, `php artisan obfuscator:install --from-env --env=staging --json`
selects `.env.staging` with or without a configuration cache. Laravel's
[environment selection](https://laravel.com/docs/13.x/configuration#additional-environment-files)
also honors an external `APP_ENV` and falls back to the application file if
the matching variant is absent. Use a single environment name without a path.
An ambiguous selector or unreadable source stops installation. Rebuild a
previous cache with `php artisan config:cache` after installing.

The application-selected environment file is required, including when Laravel
configuration is cached. Supported process values take precedence in this order:
`getenv()`, `$_SERVER`, `$_ENV`, then the file, then the defaults shown above.
Missing individual settings use defaults. The file supports normal dotenv quoting
and interpolation using that same process precedence, then earlier file entries.
Referenced external variables can supply a value, but only the eight supported
settings are written to configuration. Key and mask accept decimal or `0x`
hexadecimal integers; multiplier, offset and the two counts use canonical decimal integers.
Mode accepts `true`, `false`, `(true)`, `(false)`, `1` or `0`.

The result is a validated snapshot of literal values, so later `.env` edits do
not silently change issued codes. The command never modifies `.env`, imports
unrelated settings, prints parameter values, or overwrites an existing config.
Invalid input leaves no partial configuration. After installing, rebuild an
existing configuration cache and restart long-running workers. To change settings
later, review a separate profile or migration first; do not replace parameters
for codes already issued.

## Choose a format for real work

The examples below use the exact settings shown here and in the
[core package's examples](https://github.com/p5ych0/id-obfuscator#choose-a-format).
Formats are separate contracts, even when their printed layouts look alike.

| Real situation | Format or API | Exact example | Where to use it |
|---|---|---|---|
| Send a customer an order link in an SMS | `short-url` | `/orders/E09` for order 42 | A model profile when the route already supplies its type; the quick start uses the original alphabet, multiplier 47 and offset 2341 |
| Support staff copy codes between tools handling several resource types | `radix-f1` | `ord_1_0498N2nk5qABTh` for order 42 | A model profile with its own prefix, tag and version marker; no optional dependencies |
| An existing versioned API needs a shorter identifier | `sqids` | `ord_2_cYuiauwM` for order 42 | A versioned model profile, with Sqids dependencies and reader-first rollout |
| Print a repair-job number on a paper receipt | `serial-feistel` | `DAP 3146072` for job 42 with the quick-start settings | Explicit service/facade calls; your key/mask and a choice of two/three letters with six/seven digits |
| Warehouses agree on a Feistel key and a bounded number range | `serial-feistel`, `letters: true` | `DAP 3146072` for item 42 | Explicit serial profile; all systems must retain the same key, mask and counts |
| Retain an existing fixed full-capacity printed format | `serial-a3d7` | `AXQ 2227521` for job 42 | Optional fixed mapping without a configurable key; all 175760000000 combinations of `AAA 9999999` |
| A machine interface accepts only decimal text | `serial-feistel`, `letters: false` | `20433146072` for item 42 | Explicit serial profile; fixed-width decimal strings, preserving leading zeros |
| A customer reads a warranty number to support by phone | `serial-f1` | `25C9-YSQ0-H` for warranty 42 | Explicit serial profile with a checksum and opt-in human-input normalization |
| Export a counter in a shorter base | `RadixCodec` | Base32 `1A`, Base58 `j`, Base62 `g` for 42 | A standalone core codec; plain conversion, without scrambling or model binding |
| Save one report selector containing tenant, report and revision | `SqidsSequenceCodec` | `[1, 2, 3]` becomes `86Rf07` | A standalone core codec; the application defines the meaning of each position |
| Send an inventory reference to a partner's UUID field | `UuidV8Codec` | `1018185f-6430-8c93-acee-01fffffff403` | A standalone core codec carrying ID 42, tag 1, value -12 and flags 3 |
| Carry that same reference in a compact JSON field | `Base64UrlCodec` | `EBgYX2QwjJOs7gH____0Aw` | The same reference bytes in 22 URL-safe characters; explicit integration code |

Start with `short-url` for small links whose route identifies the model. Choose a
versioned URL profile when copied codes need their own type/version markers or
when one profile must read multiple format versions. Choose a printed layout
separately from the model's URL format. Printed serials and structured references
are not model route profiles.

### Compact codes, typos and decoder selection

For one unchanged configuration, different supported IDs never share a compact
code. The code has no checksum or embedded model/version: with the quick-start
settings, `E09` identifies order 42, but the one-character typo `t09` identifies
order 59. If order 59 exists and passes the route scopes and policy, the binding
succeeds. A format or existence rule cannot recover the user's intended order.

Keep the alphabet, multiplier and offset unchanged, preserve letter case, and
select each profile from the route or trusted application context. With the same
alphabet/multiplier but offset 2388, `E09` decodes to 41. Never try several
decoders until one succeeds, lowercase a code or treat numeric text as a raw-ID
fallback. Invalid syntax is rejected before a target-model query; an accepted
typo can still query a different record.

Keep tenant scopes and authorization policies. For manual input, consider the
checksummed printed format or a confirmation step. For secret or authenticated
links, use random or signed tokens. The core
[compact format contract](https://github.com/p5ych0/id-obfuscator/blob/main/docs/SHORT-URL-FORMAT.md#uniqueness-and-decoding-mistakes)
explains the uniqueness proof, strict parsing and configuration boundaries.

### Versioned model URLs

Both `radix-f1` and `sqids` use the same Laravel traits, query helpers and validation
rules as the compact quick start. The profile definition determines the wire
format. This standalone preview shows an alternative `orders` profile to place in
`config/id-obfuscator.php`; do not add these versions to the compact profile:

```php
use P5ych0\IdObfuscator\Registry;

$versioned = Registry::fromArray([
    'default' => 'orders',
    'profiles' => ['orders' => [
        'prefix' => 'ord', 'tag' => 1, 'current' => 1,
        'versions' => [
            1 => ['driver' => 'radix-f1'],
            2 => ['driver' => 'sqids', 'min_length' => 8, 'blocklist' => []],
        ],
    ]],
]);

assert($versioned->profile()->encode(42) === 'ord_1_0498N2nk5qABTh');
assert($versioned->profile()->decode('ord_2_cYuiauwM') === 42);
```

For diagnosis use `decode()` and catch `NonCanonicalCode`. If `getPrevious()`
returns an `EncodingFailure`, inspect its own `getPrevious()`. In the updated
core, an internal `P5ych0\IdObfuscator\Bridge\Sqids\BlocklistMatchFailure` carries the PCRE error
number in `getCode()`. Exhausted candidates retain the upstream
`InvalidArgumentException`. A plain canonical mismatch has no encoding cause.
`tryDecode()` discards this distinction. Keep codes and patterns out of logs.
Changing the outer exception would require a future major release.

Sqids requires `sqids/sqids:~0.5.0`, mbstring, and GMP or BCMath in every HTTP, CLI
and worker runtime. Omit version 2 for a dependency-free `radix-f1` profile.
After every reader accepts both versions, `current: 2` writes
`ord_2_cYuiauwM` while retaining the version-1 reader. Changing to this profile in
an application already issuing compact codes needs an explicit migration; see
[migration and rollback](MIGRATION.md).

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
- Malformed or noncanonical codes and unsupported versions produce 404 before a target-model query. The parent query may already have run.
- Versioned URL codes reject a wrong profile marker. Compact codes have no marker, so the route-selected model/profile supplies their meaning. Shared compact settings can decode the same code for different models.
- There is no fallback that treats an undecodable code as a numeric database key.
- A policy denial after successful binding normally produces 403; applications may deliberately hide existence with 404.
- Standard `missing()` callbacks, explicit `{order:slug}` routes and soft-delete binding behavior remain available. Nested `withTrashed()` uses Laravel's normal relationship handling.

For `{order:public_id}`, use both traits. Do not declare a numeric primary key in
a public route, such as `{order:id}`. Doctor detects visible typed routes with
explicit primary keys, including qualified keys and custom numeric primary-key
names. In the updated adapter, a mapped model with only `HasPublicId` and a
standard `{order:public_id}` binding fails doctor. Custom binding callbacks and
overridden resolvers appear in `unchecked_bindings` for application review.
Doctor never invokes them.

Existing `public_id` columns, casts or accessors, custom route-key methods and
Laravel 13's `RouteKey` attribute may conflict with these traits. Doctor and the
model map reject supported detectable conflicts. Keep tenant state in application
queries and policies, never in the package's immutable singleton configuration.

### Long-running Octane workers

Each worker can share the immutable registry and model map. Keep the mappings
and profile settings fixed across requests. Resolve the current user and tenant
when applying a query scope or policy. Do not store a request, model instance,
builder or a rule that closes over request data in a singleton. After updating
configuration, rebuild the cache and reload every worker before serving links
that depend on the change.

## Search by public ID

For a support screen that accepts a copied order code, `findByPublicId()` returns
the scoped model or null. For a customer selecting several orders in project 7,
decode and constrain the whole selection in one query:

```php
use App\Models\Order;

$order = Order::findByPublicId('E09');
$required = Order::findByPublicIdOrFail('E09');

$orders = Order::query()
    ->where('project_id', 7)
    ->wherePublicIdIn([
        'E09',
        'Ffc',
        'E09',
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

For a refund form receiving `order_id: "E09"`, first validate the expected model's
format. In the Form Request's `rules()` method, use a model class chosen by
application code:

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
For the same refund form to require an existing order in an already-authorized
project, use:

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
preserves global scopes. The callback adds a grouped set of `where`/`orWhere`
predicates, ANDed with the decoded primary key. For example, allowing either of
two projects still checks the supplied order; another matching order cannot make
a missing or disallowed ID pass. It does not authorize an action. Use ordinary `required`
and `nullable` rules to control presence. English and Ukrainian messages treat
invalid and inaccessible IDs alike. For arrays, prefer the batch-query API over
one existence rule per item. Never take a model class name from request input.

## Artisan commands

With the quick-start `orders` profile:

```sh
php artisan obfuscator:inspect orders --json
php artisan obfuscator:encode orders 42
php artisan obfuscator:decode orders E09 --json
php artisan obfuscator:doctor --json
```

| Command | Purpose |
|---|---|
| `install [--from-env \| --short-url]` | Create missing configuration from the template or a validated environment snapshot. See [one-time options](#one-time-installer-options) in 1.2.0 |
| `inspect` | Display versions, current driver, ID range, alphabet and dependencies |
| `encode` / `decode` | Convert values without querying models |
| `doctor [--schema]` | Validate all configured readers, model mappings, conflicts and visible routes |
| `benchmark orders --count=1000 --json` | Measure and verify one deterministic encode/decode batch |
| `generate-alphabet --base=62` | Generate an alphabet for a new compact profile or standalone core RadixCodec |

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
JSON. For a fresh compact installation, save it as `OBFUSCATOR_CHARS` before
running `obfuscator:install --from-env`, or use it with a standalone `RadixCodec`.
Preserve the exact alphabet order once codes have been issued; generating a new
order is not a migration or a secrecy guarantee. The command does not change
configuration. Neither utility queries a database.

## Printed serial numbers

A repair shop can expose a compact URL in its dashboard and print a separate job
number on a receipt. The quick-start `tickets` profile uses your configurable
Feistel key and mask. Its default layout is three uppercase Latin letters, one
ASCII space and seven decimal digits, including leading zeros:

```php
use P5ych0\IdObfuscator\Registry;
use P5ych0\LaravelIdObfuscator\Facades\Obfuscator;

$number = Obfuscator::profile('tickets')->encode(42);
$code = app(Registry::class)->profile('orders')->encode(42);

assert($number === 'DAP 3146072');
assert(Obfuscator::profile('tickets')->decode($number) === 42);
assert($code === 'E09');
assert(app(Registry::class)->describe('tickets')['max_id'] === 68719476735);
```

### Choose the printed layout for your workflow

Use two letters and six digits for a small repair receipt, or three letters and
seven digits for a larger inventory. Select the counts explicitly in the profile
or through the environment installer. The width and capacity table in
[environment installation](#install-configuration-from-env) gives all four choices.

For a **fresh installation that has not issued numbers**, these settings select
`AA 999999`; omit `FEISTEL_MASK` so the installer chooses `0x3FFF`:

```dotenv
FEISTEL_KEY=0xDC1FA093
FEISTEL_MODE=true
FEISTEL_LETTER_COUNT=2
FEISTEL_DIGIT_COUNT=6
```

Applications that share serials must agree on the key, mask, mode and both counts.
The mask controls the integer range, while the counts control presentation.
Smaller masks are accepted; an oversized mask is rejected instead of shortening,
wrapping or truncating the number. `obfuscator:inspect tickets --json` reports the
actual layout and maximum ID. Leading zeros are always retained.

Within **one fixed configuration**, different supported IDs produce different
serials: the Feistel mapping is reversible, the formatter is one-to-one, and the
entire permutation domain must fit the layout. Different keys or configurations
are not separate namespaces and may produce the same text. The codec does not
allocate IDs; the application's record IDs must already be unique.

Decoding is strict. Letter case, one ASCII space and exact widths are required.
There is no checksum, so a mistyped code can identify another valid ID. There is
also no embedded version or profile marker. Select the profile from the document
or workflow; do not try multiple decoders until one accepts the text.

### Use decimal text for a machine interface

With `FEISTEL_MODE=false` in a fresh installation, ID 42 with the default key and
mask becomes `20433146072`. Keep the result as a string: numeric mode has fixed
width and can contain leading zeros. Its width follows the mask, not
`FEISTEL_LETTER_COUNT` or `FEISTEL_DIGIT_COUNT`. Numeric mode accepts 2..31 mask
bits; letter mode additionally requires the whole domain to fit its chosen layout.

Keep key, mask, mode and both counts immutable once numbers are issued. Only one
`serial-feistel` profile is allowed per registry, with fixed version `1`. Changing
a width is a format migration, even when the key stays the same. A new layout
needs explicitly selected context while old documents retain their old decoder.
The published RC2 default three-letter/seven-digit values remain unchanged when
the new counts are omitted or explicitly set to `3` and `7`.

### Optional fixed full-capacity format

The separate `serial-a3d7` driver remains available for applications already using
its fixed mapping, or deliberately choosing all `175760000000` combinations of
`AAA 9999999` without a configurable key:

```php
use P5ych0\IdObfuscator\Registry;

$fixed = Registry::fromArray([
    'default' => 'fixed_tickets',
    'profiles' => ['fixed_tickets' => [
        'current' => 1,
        'versions' => [1 => ['driver' => 'serial-a3d7']],
    ]],
])->profile();

assert($fixed->encode(42) === 'AXQ 2227521');
assert($fixed->decode('AXQ 2227521') === 42);
```

It is a different permutation with the same three-letter/seven-digit appearance,
not a keyless mode of `serial-feistel`. Its mapping is identical across
installations. It also has no checksum and uses one fixed version `1`. Existing
numbers must keep their original driver; appearance alone cannot identify it.

### Read a warranty number over the phone

Choose `serial-f1` when detecting typing mistakes matters more than the
three-letter layout. This core example can be used in a Laravel service; configure
its profile under `config/id-obfuscator.php` to access it through the facade:

```php
use P5ych0\IdObfuscator\Format\SerialInput;
use P5ych0\IdObfuscator\Registry;

$warranties = Registry::fromArray([
    'default' => 'warranties',
    'profiles' => ['warranties' => [
        'current' => 1,
        'versions' => [1 => ['driver' => 'serial-f1']],
    ]],
])->profile();

assert($warranties->encode(42) === '25C9-YSQ0-H');
assert($warranties->tryDecode('25c9 ysqo h') === null);
assert($warranties->decode(SerialInput::normalize('25c9 ysqo h')) === 42);
```

In `XXXX-XXXX-C`, the eight `X` positions carry Base32 data including the
version. The final `C` is a single check symbol from the 37-character check
alphabet. For example, in `23AK-F0ST-$` for ID 8, `$` is the check symbol.
The updated core describes these sets separately as `alphabet` and
`check_alphabet` at the top level and in each `version_details` entry.

The domain is **1..68719476735**. Normalization explicitly handles ASCII spaces,
hyphens, letter case and O/I/L ambiguities before checksum validation. It applies
only to `serial-f1`; neither URL codes nor three-letter serials are normalized.
Checksums detect entry mistakes, not deliberate modification. Serial slots must
remain unique and cannot be reused for issued numbers.

Prefer constructor injection of `Registry` in services. Serial profiles are
selected explicitly and are not mapped to HTTP models; retain the model's URL
profile for route binding, scoped queries and model-based validation rules.

## Standalone core APIs in a Laravel service

These APIs are available through the installed core dependency. They are separate
from model profiles and do not participate in `HasPublicId`, route binding or
`ValidPublicId`.

### Carry an inventory reference to another system

Suppose a partner accepts a UUID field for item 42, and the integration also
carries an application-defined type tag `1`, a stock adjustment `-12` and flags
`3`. Create a structured reference explicitly:

```php
use P5ych0\IdObfuscator\Contracts\Reference;
use P5ych0\IdObfuscator\Reference\Base64UrlCodec;
use P5ych0\IdObfuscator\Reference\UuidV8Codec;

$reference = new Reference(id: 42, tag: 1, value: -12, flags: 3);
$uuid = (new UuidV8Codec())->encode($reference);
$compact = (new Base64UrlCodec())->encode($reference);
$decoded = (new UuidV8Codec())->decode($uuid);

assert($uuid === '1018185f-6430-8c93-acee-01fffffff403');
assert($compact === 'EBgYX2QwjJOs7gH____0Aw');
assert($decoded->id === 42 && $decoded->value === -12);
```

Use the UUID for the partner's UUID column, or the 22-character Base64URL form for
a compact JSON reference. They carry the same sixteen bytes. Tag is 1..255, flags
are 0..255, and value is null or a signed 32-bit integer; null and zero remain
distinct. Metadata is readable and unauthenticated, so verify business values
against trusted data. A codec does not interpret the tag, select an Eloquent model
or authorize access. An incoming integration endpoint must decode explicitly,
validate the expected tag, query the correct model with its scopes and apply the
application's policy. Do not put a Reference codec into a model's profile.

### Compact a counter or a multi-part report selector

For an internal export that only needs base conversion:

```php
use P5ych0\IdObfuscator\Radix\RadixCodec;

assert(RadixCodec::base32()->encode(42) === '1A');
assert(RadixCodec::base58()->encode(42) === 'j');
assert(RadixCodec::base62()->encode(42) === 'g');
assert(RadixCodec::base62()->decode('g') === 42);
```

`RadixCodec` accepts 0..PHP_INT_MAX and does not scramble values or add a type
marker. For a saved report whose positions mean tenant 1, report 2 and revision 3,
use the optional Sqids sequence codec instead:

```php
use P5ych0\IdObfuscator\Bridge\Sqids\SqidsSequenceCodec;

$selector = new SqidsSequenceCodec(minLength: 0, blocklist: []);
assert($selector->encode(1, 2, 3) === '86Rf07');
assert($selector->decode('86Rf07') === [1, 2, 3]);
```

It accepts 1..8 nonnegative integers and uses the Sqids dependencies described
above. Decode the positions explicitly and verify tenant access before running
the report. This produces one code for the whole tuple; a profile's `encodeMany()`
produces one independent code per ID. See the
[core API examples](https://github.com/p5ych0/id-obfuscator#everyday-operations)
for conversion, batch and error-handling details.

## Change formats without breaking links

For versioned URL profiles (`radix-f1`/`sqids`) and checksummed serial profiles,
use a reader-first rollout:

1. Add the new reader version to every application node while preserving `current`.
2. Rebuild configuration caches, restart long-running workers and run doctor.
3. After all readers accept both versions, switch the writer by changing `current`.
4. To roll back writing, restore the earlier `current` while retaining both readers.

Bare `short-url`, `serial-a3d7` and `serial-feistel` profiles have only version `1`
and cannot carry mixed reader versions. Their parameters must remain immutable
once codes are issued. Select a new format through an explicit application route
or workflow boundary, keeping the old decoder available for existing codes.

See [migration and rollback](MIGRATION.md) for examples, environment snapshots,
restored original algorithms and dependency details. No automatic redirect
rewrites signed URLs. Check the original signature and authorization before an
application-directed redirect.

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

### Tests and coverage

Measured locally for **1.2.0** on **2026-12-18**, with PHP 8.5.13, PCOV 1.0.12 and PHPUnit 11.5.58:

| Metric | Result |
|---|---|
| PHPUnit tests | 144 passing |
| Assertions | 1,396 |
| Line coverage | 95.01% (438/461) |
| Coverage scope | All 24 PHP source files in `src/`; no vendor, core or test files |

These measurements include all four Feistel layouts, grouped existence
constraints and blocked-Sqids validation/404 regressions. The coverage badge records
this measured source snapshot; the Tests badge shows
live public CI status for the repository's current revision. The independent
adapter build resolves its stable core from Packagist.
PCOV measures line coverage, not branch or path coverage.

In the monorepository, run the optional coverage container:

```sh
docker compose --profile coverage run --build --rm php-coverage
```

Reports are written to `build/coverage/laravel-id-obfuscator/`: HTML, Clover, JUnit
and text. The coverage workflow publishes these report formats as artifacts
retained for 14 days and adds a test/coverage run summary. Open the Tests badge
to inspect the exact commit and results of a hosted run.

Public API changes follow SemVer. Versioned formats need a new reader version
when issued codes change; unmarked formats need a separately selected route or
workflow. The original compact and numeric Feistel algorithms are restored with
explicit settings, but the old Laracrypt API and floating-point defects are not
preserved. See [the changelog](CHANGELOG.md).
