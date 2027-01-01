# Changelog

## 1.3.0 - 2027-01-01

- Ship optional Laravel Boost guidelines and the `p5ych0-laravel-id-obfuscator`
  skill for scoped bindings, validation and migrations from numeric URLs.
- Document how to discover the resources in a Laravel application and test Blade
  rendering and skill metadata. Runtime behavior and dependencies are unchanged.

## 1.2.0 - 2026-12-18

- Document the two installation paths, numeric-looking compact codes and scoped routes.
  Update Composer metadata.
- Detect standard binding to a computed `public_id` without `UsesPublicRouteKey`.
  Report custom resolvers as unchecked without calling them.
- Respect a selected environment file when configuration is cached.
- Support `install --short-url` and one-time compact overrides, shuffling and
  prime selection for new installations. Preserve existing snapshots.
- Verify Sqids runtime failure handling and forward serial metadata from the installed core.
- Exercise Octane worker isolation with warm profile singletons on Laravel 12 and 13.

## 1.1.0 - 2026-12-18

- Publish the first stable release and require the stable core `^1.1`.
- Group existence-rule predicates so `orWhere` cannot validate a different record.
- Verify blocked Sqids input produces validation failure or route 404 without SQL,
  while generation failures remain visible to operators.
- Verify minimum dependencies, SQLite/PostgreSQL, cached installation and update
  the measured test and coverage results.


## 1.1.0-rc.3

- Document compact-code uniqueness, accepted typing mistakes and wrong-configuration
  decoding; retain strict canonical parsing and immutable issued-code settings.

- Add Feistel letter/digit counts to environment installation and literal snapshots.
- Choose a safe default mask for each of the four printed layouts when no mask is supplied.
- Reject oversized masks and malformed widths before writing configuration.
- Make configurable Feistel the primary printed-number example; retain the fixed
  `serial-a3d7` format as an explicit alternative for existing contracts.
- Verify layout bounds, command diagnostics and cached/idempotent installation.

## 1.1.0-rc.2

- Add `obfuscator:install --from-env` for compact URL and configurable Feistel
  settings, including explicit integer/boolean validation and cached-config use.
- Preserve existing configuration and atomically publish complete validated
  snapshots without modifying the environment or exposing unrelated values.
- Document the core `serial-a3d7` printed-number profile: three uppercase
  Latin letters, one space and seven digits, with IDs from 1 to 175760000000.
- Verify facade/container access, command round trips, diagnostics, bounded
  benchmarks and argument errors for this profile without database queries.
- Add compact model-route integration and practical format-selection examples.
- Add measured PCOV coverage and CardDeck-style README status badges.
- Require core RC2 or later for these new examples; published
  core `1.1.0-rc.1` does not include the three new drivers.

## Initial structured-reference and utility development

- Add bounded deterministic profile benchmarks with verified round trips and JSON measurements.
- Add random alphabet generation for standalone RadixCodec use, without changing configured formats.
- Preserve JSON and argument-error exit codes for missing required arguments and invalid command options.

## Initial core and adapter development

- Add explicit immutable model/profile mappings, provider discovery and configuration.
- Add read-only public ID accessors, scoped route binding and batch Eloquent searches.
- Add format/existence validation, English/Ukrainian messages and an allowlist resource template.
- Add install, inspect, encode, decode and doctor commands with stable JSON/exit contracts.
- Add SQLite/PostgreSQL Testbench integration and static analysis, including nested relationships, access restrictions, cache serialization and new-format version rollout/rollback.

UUIDv8 structured references belong to
the separate core API. The old Laracrypt API is not preserved; the restored
compact and Feistel algorithms have explicit configuration contracts.
