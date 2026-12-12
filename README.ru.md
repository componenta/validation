# Componenta Validation

[English](README.md)

Библиотека проверки данных для PHP 8.4+. Композиции правил, типизированные декларации, вложенные пути полей, атрибуты PHP и локализованные сообщения. Не требует прикладного фреймворка.

## Установка

```bash
composer require componenta/validation
```

Validation 4 требует PHP 8.4+, расширение `mbstring`, Componenta Config 4.1 и MIME Type Detector 3. Выражения обратного вызова в атрибутах требуют PHP 8.5; для методов из трейтов — 8.5.13 или новее. Ветка разработки может использовать ещё не опубликованные зависимости; CI явно выбирает совместимые ревизии.

## Быстрый старт

```php
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;

$rules = new RuleFactory();
$validator = new Validator($rules->createRules([
    'email' => 'required|email',
    'age' => 'int|range(18,120)',
    'website' => 'sometimes(nullable(url))',
]));

$data = [
    'email' => 'not-an-email',
    'age' => 25,
];

$result = $validator->validate($data);

if ($result !== true) {
    $errors = MessageFormatter::fromDefaults(['ru_RU'])->formatAll($result, 'ru_RU');
}
```

В примере проверка электронной почты не пройдёт, а отсутствие необязательного сайта допустимо. Метод `validate()` принимает массивы и другие перебираемые структуры, возвращая `true` либо непустой неизменяемый объект `Violations`.

Каждое нарушение содержит путь поля, идентификатор сообщения и скалярные параметры. Метод `groupByPath()` группирует метаданные, а `MessageFormatter::formatAll()` возвращает соответствие полей спискам сообщений. Встроенные словари: `en_US`, `ru_RU`, `fr_FR`, `de_DE`, `es_ES`, `es_US`. Форматирование отделено от проверки.

Для выбрасывания исключения при обычном отказе:

```php
use Componenta\Validation\ValidationEnforcer;

(new ValidationEnforcer($validator))->enforce($data);
```

Исключение реализует `ValidationExceptionInterface` и предоставляет свойство `violations`. Ошибки конфигурации, инфраструктуры и превышения ограничений распространяются отдельно.

## Правила и композиции

Правила можно создавать непосредственно в PHP:

```php
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Length;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Validator;

$validator = new Validator([
    'email' => new AllOf(new Required(), new Email(), new Length(max: 255)),
]);
```

| Декларация | Поведение |
| --- | --- |
| `required\|email` | Все проверки должны пройти; нарушения собираются. |
| `sequential(required,email)` | Остановка при первом нарушении. |
| `oneof(email,phone)` | Успех хотя бы одной проверки. |
| `sometimes(email)` | Пропускает отсутствующее поле. |
| `nullable(email)` | Пропускает явно переданный null. |
| `arrayof(required\|string)` | Проверяет каждый элемент массива. |
| `when("status","published",required)` | Выбирает ветвь по строгому сравнению значения поля. |

Фабрика принимает типизированные позиционные аргументы: логические значения, null, числа, строки в двойных кавычках по правилам JSON и вложенные декларации. Точные десятичные границы, не представимые встроенными числовыми типами PHP, передавайте строками, например `max("9223372036854775809")`. См. [полный справочник правил](docs/rules.ru.md).

## Вложенные поля

```php
$validator = new Validator($rules->createRules([
    'profile.email' => 'required|email',
    'items' => 'required|array(true)',
    'items.*.sku' => 'required|string',
    'items.*.quantity' => 'int|positive',
]));
```

Точки разделяют вложенные ключи, `*` соответствует существующим элементам коллекции. Буквальные точки, звёздочки и обратные косые черты экранируются. Точный путь имеет приоритет над шаблоном, затем учитываются конкретность и порядок объявления.

Отсутствующее поле отличается от явно переданного null. Правило `required` отклоняет отсутствующее или пустое значение, но принимает ноль и false. Пустая коллекция не создаёт целей для дочерних шаблонов; при необходимости непустой коллекции задайте отдельное правило для неё.

## Атрибуты и интеграция

```php
use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Rule\Required;

final class CreateUser
{
    #[Field('user_email')]
    #[Required]
    #[Validate('email|length(null,255)')]
    public string $email;
}
```

Используйте `AttributeValidationProvider` для получения валидатора `CreateUser::class`. При подключённом `ConfigProvider` можно внедрить `ValidationProviderInterface` для получения валидаторов или `ValidatorFactoryInterface` для создания по соответствию полей и правил через `createFrom()`.

Фабрики DI принимают `Componenta\Config\ContainerValue`. Обязательные зависимости они получают через `service()`, необязательные через `findService()`. Неверный тип зависимости вызывает `InvalidContainerValueException`.

Для прямого создания используйте `new ValidatorFactory(new ContainerValue($services, $config))`. Фабрика запрашивает валидатор по идентификатору сервиса. При неверном типе валидатора метод `create()` по-прежнему выбрасывает `InvalidArgumentException`. Провайдеры `MappedValidationProvider` и `ValidatedByProvider` сохраняют контракт PSR-11.

Ядро не требует прикладной среды Componenta. Отдельный пакет `componenta/validation-app` предоставляет обнаружение деклараций и построение карт валидаторов.

## Дополнительные зависимости

| Возможность | Зависимость или сервис |
| --- | --- |
| `exists`, `unique` | `RecordLookupInterface` или сервис базы данных Cycle. |
| Ограничения MIME | `MimeTypeDetectorInterface`. |
| `password` | Настроенный `PasswordValidatorInterface`. |
| Метаданные изображений | Штатный читатель; необязательный `ImageMetadataReaderInterface`. |
| Страны, валюты, языки, локали | `symfony/intl:^8.0`. |
| IBAN | `jschaedl/iban-validation:^2.7`. |

См. [настройку сервисов](docs/guide.ru.md#необязательные-сервисы).

## Ограничения ресурсов и безопасность

Каждый запуск имеет собственные конечные ограничения размера и глубины входных данных, обхода, выполнения правил, количества сохранённых нарушений и ресурсоёмких операций. Настройте `ValidationLimits` через `Validator::withLimits()`. Превышение ограничения вызывает исключение, реализующее `ValidationLimitExceededInterface`, а не обычное нарушение проверки.

Неизвестные поля по умолчанию пропускаются. `new ValidationOptions(skipUnknownFields: false)` превращает обнаружение пути без правила в ошибку конфигурации. Проверка не фильтрует и не очищает данные. Отдельно обеспечивайте извлечение разрешённых полей, проверку прав и экранирование при выводе. MIME и заголовки изображений не гарантируют безопасность файлов; проверка уникальности не заменяет ограничение базы данных.

Декларации правил, идентификаторы поставщиков и источников записей должны поступать из доверенной конфигурации приложения. [Ограничения и значения по умолчанию](docs/guide.ru.md#ограничения-ресурсов).

## Документация

- [Руководство по использованию и интеграции](docs/guide.ru.md)
- [Встроенные правила и параметры](docs/rules.ru.md)
- [Переход с Validation 3](MIGRATION-v4.md) (английский язык)

## Разработка

```bash
composer test
composer coverage
composer mutation
composer bench
```

CI выполняет проверки на PHP 8.4 и 8.5. Для измерения покрытия и мутационного тестирования необходим драйвер покрытия. Минимальный порог MSI и Covered MSI — 90%.

Лицензия MIT.
