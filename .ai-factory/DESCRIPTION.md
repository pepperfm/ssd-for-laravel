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
- Интеграция с Laravel package discovery через service provider и facade.

## Tech Stack

- **Язык:** PHP 8.3+
- **Framework:** Laravel package, совместимость с Laravel 10.20+
- **Package manager:** Composer
- **Testing:** Pest 4, PHPUnit, Orchestra Testbench
- **Code style:** Laravel Pint, php-cs-fixer, StyleCI preset `laravel`
- **CI:** GitHub Actions workflow `run-tests`
- **Database/ORM:** отсутствуют; пакет не владеет persistence-слоем

## Архитектурные заметки

Код организован как небольшая библиотека с техническими ролями:

- `src/BaseDto.php` содержит ядро поведения DTO: reflection metadata cache, нормализацию входа, присвоение typed properties, преобразование iterable-значений и сериализацию.
- `src/Attributes/` содержит декларативную конфигурацию полей DTO.
- `src/Providers/` и `src/Facades/` отвечают только за Laravel-интеграцию.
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
