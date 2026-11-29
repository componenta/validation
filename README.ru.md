# Componenta Validation

Библиотека валидации для PHP 8.4+ с Componenta Config 3 или 4 и MIME Type Detector 1.x, 2.x или 3.x (для 2.x и 3.x требуется Config 4). Она предоставляет неизменяемые валидаторы, композицию правил, метаданные в атрибутах, ручные карты валидаторов, локализованные сообщения, вложенные и wildcard-пути, а также независимые от фреймворка фабрики.

## Установка

```bash
composer require componenta/validation
```

Для обнаружения атрибутов в Componenta-приложении и генерации production-карты валидаторов также установите:

```bash
composer require componenta/validation-app
```

Основной пакет можно использовать без `componenta/app` и `componenta/validation-app`.

## Быстрый старт

```php
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;

$rules = new RuleFactory();
$validator = new Validator([
    'email' => $rules->createRule('required|email|length:5,255'),
    'age' => $rules->createRule('int|range:18,120'),
]);

$result = $validator->validate([
    'email' => 'user@example.com',
    'age' => 25,
]);

if ($result !== true) {
    $errors = $result->toArray();
}
```

При подключении через `ConfigProvider` внедряйте `ValidatorFactoryInterface`:

```php
$validator = $factory->createFrom([
    'email' => 'required|email|length:5,255',
]);
```

`ValidatorInterface::validate()` принимает iterable, в том числе массивы, перематываемые итераторы и одноразовые генераторы. Валидатор сохраняет массив значений на время вызова для обхода и межполевых проверок. Общий экземпляр iterable читается один раз за вызов. Рекурсивные коллекции приводят к `InvalidArgumentException`.

Метод возвращает `true` при успехе и `ErrorMessageCollectorInterface` при ошибке. Атрибут контекста `ContextInterface::THROW_ON_FAILURE_ATTRIBUTE` преобразует ошибку валидации в `ValidationException`.

## Необязательные сервисы

Сервисы базы данных, определения MIME-типа и современной политики паролей необязательны. Стандартная DI-фабрика обращается к сервисам только при их наличии в контейнере:

- `Cycle\Database\DatabaseInterface` включает `exists` и `unique`;
- `Componenta\Detector\MimeTypeDetectorInterface` включает `mime_type` и MIME-ограничения в `file`;
- `Componenta\Stdlib\PasswordValidatorInterface` включает `password`.

Все остальные встроенные правила работают без этих сервисов. При ручном создании `RuleFactory` эти зависимости являются необязательными параметрами конструктора.

Правила `email` и `phone` передают проверку исходных строк пакетам `componenta/email` и `componenta/phone`. Validation сохраняет проверку типа входных данных, пути полей и локализованные сообщения об ошибках. Нормализация и создание объектов значений не выполняются. Необязательный регион правила `phone` одновременно служит подсказкой для разбора и обязательным обнаруженным регионом; без него номер должен разбираться без региональной подсказки.

## Проверка паролей

Настройте реализацию `Componenta\Stdlib\PasswordValidatorInterface` с поддерживаемым списком запрещённых паролей, ограничениями длины и числа байтов для выбранного алгоритма хеширования и, при необходимости, оценкой стойкости. Правило `password` делегирует проверку этому сервису и не принимает строковых параметров. Третий необязательный параметр `RuleFactory` — `passwordValidator`. При отсутствии сервиса политика не создаётся автоматически, запрос правила завершается ошибкой.

Для декларативной проверки используйте `#[Validate('password|confirmed:password_confirmation')]`, для программной — `Componenta\Validation\Rule\Password` с переданным валидатором. Передаётся только исходный пароль, а не остальные поля формы. Нарушения переводятся в локализованные сообщения, исключения сервисов не подавляются. Для проверки с контекстными подсказками используйте прикладное правило с явно выбранными значениями.

Применяйте правило при создании или смене пароля, а не при проверке существующих паролей во время входа. Для рабочей системы требуется поддерживаемый список запрещённых паролей; не настраивайте пустой список только ради доступности правила.

**Переход с Validation 3:** флаги состава, синтаксис `password:min,flags,confirmationField` и прямой атрибут `#[Password]` удалены. Настройте сервис проверки паролей, используйте `#[Validate('password')]` и, при необходимости, отдельное правило `confirmed`. Устаревшие идентификаторы сообщений о составе и подтверждении удалены; сообщение `validation.password.too_short` больше не ожидает параметра минимальной длины. Подробнее — в `MIGRATION-v4.md`.

## Пути полей и отсутствующие значения

Правила индексируются путями полей. Точка обозначает вложенность, а `*` — каждый существующий элемент коллекции:

```php
$validator = $factory->createFrom([
    'profile.email' => 'required|email',
    'items.*.sku' => 'required|string',
    'items.*.tags.*' => 'string|length:1,50',
]);
```

Отсутствующие вложенные листья проверяются как `null`. Например, `profile.email` не проходит `required`, когда отсутствует `profile` или `email`. Для `items.*.sku` каждый существующий элемент получает отдельную цель с отсутствующим значением, если в нём нет `sku`.

## Атрибуты

В development `AttributeValidationProvider` строит определения валидаторов по атрибутам свойств:

```php
use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Attribute\When;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Required;

final class CreateUserCommand
{
    #[Field('user_email')]
    #[Required]
    #[Email]
    #[Validate('length:5,255')]
    public string $email;

    #[When('status:published', then: 'required|string', else: 'nullable|string')]
    public ?string $summary = null;
}
```

Приоритет имени поля:

1. `#[Field('name')]`;
2. `#[Validate(..., as: 'name')]`;
3. имя PHP-свойства.

Прямые rule-атрибуты создаются как правила. Наследники `RuleAttribute`, например `#[Exists]`, `#[Unique]` и `#[When]`, гидратируются через `RuleFactoryInterface`, поэтому правила с сервисными зависимостями получают настроенные зависимости.

Класс может делегировать проверку отдельному validator service:

```php
use Componenta\Validation\Attribute\ValidatedBy;

#[ValidatedBy(CreateUserValidator::class)]
final class CreateUserCommand
{
}
```

Передайте имя класса или интерфейса, реализующего `ValidatorInterface`. `ValidatorFactoryInterface::create()` использует это имя как идентификатор сервиса, в том числе для явной фабрики или зарегистрированного интерфейса. Для других идентификаторов сервиса используйте `ConfigKey::VALIDATORS_MAP`. Сочетание `#[ValidatedBy]` с правилами на свойствах приводит к `InvalidArgumentException`.

### Проверка поля колбэком в PHP 8.5

Колбэк в `#[Callback]` получает текущее значение поля и `ContextInterface` при валидации. Он возвращает `true` при успехе или `ErrorMessageCollectorInterface` при ошибке. На одном поле можно указать несколько `#[Callback]` вместе с `#[Validate]`.

```php
use Componenta\Validation\Attribute\Callback;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Regex;

final class Invitation
{
    #[Validate('required')]
    #[Callback(self::validateInviteCode(...))]
    public string $inviteCode;

    private static function validateInviteCode(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        return (new Regex('/\A[A-Z0-9]{6}\z/'))->validate($value, $context);
    }
}
```

### Условия с callable в PHP 8.5

`#[WhenCallback]` принимает статическое замыкание без захвата переменных или first-class callable. При валидации условие получает значение текущего поля и `ContextInterface`, возвращает `bool` и выбирает ветку `then` или `else`.

В `then` и `else` можно передать строку правил или callback валидации. Callback получает текущее значение и `ContextInterface`. Он возвращает `true` при успехе или `ErrorMessageCollectorInterface` при ошибке. Выполняется только выбранная ветка. По умолчанию ветка `else` использует `Nullable`.

```php
use Componenta\Validation\Attribute\WhenCallback;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Email;

final class Publication
{
    #[WhenCallback(self::isPublished(...), then: self::validatePublishedEmail(...), else: 'nullable|email')]
    public ?string $email = null;

    private static function isPublished(mixed $value, ContextInterface $context): bool
    {
        $data = $context->getAttribute(ContextInterface::VALIDATION_DATA_ATTRIBUTE, []);
        return ($data['status'] ?? null) === 'published';
    }

    private static function validatePublishedEmail(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        return (new Email())->validate($value, $context);
    }
}
```

PHP 8.5.13 исправляет определение области видимости first-class callable в атрибутах трейтов. Для классов с `#[Callback]` или `#[WhenCallback]` приложение использует нативный провайдер даже при наличии скомпилированной карты валидации.

## Провайдеры development и production

Стандартная фабрика создаёт CompositeValidationProvider: ValidatableProvider, явная карта сервисов ConfigKey::VALIDATORS_MAP, затем AttributeValidationProvider. Сам пакет работает одинаково во всех окружениях.

Пакет componenta/validation-app регистрирует ValidationBuilder в app.builders. Команда app:build экспортирует полностью представимые определения из стандартных Validate, Field и ValidatedBy. Карта содержит «класс → поле → строка правил» либо «класс → имя сервиса валидатора». Без вычисления аргументов экспортируются строковые литералы, выражения имени класса и null для Validate::as.

В production фабрика вставляет MapValidationProvider перед AttributeValidationProvider. Классы с пользовательскими атрибутами, объектами правил, динамическими аргументами или конфликтующими объявлениями целиком обрабатываются через Reflection. Частичная карта для DTO не создаётся. Field задаёт алиас с приоритетом над Validate::as; сам по себе он не добавляет правило. Для отсутствующей записи MapValidationProvider возвращает null, после чего композит обращается к атрибутному провайдеру.

Правила создаются через текущую RuleFactoryInterface, валидаторы — через ValidatorFactoryInterface. Каждый provide() создаёт свежие атрибутные правила и их вложенные аргументы. Сервис валидатора сохраняет время жизни из DI. Повторные validate() используют состояние полученного валидатора.

Приложение заменяет фабрику ValidationProviderInterface через ConfigProvider, зарегистрированный после провайдеров пакетов. Пользовательский провайдер используется целиком, включая возвращаемый им null. Фабрика может вернуть уже существующий экземпляр провайдера.

При отсутствии или повреждении карты работает атрибутный провайдер. Runtime не запускает сборку и не записывает кеш. Путь задаётся Componenta\Validation\App\ConfigKey::MAP_FILE; по умолчанию это var/cache/build/validators.php. Единственный PHP-файл карты развёртывается вместе с соответствующим исходным кодом.

## Строковый синтаксис правил

`RuleFactoryInterface` поддерживает:

```php
$rules->createRule('email');
$rules->createRule('required|email|length:5,255');
$rules->createRule('nullable|email');
$rules->createRule('oneof:email,phone');
$rules->createRule('arrayof:uuid');
```

Правила через `|` объединяются в `AllOf`. Nullable-правило компонуется тем же общим механизмом, который используют атрибуты и программные коллекции правил, поэтому эквивалентные способы создания имеют одинаковое поведение.

Строкового alias `ifthen` нет: безопасная строковая грамматика не может выразить произвольный callable-condition. Используйте декларативное правило `when`, атрибут `#[When]` или создавайте `IfThen` программно.

## Встроенные правила

Пакет содержит правила обязательности, типов, строк, чисел, сравнений, дат, массивов, условий, паролей, загрузки файлов, базы данных и композиции. Основные имена:

```text
required, nullable, filled, accepted
string, int, array, numeric, boolean
email, url, regex, uuid, alpha, alpha_num, alpha_dash, length, phone
range, min, max, positive, negative
confirmed, equals, not_equals, gt, gte, lt, lte
date, date_format, before, before_or_equal, after, after_or_equal
count, distinct, required_if, required_with, required_without
prohibited_if, exclude_if, when, password
uploaded_file, file_size, mime_type, file
exists, unique, allof, oneof, arrayof
```

`OneOf` всегда проверяет альтернативы до первого успеха. `STOP_ON_FIRST_FAILURE_ATTRIBUTE` определяет только состав ошибок, когда не прошла ни одна альтернатива, но не меняет логический результат. Predicate-методы композитов проверяют дочерние правила через `RuleInterface::validate()`, поэтому пользовательскому правилу достаточно реализовать опубликованный интерфейс.

Правила `mime_type` и `file` поддерживают объекты значения MIME-типа версий 2.x и 3.x (или null) и строковый результат версии 1.x. Разрешённые MIME-типы проверяются точным сравнением строк типа и подтипа; шаблоны со звёздочками не включаются неявно. Имена файлов и MIME-типы, указанные клиентом, не используются для определения содержимого. Определение MIME-типа эвристическое и само по себе не подтверждает безопасность файла.

Стандартное правило `file` проверяет статус загрузки до размера и MIME. `MimeType` отклоняет ошибочную загрузку без вызова `getStream()`. При заданном ограничении на размер загруженный файл должен сообщать свой размер.

## Пользовательские правила

```php
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;

final class Uppercase implements RuleInterface
{
    public string $name {
        get => 'uppercase';
    }

    public function validate(
        mixed $value,
        ContextInterface $context,
    ): true|ErrorMessageCollectorInterface {
        if (is_string($value) && $value === strtoupper($value)) {
            return true;
        }

        $errors = new ErrorMessageCollector();
        $errors->add(
            (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, ''),
            new ErrorMessage($context, 'validation.uppercase.invalid'),
        );

        return $errors;
    }
}
```

Регистрируйте пользовательское строковое правило через `RuleFactory::register()`, а aliases — через `RuleFactory::alias()`. Флаг `composite` нужен только тогда, когда параметры регистрации являются вложенными определениями правил.

## Ключи конфигурации

| Ключ | Назначение |
|---|---|
| `ConfigKey::VALIDATORS_MAP` | Явная карта `entry id → validator service`. |
| `ConfigKey::DICTIONARY` | Пользовательский словарь сообщений. |
| `ConfigKey::USED_LOCALES` | Список загружаемых локалей. |
| `ConfigKey::DEFAULT_LOCALE` | Локаль formatter по умолчанию. |

Основной `ConfigProvider` регистрирует `ValidatorFactoryInterface`, `ValidationProviderInterface`, `RuleFactoryInterface`, `MessageFormatterInterface` и стандартную конфигурацию локалей.
