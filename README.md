# Componenta Validation

[Русский](README.ru.md)

Data validation for PHP 8.4+. Composable rules, typed declarations, nested field paths, native attributes and localized error messages, without an application framework dependency.

## Installation

```bash
composer require componenta/validation
```

Validation 4 requires PHP 8.4+, `ext-mbstring`, Componenta Config 4.1 and MIME Type Detector 3. Callable expressions in attributes require PHP 8.5; for trait-scoped callables use 8.5.13 or later. This development branch may depend on unpublished revisions; its CI explicitly selects compatible candidates.

## Quick start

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
    $errors = MessageFormatter::fromDefaults()->formatAll($result, 'en_US');
}
```

The example fails for the email field and accepts the missing optional website. `validate()` accepts arrays and other iterables and returns exactly `true` or a nonempty immutable `Violations` object.

Each violation contains a field path, a message ID and scalar parameters. Use `groupByPath()` for grouped metadata or `MessageFormatter::formatAll()` for a field-to-message-list map. Built-in dictionaries: `en_US`, `ru_RU`, `fr_FR`, `de_DE`, `es_ES`, `es_US`. Formatting is independent of validation.

To throw on ordinary rejection:

```php
use Componenta\Validation\ValidationEnforcer;

(new ValidationEnforcer($validator))->enforce($data);
```

The exception implements `ValidationExceptionInterface` and exposes `violations`. Configuration, infrastructure and resource-limit exceptions propagate separately.

## Rules and composition

Rules may also be constructed directly:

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

| Declaration | Behavior |
| --- | --- |
| `required\|email` | All constraints must succeed; collect failures. |
| `sequential(required,email)` | Stop at the first failing child. |
| `oneof(email,phone)` | Accept if any child succeeds. |
| `sometimes(email)` | Skip an absent field. |
| `nullable(email)` | Skip an explicitly present null. |
| `arrayof(required\|string)` | Validate each array item. |
| `when("status","published",required)` | Select a branch using strict field equality. |

The factory accepts typed positional arguments: booleans, null, numbers, JSON-quoted strings and nested rules. Quote exact decimal bounds not representable by native PHP numeric types, e.g. `max("9223372036854775809")`. See the [complete rule reference](docs/rules.md).

## Nested fields

```php
$validator = new Validator($rules->createRules([
    'profile.email' => 'required|email',
    'items' => 'required|array(true)',
    'items.*.sku' => 'required|string',
    'items.*.quantity' => 'int|positive',
]));
```

Dots separate nested keys; `*` matches existing items. Escape literal dots, stars and backslashes. Exact paths take precedence over wildcard matches, then specificity and declaration order.

Missing values differ from explicit null. `required` rejects absent or empty values but accepts zero and false. An empty collection creates no wildcard child targets; declare a parent constraint when it must contain items.

## Attributes and integration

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

Resolve `CreateUser::class` using an `AttributeValidationProvider`. With the package's `ConfigProvider`, inject `ValidationProviderInterface` to resolve validators or `ValidatorFactoryInterface` to create one from a field-to-rule map via `createFrom()`.

The core does not require the Componenta application runtime. The separate `componenta/validation-app` package provides discovery and compiled maps.

## Optional services

DI factories take `Componenta\Config\ContainerValue`. Use `service()` for required dependencies and `findService()` for optional ones. Incompatible dependencies raise `InvalidContainerValueException`.

For direct construction, pass `new ValidatorFactory(new ContainerValue($services, $config))`. The factory resolves validators by service ID and keeps the `InvalidArgumentException` contract for invalid validators. The mapped and attribute-based service providers still use PSR-11.

| Feature | Dependency or service |
| --- | --- |
| `exists`, `unique` | `RecordLookupInterface` or Cycle database service. |
| MIME restrictions | `MimeTypeDetectorInterface`. |
| `password` | Configured `PasswordValidatorInterface`. |
| Image metadata | Native reader by default; optional `ImageMetadataReaderInterface`. |
| Country, currency, language, locale | `symfony/intl:^8.0`. |
| IBAN | `jschaedl/iban-validation:^2.7`. |

See [service configuration](docs/guide.md#optional-services).

## Resource limits and security

Each run has independent finite limits on input, depth, traversal, rule evaluations, retained errors and expensive operations. Use `ValidationLimits` and `Validator::withLimits()` to configure the policy. Exhaustion throws an exception implementing `ValidationLimitExceededInterface`, not a normal validation rejection.

Unknown fields are skipped by default; `new ValidationOptions(skipUnknownFields: false)` makes unconfigured paths a configuration error. Validation does not filter or sanitize data. Use explicit input mapping, authorization and output escaping. MIME and image-header checks do not prove upload safety; uniqueness checks do not replace database constraints.

Rule declarations, provider IDs and lookup identifiers must come from trusted application configuration. [Resource limits and defaults](docs/guide.md#resource-limits).

## Documentation

- [Usage and integration guide](docs/guide.md)
- [Built-in rules and parameters](docs/rules.md)
- [Migration from Validation 3](MIGRATION-v4.md)

## Development

```bash
composer test
composer coverage
composer mutation
composer bench
```

CI runs on PHP 8.4 and 8.5. Mutation testing and coverage require a coverage driver. MSI and covered MSI must both reach 90%.

MIT license.
