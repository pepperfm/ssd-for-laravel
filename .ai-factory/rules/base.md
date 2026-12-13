# Базовые правила проекта

> Автоматически определённые соглашения по текущей кодовой базе. Правьте этот файл, когда проектные правила становятся точнее.

## Именование

- Файлы классов: `PascalCase.php`, один основной класс на файл.
- Namespace: PSR-4 `Pepperfm\Ssd\` для `src/`, `Pepperfm\Ssd\Tests\` для `tests/`.
- Классы и attributes: `PascalCase` (`BaseDto`, `MapName`, `ToIterable`).
- Методы и переменные: `camelCase`.
- Константы: `SCREAMING_SNAKE_CASE`.
- DTO properties в PHP-коде: `camelCase`; входные payload keys могут быть `snake_case` или `camelCase`.
- Тестовые описания Pest: короткие human-readable строки, отражающие проверяемое поведение.

## Структура модулей

- `src/BaseDto.php` - ядро DTO и основное место поведения mapping/serialization.
- `src/Attributes/` - декларативные attributes без бизнес-логики и I/O.
- `src/Providers/` - Laravel service provider и публикация package config.
- `src/DtoMetadata.php` - единый внутренний cache reflection/aliases; `src/Casts/` - Eloquent JSON/JSONB persistence.
- `config/` - package configuration placeholder.
- `tests/Fixtures/` - DTO fixtures для unit tests.
- `tests/Unit/` - поведенческие Pest tests, сгруппированные по сценариям данных.

## Error Handling

- Неизвестные входные ключи в constructor/make игнорируются, чтобы DTO мог принимать расширенные API payloads.
- Magic access к неизвестному property должен выбрасывать `OutOfBoundsException`.
- `null` присваивается только когда тип property допускает `null`.
- Нормализация входа должна принимать `array`, `Arrayable`, `Traversable` и object-like значения без side effects.

## Поток управления

- Предпочитайте плоский и читаемый control flow глубокой вложенности.
- Используйте guard clauses, ранние `return`/`continue`, небольшие именованные helper methods или явную классификацию веток, когда это делает основной путь видимым.
- Сначала обрабатывайте edge cases и нерелевантные ветки, затем основной сценарий.

## Logging

- Production-код библиотеки не должен писать в stdout/stderr и не должен использовать debug helpers.
- Arch test запрещает использование `dd`, `dump`, `env`, `ray`.
- Не добавлять Ray или другие debug dependencies в runtime.

## Тестирование

- Основной запуск: `composer test`.
- Style checks: `composer lint`; static analysis: `composer analyse` (PHPStan level 5).
- PHP ^8.5; Laravel 13 проверен. После core changes прогонять BaseDtoContractTest, DtoCastTest; перед release обязательный реальный PostgreSQL JSONB suite.
- Pest tests используют closures, datasets через `->with(...)` и fixtures из `tests/Fixtures`.
- Для изменения mapping/serialization добавляйте тесты на оба пути создания DTO: `make(...)` и `new ...`.
