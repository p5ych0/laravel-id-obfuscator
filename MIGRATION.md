# Changing new-format versions

1. Add a reader version without changing existing version settings. For Sqids install the supported `sqids/sqids:~0.5.0`, mbstring, and GMP or BCMath on CLI, HTTP and worker runtimes. Keep the old version as `current`. Deploy every reader, rebuild configuration caches, restart workers and run `obfuscator:doctor` before switching writers.
2. Change `current` only after all readers accept both versions. Rebuild configuration caches and restart workers. Monitor aggregate errors without logging raw codes. Tenant and Policy rules must be identical for both forms.
3. To roll back writing, restore the previous `current` while retaining every reader and dependency needed for codes already issued. Do not roll back to a build that cannot read the newer format. The integration suite tests reader-first deployment, new writes and writer rollback.

Profile names, prefixes, tags and all existing version options must remain stable. Serial slots cannot be reused. Do not automatically redirect decoded URLs: signed URLs must be checked against their original bytes, and authorization must precede any application-directed redirect.

This package is a new API. Migration from former Laracrypt formats and APIs is outside its scope.
