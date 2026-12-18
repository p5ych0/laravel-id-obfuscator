# Format changes and rollback

## Keeping existing numeric links

With the README compact settings, keep the old `/orders/157` route for numeric
order 157. Use a separate path for new compact links. `/orders/p/157` opens
order 458 and `/orders/p/1pl` opens order 157. The route selects one reader.
Preserve case and leading zeros, and check scopes and authorization for both
paths. Applications already using compact links can keep their existing paths.

## From RC3 to stable 1.1.0

Canonical codes and configuration fields remain unchanged. The stable adapter
requires the stable core and no longer needs a prerelease stability exception.
Sqids readers reject a code with no canonical encoding as `NonCanonicalCode`;
writers still report `EncodingFailure`. Invalid or unexecutable blocklist patterns
are never treated as an empty filter.

`PublicIdExists` constraint callbacks supply grouped `where`/`orWhere` predicates.
They restrict the decoded record and cannot make an unrelated record satisfy the
rule. Keep tenant/global scopes and authorization policies in place.


Keep the settings used for every issued code. Changing the writer is safe only
when all readers know how to interpret both old and new codes. The migration
mechanism depends on whether the format carries a version marker.

## Versioned URL and checksummed serial profiles

For example, an `orders` profile with prefix `ord`, tag `1` and version `1`
`radix-f1` writes order 42 as `ord_1_0498N2nk5qABTh`. Adding version `2` with
`sqids`, `min_length: 8` and `blocklist: []` allows the same profile to read
`ord_2_cYuiauwM` before it starts writing that form.

1. Add the reader without changing existing version settings or `current`. For
   Sqids, install `sqids/sqids:~0.5.0`, mbstring, and GMP or BCMath on every CLI,
   HTTP and worker runtime. Deploy every reader, rebuild configuration caches,
   restart workers and run `obfuscator:doctor` before switching writers.
2. Change `current` only after every reader accepts both versions. Rebuild
   configuration caches and restart workers. Monitor aggregate errors without
   logging raw codes. Keep identical tenant scopes and authorization policies for
   both forms. New links now contain `ord_2_cYuiauwM`; the version-1 link still
   resolves order 42.
3. To roll back writing, restore the previous `current` while retaining every
   reader and dependency needed for codes already issued. Do not roll back to a
   build that cannot read the newer format. The integration suite tests this
   reader-first deployment, new writes and writer rollback.

Profile names, prefixes, tags and existing version options must remain stable.
For `serial-f1`, allocate a new serial slot to a new version; do not reuse slots
that have identified issued numbers. A profile cannot mix URL and serial drivers.

## Compact URLs and bare serials

`short-url`, `serial-a3d7` and `serial-feistel` carry no version marker. Each uses
only version `1`, and a profile cannot mix any of them with versioned readers.
Do not add a Sqids version to a compact profile, or change its alphabet,
multiplier or offset in place. Do not change an issued Feistel profile's key,
mask, letter/numeric mode, letter count or digit count.

For example, `/orders/E09` identifies order 42 with the original compact settings,
whereas a separate versioned profile produces `ord_1_0498N2nk5qABTh`. If an
application needs both forms, keep the old URL endpoint and decoder, and introduce
an explicitly selected endpoint/profile for the new form. The standard model
mapping selects one URL profile for an exact model class; it does not provide an
automatic chain of old decoders. An additional application endpoint must decode
with the chosen profile, query through the existing scopes, and authorize the
resolved model. Never try unrelated decoders until one returns an ID.

Compact profiles may intentionally share settings: order 42 and project 42 can
both be `E09`. Route context supplies the model identity. Likewise, the printed
values `AXQ 2227521` (`serial-a3d7`) and `DAP 3146072` (`serial-feistel` defaults)
both represent ID 42 but use different algorithms. Their identical layouts
cannot tell a reader which algorithm to select. Preserve that choice in the
application's document/workflow context.

Before changing a bare format, define how old and new input will be distinguished,
deploy that routing/workflow boundary, and retain the original decoder for as
long as its codes remain valid. Rolling back must preserve both paths if either
has issued codes.

## Environment installation is a snapshot

`obfuscator:install --from-env` reads the application-selected environment file,
resolves supported settings, validates them and writes literal PHP configuration.
It creates a `public` compact profile and a `tickets` Feistel profile, with no
implicit model mappings. A plain `obfuscator:install` uses the versioned template
instead. Neither mode overwrites an existing configuration file.

Changing `.env` and rerunning the command does not update an installed snapshot.
Review a separate configuration for a new profile or installation; do not remove
live configuration merely to force regeneration. After a reviewed configuration
change, rebuild Laravel's configuration cache and restart long-running workers.
Keep a copy of the exact settings that generated existing codes.

### Variable Feistel widths

RC3 adds `letter_count` (`2` or `3`) and `digit_count`
(`6` or `7`). Omitting both keeps the RC2 three-letter/seven-digit representation
and its original values. A narrower format is a new contract; the formatter never
truncates an existing number to make it fit.

For a fresh letter-mode environment installation, omitting `FEISTEL_MASK` selects
the largest supported mask that fits the selected counts. An explicit mask is
retained and validated. An oversized mask fails before configuration is written.
Changing counts does not update an installed snapshot and must not silently
change the decoder for already-issued numbers.

The no-collision guarantee applies to distinct supported IDs within one immutable
configuration. Different keys, widths or profiles can overlap in text; they do
not create globally disjoint namespaces. Preserve the originating context when
reading documents, including during migrations.

## Restored original formats

The `short-url` driver restores the original alphabet/multiplier/offset algorithm,
and `serial-feistel` restores configurable Feistel key/mask processing. The
serial presentation supports two/three uppercase letters and six/seven digits,
or fixed-width decimal mode. These supported drivers are not a general compatibility
layer for every former Laracrypt API or historical spelling.

Before adopting them in an application with issued identifiers, verify actual
stored samples and range boundaries against the old application. The new compact
implementation uses exact integer arithmetic and strict canonical decoding;
old floating-point behavior or permissive parsing is not preserved. Keep an
explicit application reader wherever already-issued values need different
interpretation. There is no implicit fallback to the former codebase.

## Signed links and authorization

The package never automatically redirects a decoded URL to a newly encoded one.
A signed URL must be verified against its original bytes. Resolve the resource
through its normal tenant/relationship scopes and check authorization before any
application-directed redirect. Re-encoding an ID does not renew a signature or
grant access.
