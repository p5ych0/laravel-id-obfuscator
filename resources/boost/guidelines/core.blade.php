## Laravel ID Obfuscator

- Keep Eloquent keys numeric. Map each exact model class to its own URL profile in `config/id-obfuscator.php`. Preserve existing profiles and issued links.
- Add `HasPublicId` from `P5ych0\LaravelIdObfuscator\Concerns` for `$order->toPublicId()`. Add `UsesPublicRouteKey` for implicit public route binding.
- Treat public IDs as case-sensitive strings with significant leading zeros. Keep legacy numeric URLs on a separate path because compact codes can be all digits.
- Use `->scopeBindings()` for nested resources. Retain tenant scopes and authorize the bound model with a policy.
- Use the `p5ych0-laravel-id-obfuscator` skill for route migrations, validation rules and regression tests.
