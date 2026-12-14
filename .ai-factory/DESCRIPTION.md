# Simple Slim DTO для Laravel

## Обзор

`pepperfm/ssd-for-laravel` - Composer-библиотека для описания простых DTO в Laravel/PHP с минимальным boilerplate. Пакет позволяет создавать типизированные DTO из массивов, объектов, `Arrayable` и `Traversable`, поддерживает доступ к данным через camelCase/snake_case aliases и сериализацию через `Arrayable` / `JsonSerializable`.

Основной пользовательский сценарий: объявить класс-наследник `BaseDto` с публичными typed properties и получить предсказуемое заполнение данных без скрытых трансформаций бизнес-логики.

## Основные возможности

- Создание DTO через `new Dto(...)` и `Dto::make(...)`.
- Нормализация входных ключей между camelCase и snake_case.
- Явное переименование полей через attribute `MapName`.
- Преобразование коллекций и массивов вложенных DTO через attribute `ToIterable`.
- Рекурсивная сериализация вложенных DTO, `Arrayable` объектов и массивов.
- BackedEnum hydration, typed interfaces, предсказуемая metadata validation.
- Eloquent casts для DTO и typed collections, сохранение исходного JSON при no-op и fail-closed для неоднозначных мутаций.
- Интеграция с Laravel package discovery через service provider.

## Tech Stack

- **Язык:** PHP ^8.5
- **Framework:** Laravel package, проверен Laravel 13; Illuminate runtime предоставляет consumer
- **Package manager:** Composer
- **Testing:** Pest 4, PHPUnit, Orchestra Testbench, PHPStan level 5
- **Code style:** Pun
- **Quality checks:** локальные Pest, Pun, PHPStan и PostgreSQL JSONB; автоматический CI отключён
- **Database/ORM:** Eloquent JSON/JSONB casts; пакет не владеет таблицами/подключениями, SQLite и PostgreSQL integration tests

## Архитектурные заметки

Код организован как небольшая библиотека с техническими ролями:

- `src/BaseDto.php` содержит ядро поведения DTO: нормализацию входа, присвоение typed properties, преобразование iterable-значений и сериализацию.
- `src/Attributes/` содержит декларативную конфигурацию полей DTO.
- `src/DtoMetadata.php` — единый внутренний reflection cache; `src/Casts/` — persistence adapter с weak provenance; `src/Providers/` — Laravel-интеграция.
- `config/config.php` является package config placeholder.
- `tests/` фиксируют поведение через Pest unit tests, fixtures и arch test.

Текущая архитектура должна оставаться лёгкой: новые abstractions добавляются только если они уменьшают реальную сложность в `BaseDto` или стабилизируют публичный API.

## Нефункциональные требования

- **Совместимость:** изменения публичного поведения DTO должны учитывать Composer package consumers.
- **Error handling:** неизвестные входные ключи игнорируются, неизвестные magic properties выбрасывают `OutOfBoundsException`.
- **Performance:** reflection metadata кэшируется на уровне класса DTO.
- **Testing:** изменения в mapping, iterable conversion и serialization должны сопровождаться узкими Pest-тестами.
- **Security:** пакет не должен выполнять I/O, сетевые вызовы или side effects при создании DTO.

## Архитектура

Подробные архитектурные правила находятся в `.ai-factory/ARCHITECTURE.md`.

**Pattern:** Structured Modules (Technical Layer), адаптированный к небольшому Laravel package.
