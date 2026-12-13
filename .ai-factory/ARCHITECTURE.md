# Architecture: Structured Modules (Technical Layer)

## Обзор

Проект использует облегчённую Structured Modules architecture, адаптированную к Composer/Laravel package. В приложениях эта архитектура часто разделяет controllers, services и repositories; в этом пакете роли проще: ядро DTO, declarative attributes, Laravel integration и tests.

Выбор сделан потому, что библиотека небольшая, но у неё есть стабильный публичный API. Нужны понятные границы ответственности без тяжёлых DDD/hexagonal layers.

## Обоснование решения

- **Тип проекта:** PHP-библиотека для DTO mapping и serialization.
- **Tech stack:** PHP 8.3+, Laravel package, Composer, Pest.
- **Ключевой фактор:** сохранить простую структуру, но не смешивать core DTO behavior с Laravel integration и test fixtures.

## Структура каталогов

```text
src/
├── BaseDto.php                         # Ядро mapping, typed property assignment, serialization
├── Casts/DtoCast.php                  # Eloquent JSON cast adapter
├── Attributes/                         # Декларативная настройка DTO fields
│   ├── MapName.php
│   └── ToIterable.php
├── Facades/                            # Laravel facade compatibility layer
│   └── SsdFacade.php
└── Providers/                          # Laravel package integration
    └── SsdServiceProvider.php

config/
└── config.php                          # Package config placeholder

tests/
├── Fixtures/                           # DTO fixtures для сценариев
├── Unit/                               # Поведенческие Pest tests
├── ArchTest.php                        # Архитектурные ограничения
├── Pest.php
└── TestCase.php
```

## Правила зависимостей

- Разрешено: `BaseDto` зависит от Laravel contracts/support (`Arrayable`, `Collection`, `Arr`) и собственных attributes. Контракт Castable делегирует работу с Eloquent в DtoCast.
- Разрешено: attributes остаются простыми value objects и не зависят от `BaseDto`.
- Разрешено: provider/facade зависят от Laravel package conventions.
- Запрещено: core DTO behavior не должен зависеть от tests, fixtures, facade или service provider.
- Запрещено: attributes не должны выполнять I/O, обращаться к контейнеру или менять runtime state.
- Запрещено: tests fixtures не должны становиться частью public API.

## Взаимодействие модулей

- Пользовательские DTO наследуют `Pepperfm\Ssd\BaseDto`.
- Attributes (`MapName`, `ToIterable`) описывают mapping declaratively; `BaseDto` читает их через reflection metadata.
- Laravel integration предоставляет package discovery и Eloquent DTO casts, но не должна менять поведение core mapping.
- Tests проверяют публичное поведение через пользовательские DTO fixtures, а не через приватные методы.

## Ключевые принципы

1. Public API сначала: поведение `BaseDto::make`, constructor, `toArray`, `jsonSerialize`, `only`, `except` должно оставаться предсказуемым.
2. Минимум магии: transformations должны быть явными, локальными и покрытыми тестами.
3. Attributes являются конфигурацией, а не сервисами.
4. Reflection допустим только в ядре и должен оставаться кэшированным.
5. Laravel integration не должна протекать в тестовые fixtures и core mapping beyond required contracts.

## Примечание по организации кода

- **Новый код:** следуйте текущим техническим границам (`BaseDto`, `Attributes`, `Providers`, `Facades`, `tests`).
- **Существующий код:** документируйте текущую структуру как рабочую baseline; не вводите новые слои без задачи и понятной выгоды.
- **Interoperability:** если появится дополнительная интеграция, держите её рядом с provider/facade или в отдельной технической папке, не смешивая с core DTO logic.

## Примеры кода

### DTO с явным mapping

```php
<?php

declare(strict_types=1);

namespace Pepperfm\Ssd\Tests\Fixtures;

use Pepperfm\Ssd\Attributes\MapName;
use Pepperfm\Ssd\BaseDto;

final class UserDto extends BaseDto
{
    public string $name;

    #[MapName('created_at')]
    public string $createdAt;
}
```

### Core logic не зависит от Laravel provider

```php
<?php

declare(strict_types=1);

namespace Pepperfm\Ssd;

abstract class BaseDto
{
    public static function make(...$params): static
    {
        return new static(...$params);
    }
}
```

Provider может регистрировать package config, но не должен становиться обязательной точкой входа для создания DTO.

## Anti-Patterns

- Запрещено: переносить mapping rules в `SsdServiceProvider`.
- Запрещено: добавлять side effects в constructor DTO.
- Запрещено: обращаться к Laravel container из attributes.
- Запрещено: ломать camelCase/snake_case compatibility без отдельного migration plan.
- Запрещено: покрывать изменения только через implementation details вместо публичного поведения DTO.
