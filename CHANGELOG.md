# Changelog

All notable changes to `ssd-for-laravel` will be documented in this file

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
