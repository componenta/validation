# Componenta Validation

Библиотека валидации для PHP 8.4+ с Componenta Config 4 и MIME Type Detector 3.x. Она предоставляет неизменяемые валидаторы, композицию правил, метаданные в атрибутах, ручные карты валидаторов, локализованные сообщения, вложенные и wildcard-пути, а также независимые от фреймворка фабрики.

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
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Validator;

$rules = new RuleFactory();
$validator = new Validator([
    'email' => $rules->createRule('required|email|length(5,255)'),
    'age' => $rules->createRule('int|range(18,120)'),
]);

$result = $validator->validate([
    'email' => 'user@example.com',
    'age' => 25,
]);

if ($result !== true) {
    $errors = MessageFormatter::fromDefaults(['ru_RU'])->formatAll($result, 'ru_RU');
}
```

При подключении через `ConfigProvider` внедряйте `ValidatorFactoryInterface`:

```php
$validator = $factory->createFrom([
    'email' => 'required|email|length(5,255)',
]);
```

`ValidatorInterface::validate()` принимает iterable, в том числе массивы, перематываемые итераторы и одноразовые генераторы. Валидатор сохраняет массив значений на время вызова для обхода и межполевых проверок. Общий экземпляр iterable читается один раз за вызов. Рекурсивные коллекции приводят к `InvalidArgumentException`.

Метод `validate()` возвращает `true` при успехе либо неизменяемый непустой `Componenta\Validation\Error\Violations` при отказе. Свойство `items` сохраняет общий порядок нарушений, `groupByPath()` группирует их метаданные по каноническому пути. Для текстового представления используйте `MessageFormatter::formatAll($result, $locale)`: каждому полю соответствует непустой список сообщений. Для JSON-объекта с числовыми именами полей кодируйте `(object) $errors`. Для выбрасывания исключения при отказе используйте `(new Componenta\Validation\ValidationEnforcer($validator))->enforce($data, $options)`. Необязательный `ValidationOptions` содержит только `stopOnFirstFailure`, `skipUnknownFields` и пользовательские атрибуты. Каждый запуск начинается с пустой истории; форматирование выполняется отдельно. Запись истории объединяет путь поля и имя завершённого верхнеуровневого правила. `lastField` и `lastRule` доступны за постоянное время; получение полных списков `fields` и `rules` требует линейной работы. Встроенные тексты сообщений хранятся только в словарях. Отсутствие идентификатора или обязательного параметра вызывает исключение конфигурации форматирования. Для буквального двоеточия в шаблоне используется `::`.

## Необязательные сервисы

Сервисы базы данных, определения MIME-типа и современной политики паролей необязательны. Стандартная DI-фабрика обращается к сервисам только при их наличии в контейнере:

- `Cycle\Database\DatabaseInterface` включает `exists` и `unique`;
- `Componenta\Detector\MimeTypeDetectorInterface` включает `mime_type` и MIME-ограничения в `file`;
- `Componenta\Stdlib\PasswordValidatorInterface` включает `password`.

Все остальные встроенные правила работают без этих сервисов. При ручном создании `RuleFactory` эти зависимости являются необязательными параметрами конструктора.

Правила `email` и `phone` передают проверку исходных строк пакетам `componenta/email` и `componenta/phone`. Validation сохраняет проверку типа входных данных, пути полей и локализованные сообщения об ошибках. Нормализация и создание объектов значений не выполняются. Проверка синтаксиса не делает адрес безопасным для аргументов командной строки, необработанных заголовков или HTML; используйте почтовый транспорт со структурированными адресами и экранирование для соответствующего контекста. Необязательный регион правила `phone` одновременно служит подсказкой для разбора и обязательным обнаруженным регионом; без него номер должен разбираться без региональной подсказки.

## Проверка паролей

Настройте реализацию `Componenta\Stdlib\PasswordValidatorInterface` с поддерживаемым списком запрещённых паролей, ограничениями длины и числа байтов для выбранного алгоритма хеширования и, при необходимости, оценкой стойкости. Правило `password` делегирует проверку этому сервису и не принимает строковых параметров. Третий необязательный параметр `RuleFactory` — `passwordValidator`. При отсутствии сервиса политика не создаётся автоматически, запрос правила завершается ошибкой.

Для декларативной проверки используйте `#[Validate('password|confirmed("password_confirmation")')]`, для программной — `Componenta\Validation\Rule\Password` с переданным валидатором. Передаётся только исходный пароль, а не остальные поля формы. Нарушения переводятся в локализованные сообщения, исключения сервисов не подавляются. Для проверки с контекстными подсказками используйте прикладное правило с явно выбранными значениями.

Применяйте правило при создании или смене пароля, а не при проверке существующих паролей во время входа. Для рабочей системы требуется поддерживаемый список запрещённых паролей; не настраивайте пустой список только ради доступности правила.

**Переход с Validation 3:** флаги состава, синтаксис `password:min,flags,confirmationField` и прямой атрибут `#[Password]` удалены. Настройте сервис проверки паролей, используйте `#[Validate('password')]` и, при необходимости, отдельное правило `confirmed`. Устаревшие идентификаторы сообщений о составе и подтверждении удалены; сообщение `validation.password.too_short` больше не ожидает параметра минимальной длины. Подробнее — в `MIGRATION-v4.md`.

## Ограничения ресурсов

Каждый вызов `Validator::validate()` получает собственный бюджет. Для настройки используйте
`$validator->withLimits(new ValidationLimits(maxInputNodes: 5000, maxRecordLookups: 50))` (класс `Componenta\Validation\ValidationLimits`).

| Ограничение | По умолчанию | Что учитывается |
| --- | ---: | --- |
| maxDepth | 64 | Вложенность коллекций, корень имеет глубину 0 |
| maxInputNodes | 100000 | Элементы, включая повторные ключи итератора и повторные вхождения общих коллекций |
| maxInputBytes | 16777216 | Байты строковых ключей и значений, без содержимого потоков |
| maxTargets | 100000 | Посещения путей, включая поля без правил, развёртывание шаблонов и отсутствующие поля |
| maxPathBytes | 16777216 | Суммарная длина закодированных путей при обходе и выполнении правил |
| maxRuleEvaluations | 100000 | Выполнения верхнеуровневых и вложенных штатных правил |
| maxViolations | 10000 | Число сохраняемых нарушений, включая промежуточные группы |
| maxRecordLookups | 1000 | Обращения штатных Exists и Unique к источнику записей |
| maxPairwiseComparisons | 1000000 | Попарные сравнения в Distinct (нестрогое сравнение или строгая проверка массивов) |
| maxDivisibilityWork | 16777216 | Суммарная оценка сложности MultipleOf: (длина значения + длина делителя) × длина делителя |

Для оценки сложности проверки кратности используется исходная длина строки (не менее 1), длина строкового представления целого числа или консервативная длина 32 для вещественного числа. Проверка двух целых чисел использует быстрый встроенный путь и не расходует этот бюджет. Подготовка делителя учитывается даже при повторном использовании. Исчерпание бюджета прерывает проверку, не меняя точность арифметики. Отдельный вызов MultipleOf использует собственный бюджет по умолчанию. Используется явный контракт десятичного сравнения Number, а не сравнение двоичных вещественных чисел. Ограничение отдельного операнда Divisor заменено общим бюджетом проверки; отключать его следует только для доверенных входных данных.

Границы включительны; null явно отключает отдельное ограничение. Превышение вызывает Массивы, выдаваемые итератором, расходуют общий бюджет запуска до запроса следующего элемента, даже если позже будут перезаписаны. Для сохранённого массива при окончательной материализации учитываются уже оплаченные элементы и байты; увеличение объёма после изменения ссылок списывается дополнительно, а перезаписанные массивы не возвращают израсходованный бюджет. Вложенные итераторы читаются только для сохранённых значений, их элементы учитываются отдельно.
`Componenta\Validation\Exception\ValidationLimitExceeded` с именем ограничения в свойстве `limit`. Проверка прервана, её нельзя считать успешной. Обрабатывайте исключение на границе приложения. Досрочная остановка на первом нарушении не отменяет ограничения материализации. В пользовательских составных правилах используйте `RuleContext::evaluate($rule, $field)` для общего бюджета. Пользовательский обходчик получает общий TraversalBudgetInterface и обязан учитывать каждое посещение пути через visit(), включая промежуточные и повторные. Произвольные обратные вызовы и внешние сервисы требуют собственных ограничений. Ограничения размера запроса и файла и времени запросов к БД остаются обязанностью приложения.

Исчерпание бюджета возвратов, рекурсии или стека JIT PCRE также прерывает проверку с `ValidationLimitExceeded` (`pcre.backtrack`, `pcre.recursion`, `pcre.jitStack`). Оба правила регулярных выражений сохраняют исключение: прерванное сопоставление нельзя считать успешным отсутствием совпадения.

Для дорогих правил используйте `sequential(string,length(1,255),email,unique("users","email"))`. Цепочка с вертикальной чертой намеренно собирает все нарушения. Ошибка ограничения числа элементов родительского массива сама по себе не отменяет отдельно объявленные правила для его потомков; сначала ограничьте размер коллекции или вложите проверку элементов в последовательную композицию.

Идентификаторы провайдеров, декларации правил и идентификаторы источников записей должны поступать из доверенной конфигурации приложения. Внешние идентификаторы сопоставляйте с явно разрешёнными валидаторами. Валидация не очищает данные и не создаёт безопасный DTO: неизвестные поля по умолчанию пропускаются. Извлекайте только разрешённые схемой приложения поля. Экранируйте сообщения в соответствии с контекстом вывода. При `new ValidationOptions(skipUnknownFields: false)` поле без правила вызывает `LogicException`, а не обычное нарушение валидации. Объекты и ресурсы остаются заимствованными. Нестрогое сравнение объектов использует собственную семантику PHP и требует сравнимых графов объектов: ошибка рекурсивного сравнения передаётся вызывающему коду, а не превращается в успех или обычное нарушение. Библиотека скрывает входные данные и параметры выполнения в аргументах собственных трассировок исключений; защита сторонних служб, пользовательских обратных вызовов и настройка журналирования остаются отдельной ответственностью приложения.

## Пути полей и отсутствующие значения

Правила индексируются путями полей. Точка обозначает вложенность, а `*` — каждый существующий элемент коллекции:

```php
$validator = $factory->createFrom([
    'profile.email' => 'required|email',
    'items.*.sku' => 'required|string',
    'items.*.tags.*' => 'string|length(1,50)',
]);
```

Отсутствующее поле представлено `FieldValue` с `present === false`; явно переданный `null` имеет `present === true`. Например, `profile.email` не проходит `required`, когда отсутствует `profile` или `email`. Для `items.*.sku` каждый существующий элемент получает отдельную цель с отсутствующим значением, если в нём нет `sku`.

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
    #[Validate('length(5,255)')]
    public string $email;

    #[When('status', 'published', then: 'required|string', else: 'nullable(string)')]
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

### Компонуемые условия (PHP 8.4+)

Используйте Componenta\Validation\Conditions вместе с When: equals(field, value) проверяет строгое равенство существующего поля заданному значению; anyFilled(...fields) и allFilled(...fields) проверяют заполненность связанных полей; not(condition) инвертирует логическое условие. Условия используют общую привязку шаблонов путей, отклоняют совпадающие разрешённые ссылки, различают отсутствие поля и явный null, считают false, ноль и '0' заполненными. Условия не формируют нарушения: When возвращает ошибки выбранной ветки.

Специализированные PHP-классы условной обязательности и запрета заменены композициями. Прежние строковые декларации и createNamed() сохраняют имена правил, идентификаторы и параметры сообщений. В новом программном коде используйте When и Conditions.

`FilledFields` учитывает текущее и указанные связанные поля. Границы `min` и `max` включительны, хотя бы одна обязательна. Например: `new FilledFields(['email', 'phone'], min: 2, max: 3)` или `filled_fields(2,3,"email","phone")`. Отсутствующая граница задаётся через `null`. Декларации `exactly_one`, `at_least_one`, `mutually_exclusive` являются сокращениями того же правила с едиными сообщениями о минимуме, максимуме и диапазоне.

### Программные проверки с обратным вызовом (PHP 8.4+)

`Componenta\Validation\Rule\Callback` адаптирует доверенный вызываемый объект или функцию к `RuleInterface`. Проверка получает текущие `FieldValue` и `RuleContext` и возвращает `true` или `Violations`. Правило можно передать непосредственно в `Validator` или включить в любую композицию. При делегировании другому правилу используйте `$context->evaluate($rule, $field)` для общего бюджета выполнения. Исключения и ошибки возвращаемого типа пробрасываются. Вызываемые функции задаёт приложение; строковый синтаксис не позволяет вызывать произвольные функции по пользовательским данным.

### Проверка поля колбэком в PHP 8.5

Колбэк в `#[Callback]` получает `FieldValue` и `RuleContext` при валидации. Он возвращает `true` при успехе или `Violations` при отказе. На одном поле можно указать несколько `#[Callback]` вместе с `#[Validate]`.

```php
use Componenta\Validation\Attribute\Callback;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Regex;

final class Invitation
{
    #[Validate('required')]
    #[Callback(self::validateInviteCode(...))]
    public string $inviteCode;

    private static function validateInviteCode(FieldValue $field, RuleContext $context): true|Violations
    {
        return (new Regex('/\A[A-Z0-9]{6}\z/'))->validate($field, $context);
    }
}
```

### Условия с callable в PHP 8.5

`#[WhenCallback]` принимает статическое замыкание без захвата переменных или first-class callable. При валидации условие получает `FieldValue` и `RuleContext`, возвращает `bool` и выбирает ветку `then` или `else`. Для пропуска ложной ветки опустите `else` или передайте `null`; пустая декларация считается ошибкой.

В `then` и `else` можно передать строку правил или callback валидации. Функция обратного вызова получает `FieldValue` и `RuleContext`, возвращает `true` или `Violations`. Выполняется только выбранная ветка. Если `else` не задана, ложное условие означает пропуск проверки.

```php
use Componenta\Validation\Attribute\WhenCallback;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Email;

final class Publication
{
    #[WhenCallback(self::isPublished(...), then: self::validatePublishedEmail(...), else: 'nullable(email)')]
    public ?string $email = null;

    private static function isPublished(FieldValue $field, RuleContext $context): bool
    {
        $data = $context->data;
        return ($data['status'] ?? null) === 'published';
    }

    private static function validatePublishedEmail(FieldValue $field, RuleContext $context): true|Violations
    {
        return (new Email())->validate($field, $context);
    }
}
```

PHP 8.5.13 исправляет определение области видимости first-class callable в атрибутах трейтов. Для классов с `#[Callback]` или `#[WhenCallback]` приложение использует нативный провайдер даже при наличии скомпилированной карты валидации.

## Провайдеры development и production

Стандартная фабрика создаёт CompositeValidationProvider: ValidatableProvider, явная карта сервисов ConfigKey::VALIDATORS_MAP, затем AttributeValidationProvider. Сам пакет работает одинаково во всех окружениях.

Пакет componenta/validation-app регистрирует ValidationBuilder в app.builders. Команда app:build экспортирует полностью представимые определения из стандартных Validate, Field и ValidatedBy. Карта содержит «класс → поле → строка правил» либо «класс → имя сервиса валидатора». Без вычисления аргументов экспортируются строковые литералы, выражения имени класса и null для Validate::as.

В production фабрика вставляет MapValidationProvider перед AttributeValidationProvider. Классы с пользовательскими атрибутами, объектами правил, динамическими аргументами или конфликтующими объявлениями целиком обрабатываются через Reflection. Частичная карта для DTO не создаётся. Field задаёт алиас с приоритетом над Validate::as; сам по себе он не добавляет правило. Для отсутствующей записи MapValidationProvider возвращает null, после чего композит обращается к атрибутному провайдеру.

Приватные свойства предков сохраняют собственные правила. Они обрабатываются после обычных свойств, начиная с ближайшего предка. Если приватные свойства разных классов имеют одинаковые имена, задайте разные имена полей; повторные привязки отклоняются. Для таких классов используется нативная обработка вместо скомпилированной карты.

Правила создаются через текущую RuleFactoryInterface, валидаторы — через ValidatorFactoryInterface. Каждый provide() создаёт свежие атрибутные правила и их вложенные аргументы. Сервис валидатора сохраняет время жизни из DI. Повторные validate() используют состояние полученного валидатора.

Приложение заменяет фабрику ValidationProviderInterface через ConfigProvider, зарегистрированный после провайдеров пакетов. Пользовательский провайдер используется целиком, включая возвращаемый им null. Фабрика может вернуть уже существующий экземпляр провайдера.

При отсутствии или повреждении карты работает атрибутный провайдер. Runtime не запускает сборку и не записывает кеш. Путь задаётся Componenta\Validation\App\ConfigKey::MAP_FILE; по умолчанию это var/cache/build/validators.php. Единственный PHP-файл карты развёртывается вместе с соответствующим исходным кодом.

## Строковый синтаксис правил

```php
$rules->createRule('email');
$rules->createRule('required|email|length(5,255)');
$rules->createRule('sometimes(nullable(email))');
$rules->createRule('oneof(email,phone)');
$rules->createRule('arrayof(required|uuid)');
$rules->createRule('in("001",1,true,null)');
$rules->createRule('exclude_if("draft",true,required)');
$rules->createRule('when("status","published",required,email)');
$rules->createNamed('nullable', [new Email()]);
```

Все декларации используют строгий синтаксис вызовов. Аргументы — числа, `true`, `false`, `null`, строки в двойных кавычках с экранированием JSON либо вложенные правила. Число, которое невозможно точно представить в машинном типе, следует передать строкой, если контракт правила допускает точную десятичную строку. Например, `max("9223372036854775809")`.

`|` объединяет проверки в `AllOf`. Модификаторы оборачивают конкретное правило: `nullable(email)` пропускает только явно переданный null, а `sometimes(email)` — только отсутствие поля. `exclude_if` не удаляет данные. Соседние правила и внешние композиции не пропускаются неявно. Если нужно исключить всю группу, оберните её целиком.

Декларации с двоеточиями и неявная область действия модификаторов не поддерживаются. Используйте `required|nullable(email)`, чтобы сохранить обязательность поля, и `exclude_if("field",true,required|email)`, чтобы условно пропустить всю группу. Отсутствие вложенного правила и ошибочные декларации отклоняются.

`IfThen` и `IfElse` доступны программно. Для условий на основе поля используйте `When::forField()`, строковое правило `when` или атрибут `#[When]`. Для пользовательских функций и фабрик используйте типизированные аргументы `createNamed()`.

## Встроенные правила

Пакет содержит правила обязательности, типов, строк, чисел, сравнений, дат, массивов, условий, паролей, загрузки файлов, базы данных и композиции. Основные имена:

```text
required, present, missing, is_null, not_null, filled, accepted, declined
nullable, sometimes, prohibited, literal, in, not_in, enum
string, int, float, array, numeric, boolean, json, ascii
email, phone, url, regex, not_regex, alpha, alpha_num, alpha_dash, length
starts_with, ends_with, contains, lowercase, uppercase, hostname, mac_address, hex_color
uuid, ulid, semver, ip, cidr, isbn, bic, luhn
country, currency, language, locale, iban
range, min, max, positive, negative, decimal, digits, multiple_of
confirmed, equals, not_equals, gt, gte, lt, lte
date, date_time, date_range, date_format, time, timezone
before, before_or_equal, after, after_or_equal
count, distinct, required_keys, allowed_keys
required_if, required_unless, required_with, required_without, required_with_all, required_without_all
prohibited_if, prohibited_unless, exactly_one, at_least_one, mutually_exclusive, exclude_if, when
password, uploaded_file, file_size, mime_type, file, file_extension, image, image_dimensions, aspect_ratio
exists, unique, allof, oneof, arrayof, sequential
```

`OneOf` всегда проверяет альтернативы до первого успеха. `ValidationOptions::stopOnFirstFailure` определяет только состав ошибок, когда не прошла ни одна альтернатива, но не меняет логический результат. Predicate-методы композитов проверяют дочерние правила через `RuleInterface::validate()`, поэтому пользовательскому правилу достаточно реализовать опубликованный интерфейс.

Правила изображений используют общий читатель `componenta/image-metadata` и неизменяемый объект `Dimensions`. Правила MIME используют результат `Componenta\Mime\MimeType` детектора 3.x. В программные списки разрешённых типов и `createNamed()` можно передавать строки или объекты `Componenta\Mime\MimeType` без параметров. Правила изображений принимают необязательный `ImageMetadataReaderInterface`; `RuleFactory` использует настроенный читатель или штатный читатель по умолчанию. `RuleFactoryFactory` получает явно зарегистрированный сервис и отклоняет неправильные привязки.

Разрешённые MIME-типы проверяются точным сравнением конкретных типов и подтипов без учёта регистра; шаблоны со звёздочками отклоняются как ошибки конфигурации. Имена файлов и MIME-типы, указанные клиентом, не используются для определения содержимого. Определение MIME-типа эвристическое и само по себе не подтверждает безопасность файла.

Стандартное правило `file` проверяет статус загрузки до размера и MIME. `MimeType` отклоняет ошибочную загрузку без вызова `getStream()`. При заданном ограничении на размер загруженный файл должен сообщать свой размер.


### Специализированные контракты

- `semver` проверяет синтаксис SemVer 2.0.0 без сравнения версий; `ulid` проверяет 128-битное представление Crockford Base32, включая границу переполнения.
- `luhn` принимает строки из двух или более цифр ASCII с корректной контрольной суммой. `isbn` принимает ISBN-10/13 без разделителей, проверяет контрольную цифру и исключает префикс ISMN 979-0. Эти проверки не подтверждают существование или выдачу идентификатора. `bic` проверяет только синтаксис ISO 9362, не наличие записи в справочнике.
- `country`, `currency`, `language`, `locale` требуют `composer require symfony/intl:^8.0`. Используются установленные наборы кодов ICU: двухбуквенные коды стран в верхнем регистре, трёхбуквенные коды валют в верхнем регистре (включая исторические, если они есть в справочнике), двух- и трёхбуквенные коды языков ISO 639-1/639-2 в нижнем регистре, канонические идентификаторы локалей (подчёркивания или дефисы, без смешивания). Это не проверка произвольного тега BCP 47 или статуса законного платёжного средства.
- `iban` требует `composer require jschaedl/iban-validation:^2.7`. Правило принимает IBAN в электронном формате в верхнем регистре, проверяет структуру страны, длину и контрольную сумму по установленному справочнику SWIFT. Существование счёта не проверяется. При необходимости нормализуйте пробелы, регистр и знаки явно до валидации.
- Отсутствие необязательной зависимости вызывает ошибку конфигурации при создании соответствующего правила, а не ошибку входных данных.

```php
$rules->createRule('digits(4,12)|luhn');
$rules->createRule('required|country');
$rules->createRule('semver');
$rules->createRule('sequential(file_size("2 MiB"),image_dimensions(320,4096,180,4096),aspect_ratio(16,9))');
```

`file_extension("png","jpg")` проверяет последнее расширение имени файла, переданного клиентом, без учёта регистра. Имя не подтверждает содержимое файла и не должно использоваться как доверенный путь сохранения. `image`, `image_dimensions(minWidth,maxWidth,minHeight,maxHeight,maxPixels)` и `aspect_ratio(width,height)` читают не более первого 1 МиБ доступного для чтения и позиционирования потока загрузки. Позиция восстанавливается, ошибки чтения распространяются. Поддерживаемые форматы: JPEG, PNG, GIF, WebP, AVIF и BMP. Проверяются закодированные размеры до применения ориентации EXIF. Границы размеров включительные, положительные целые или null (нужна хотя бы одна граница); соотношение сторон точное. Распознаваемый заголовок не гарантирует возможность полного декодирования или безопасность. Ограничения размера, MIME, безопасное декодирование и сохранение должны обеспечиваться отдельно. Проверки размеров и соотношения сторон уже отклоняют нераспознанные заголовки, поэтому отдельное правило `image` в этой последовательности избыточно. Метаданные не кешируются между правилами: поток может измениться. Предупреждения и замечания встроенного анализатора заголовков подавляются только на время его вызова; ошибки чтения потока и другие инфраструктурные исключения пробрасываются. Необязательная пятая граница ограничивает общее число закодированных пикселей включительно, без декодирования и переполнения целых чисел.

### Проверки

```bash
composer test
composer coverage
composer mutation
composer bench
```

CI проверяет PHP 8.4/8.5 с Config 4 и MIME Type Detector 3. Покрытие, мутации и производительность измеряются на PHP 8.5 с Config 4 / Detector 3. Интеграция с пакетами приложения проверяется отдельно.

## Пользовательские правила

```php
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;

final class AsciiUppercase implements RuleInterface
{
    public string $name {
        get => 'ascii_uppercase';
    }

    public function validate(
        FieldValue $field,
        RuleContext $context,
    ): true|Violations {
        if (is_string($field->value) && $field->value === strtoupper($field->value)) {
            return true;
        }

        return new Violations(
            new Violation($field->path, 'validation.ascii_uppercase.invalid'),
        );
    }
}
```

Правило получает снимок текущего поля и контекста. `$field->path`, `$field->present` и `$field->value` описывают проверяемое поле. `$context->data` содержит все подготовленные данные; `resolve($reference, $field->path)` разрешает межполевую ссылку, включая связанные wildcard-сегменты. `$context->history->fields` и `->rules` содержат завершённые проверки верхнего уровня, а не только успешные. `$context->now` возвращает копию общего момента времени текущего запуска.

Результат `Violations` обязан содержать хотя бы одно нарушение `Violation`. Для отказа без подробностей используйте идентификатор `validation.invalid`. Исключения конфигурации и инфраструктуры распространяются отдельно. Регистрируйте идентификатор нарушения в словаре; правило не должно добавлять секреты или полный контекст в параметры ошибки.

Используйте `RuleFactory::withFactory($names, $factory)` и `withAlias($alias, $target)` для создания новой фабрики без изменения прежних регистраций. Пользовательская фабрика получает массив позиционных типизированных аргументов и самостоятельно проверяет свой контракт. Сигнатуры встроенных правил регистрируются вместе с их фабриками. Вложенные правила и литералы передаются как типизированные аргументы; отдельный режим регистрации композиций не нужен. `createRules(iterable $definitions)` возвращает стабильную коллекцию `RuleCollectorInterface` (штатная реализация — `Rules`) и однократно читает одноразовые источники. `When` принимает вызываемое условие; для строгого сравнения другого поля используется `When::forField($field, $expected, $then, $else)`. Атрибут принимает поле и ожидаемое значение раздельно.

## Ключи конфигурации

| Ключ | Назначение |
|---|---|
| `ConfigKey::VALIDATORS_MAP` | Явная карта `entry id → validator service`. |
| `ConfigKey::DICTIONARY` | Пользовательский словарь сообщений. |
| `ConfigKey::USED_LOCALES` | Загружаемые встроенные локали: `en_US`, `fr_FR`, `de_DE`, `ru_RU`, `es_ES`, `es_US`. `Dictionary::loadAll()` загружает все шесть. |
| `ConfigKey::DEFAULT_LOCALE` | Локаль по умолчанию для приложения; форматтеру локаль передаётся явно. |

Основной `ConfigProvider` регистрирует `ValidatorFactoryInterface`, `ValidationProviderInterface`, `RuleFactoryInterface`, `MessageFormatterInterface` и стандартную конфигурацию локалей.
