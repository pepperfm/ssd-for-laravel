# Changelog

All notable changes to `ssd-for-laravel` will be documented in this file

## 1.2.0 - 2026-12-14

- Require PHP 8.5 or later within PHP 8 (PHP 8.4 users should remain on 1.1.1).
- Hydrate string- and int-backed enums, nullable enum properties and enum iterable items; preserve exact backing type validation.
- Support compatible typed Arrayable/interface values and abstract DTO instances; resolve self/parent types and validate unsupported DNF and iterable declarations.
- Reuse one internal DTO metadata cache across mapping, serialization and Eloquent persistence.
- Normalize nested arrays and standard collections recursively and reject recursive serialization; preserve existing concrete DTO copy semantics and public ArrayObject/value-object representations.
- Verify 1.1.1 JSON persistence guarantees, including ArrayIterator shape and identity regressions.
- Remove obsolete StyleCI and Ray tooling, retain provider/config compatibility, include architecture checks and PHPStan in development tooling, and add PostgreSQL JSONB and coverage checks to CI.
- Update development dependencies affected by security advisories and verify a clean Laravel 13 installation.

## 1.1.1 - 2026-12-13

- Preserve original stored JSON when cached DTOs and collections are unchanged.
- Preserve unknown fields and stored aliases during unambiguous in-place changes; reject ambiguous changes rather than silently dropping data.
- Prevent dirty comparison from equating distinct JSON numbers that cannot be represented exactly; allow equivalent decimal/exponent spellings.
- Exclude private, protected and static properties from DTO payload metadata.
- Add SQLite and PostgreSQL JSONB regression coverage for cast lifecycle, actual SQL writes, failed saves and weak-reference cleanup.

## 1.1.0 - 2026-12-13

- Add native Eloquent JSON casts for individual DTOs and typed DTO collections.
- Add `BaseDto::asCollection()` and improve the generic return type of `collect()`.
- Support in-place DTO and collection changes, model serialization, and semantic JSON comparison.
- Cover persistence, nested DTOs, mapping, nulls, and invalid input with integration tests.

## 1.0.0 - 201X-XX-XX

- initial release
