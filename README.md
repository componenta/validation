# Componenta Validation

Validation library for PHP 8.4+ with Componenta Config 4 and MIME Type Detector 3.x. It provides immutable validators, composable rules, attribute metadata, mapped validators, localized messages, nested and wildcard field paths, and framework-neutral factories.

## Installation

```bash
composer require componenta/validation
```

For Componenta application discovery and generation of production validator factories, also install:

```bash
composer require componenta/validation-app
```

The core package can be used without `componenta/app` or `componenta/validation-app`.

## Quick start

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
    $errors = MessageFormatter::fromDefaults()->formatAll($result, 'en_US');
}
```

When the package is wired through its `ConfigProvider`, inject `ValidatorFactoryInterface`:

```php
$validator = $factory->createFrom([
    'email' => 'required|email|length(5,255)',
]);
```

`ValidatorInterface::validate()` accepts iterable input, including arrays, rewindable iterators, and one-shot generators. The validator retains a per-call array of values for traversal and cross-field checks. A shared iterable instance is read once per call. Recursive collections raise `InvalidArgumentException`.

`validate()` returns `true` on success or a nonempty immutable `Componenta\Validation\Error\Violations` on rejection. Its `items` preserve global evaluation order; `groupByPath()` groups metadata by canonical field path. Format explicitly using `MessageFormatter::formatAll($result, $locale)`: every field maps to a nonempty list of messages. For a JSON object including numeric field names, encode `(object) $errors`. To throw on rejection, use `(new Componenta\Validation\ValidationEnforcer($validator))->enforce($data, $options)`. Optional `ValidationOptions` controls `stopOnFirstFailure`, `skipUnknownFields` and application attributes only. Every run begins with empty history; formatting does not belong to validation. A ValidationException has a fixed default message; read its `violations` for field paths and diagnostics. Unknown-field exception paths are escaped for safe single-line diagnostics. A history entry pairs a completed top-level field path with its rule name. `History::lastField` and `lastRule` are constant-time projections; the full `fields` and `rules` lists require linear work. Bundled message templates live only in dictionaries. Missing message IDs or required placeholders are formatting configuration exceptions. Use `::` for a literal colon in a template.

## Optional services

Database, MIME and modern password policy services are optional. The default DI factory uses these services only when the container has them:

- `Cycle\Database\DatabaseInterface` enables `exists` and `unique`;
- `Componenta\Detector\MimeTypeDetectorInterface` enables `mime_type` and MIME restrictions in `file`;
- `Componenta\Stdlib\PasswordValidatorInterface` enables `password`.

All other bundled rules remain available without these services. A manually created `RuleFactory` accepts the same dependencies as nullable constructor arguments.

The `email` and `phone` rules delegate raw-string checks to `componenta/email` and `componenta/phone`. Validation retains mixed-input type checks, field paths and localized errors. No normalization or value-object construction is performed. Syntax validation does not make an address safe for shell arguments, raw headers or HTML; use a mail transport with structured addresses and context-appropriate escaping. For `phone`, the optional region remains both the parsing hint and the required detected region; omitting it requires parsing without a regional hint.

## Password validation

Configure an implementation of `Componenta\Stdlib\PasswordValidatorInterface` with a maintained blocklist, appropriate length/byte limits for the chosen hasher and, optionally, a strength estimator. The `password` rule delegates checks to that service and accepts no string parameters. The optional third `RuleFactory` argument is `passwordValidator`. No policy is implicitly created if the service is absent; requesting the rule then fails.

Use `#[Validate('password|confirmed("password_confirmation")')]` for declarative validation, or construct `Componenta\Validation\Rule\Password` with the validator for programmatic use. The rule forwards only the original password (not other form fields), maps typed violations to localized messages and propagates provider failures. For context-aware blocklist or estimation checks, use an application-specific rule that passes explicitly selected terms to the password validator.

Apply this rule when establishing or changing credentials, not when verifying existing passwords during login. A maintained blocklist is required for a production password-acceptance policy; do not configure an empty list merely to make the rule available.

**Migration from Validation 3:** the composition flags, parameterized `password:min,flags,confirmationField` syntax and direct `#[Password]` attribute have been removed. Configure the password validator service, use `#[Validate('password')]` instead, and compose with the separate `confirmed` rule as needed. The old composition/confirmation-specific message IDs are removed; the `validation.password.too_short` message no longer expects a minimum-length placeholder. See `MIGRATION-v4.md` for details.

## Resource limits

Each `Validator::validate()` has an independent budget. `ValidatorFactory` accepts an optional PSR clock and `ValidationLimits`; `ValidatorFactoryFactory` resolves explicitly registered `Psr\Clock\ClockInterface` and `ValidationLimits` services, otherwise using the same defaults as `Validator`. These settings apply to validators constructed from rules, not to externally supplied validator services. Override the immutable policy with
`$validator->withLimits(new ValidationLimits(maxInputNodes: 5000, maxRecordLookups: 50))` (import `Componenta\Validation\ValidationLimits`). Defaults:

| Limit | Default | Counts |
| --- | ---: | --- |
| maxDepth | 64 | Nested input collections; root depth is zero |
| maxInputNodes | 100000 | Entries, including iterator yields with repeated keys and shared collections at each occurrence |
| maxInputBytes | 16777216 | String keys and values in input, in bytes (not stream contents) |
| maxTargets | 100000 | Traversal visits, including unruled paths, wildcard expansion and synthesized missing paths |
| maxPathBytes | 16777216 | Cumulative encoded path bytes visited during traversal and rule evaluation |
| maxRuleEvaluations | 100000 | Top-level and stock composite child rule invocations |
| maxViolations | 10000 | Retained violation count, including intermediate composite aggregates |
| maxRecordLookups | 1000 | Attempts by the stock Exists and Unique rules to consult their lookup |
| maxPairwiseComparisons | 1000000 | Native pairwise comparisons in Distinct, In and NotIn (loose comparison or strict array values) |
| maxDivisibilityWork | 16777216 | Conservative cumulative decimal work in MultipleOf: (value width + divisor width) × divisor width |

Strict membership searches use a small native scan or a lazy type-sensitive index for non-array values. Loose membership and strict array membership charge each actual comparison to the shared pairwise budget before executing it; a standalone In or NotIn predicate uses its own default pairwise budget for these paths. Strict array identity, NAN, signed zero, and borrowed object/resource identity retain native PHP semantics.

The divisibility estimate uses the raw string length (minimum 1), native integer text length, or a conservative width of 32 for a float. Integer/integer checks use the native fast path and do not spend decimal work. The budget includes divisor preparation even if cached. Exhaustion aborts; arithmetic within the budget remains exact. A standalone MultipleOf call uses its own default work budget. Validation explicitly uses Number's decimal comparison contract, not native binary64 ordering. The underlying Divisor per-operand limit is replaced by the validation work budget; explicitly disabling it is appropriate only for trusted inputs.

Limits are inclusive; null explicitly disables an individual limit. Arrays yielded by an iterator are charged to the run-wide input budget before the next yield, even if overwritten later. A retained array receives credit for its already charged entries and bytes during final materialization; growth after reference changes is charged in addition, and discarded arrays never refund spent budget. Nested iterators are consumed only for retained values, with their yields charged independently. Exceeding one throws
`Componenta\Validation\Exception\ValidationLimitExceeded` with its `limit` name. This is an aborted validation, not a successful result or a normal rule failure. Handle it at the application boundary. A stop-on-first-failure option does not bypass input materialization limits. Use `RuleContext::evaluate($rule, $field)` in custom composite rules to share the evaluation budget. The stock walker reuses a completed shared parent expansion for adjacent wildcard declarations ending in a literal, and can skip a missing-field pass when all matching parents contain the key. A replay of cached parents still counts as visits. Custom walkers receive the shared TraversalBudgetInterface and must charge each visited path with visit(), including intermediate and repeated visits. Arbitrary custom callbacks and external services still require their own limits. Transport body limits, upload size limits and database timeouts remain application responsibilities.

PCRE backtracking, recursion and JIT stack exhaustion also abort via `ValidationLimitExceeded` (`pcre.backtrack`, `pcre.recursion`, `pcre.jitStack`). Both positive and negative regex rules preserve this exception: an interrupted match cannot be interpreted as a successful non-match. A syntactically valid pattern is not rejected at construction merely because the empty-subject probe exhausts a PCRE runtime limit; the actual match still enforces the limit.

Use `sequential(string,length(1,255),email,unique("users","email"))` to avoid invoking expensive rules on malformed input. Pipes intentionally retain all failures. A parent count failure does not automatically suppress separately declared wildcard child rules; guard collection size first or compose with `sequential(count(null,100),arrayof(...))` (replace the ellipsis with a real child rule).

Provider entry IDs, rule declarations and lookup identifiers must come from trusted application configuration. For public selectors, map explicitly allowed values to known validators. Validation does not sanitize data or construct a safe DTO; unknown fields are skipped by default. Extract only fields permitted by the application schema. Escape formatted messages for their output context. `new ValidationOptions(skipUnknownFields: false)` reports an unconfigured field as a `LogicException`, not a normal input violation. Objects and resources remain borrowed. Loose object comparison follows native PHP equality and requires comparable object graphs: a native recursion error propagates, rather than becoming a successful validation or ordinary violation. The library redacts input and execution options in its own exception trace parameters; application callbacks, external services and logging configuration remain separate responsibilities.

## Field paths and missing values

The presence rules share one emptiness policy: `null`, empty arrays and strings consisting entirely of Unicode White_Space characters or NUL are empty. Invalid UTF-8 is nonempty data; a rule requiring text must check its encoding independently. `false`, `0` and `'0'` remain filled.

Rules are keyed by field path. Dot notation addresses nested values and `*` addresses every existing collection item:

```php
$validator = $factory->createFrom([
    'profile.email' => 'required|email',
    'items.*.sku' => 'required|string',
    'items.*.tags.*' => 'string|length(1,50)',
]);
```

Missing fields are represented by `FieldValue` with `present === false`; an explicitly supplied null has `present === true`. For example, `profile.email` fails `required` when `profile` or `email` is absent. For `items.*.sku`, every existing item receives its own missing-field target when `sku` is absent.

## Attributes

`AttributeValidationProvider` builds validator definitions from property attributes in development:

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

The field-name priority is:

1. `#[Field('name')]`;
2. `#[Validate(..., as: 'name')]`;
3. the PHP property name.

Direct rule attributes are instantiated as rules. `RuleAttribute` subclasses such as `#[Exists]`, `#[Unique]`, and `#[When]` are hydrated through `RuleFactoryInterface`, so service-backed rules receive their configured dependencies.

A class may delegate validation to a validator service:

```php
use Componenta\Validation\Attribute\ValidatedBy;

#[ValidatedBy(CreateUserValidator::class)]
final class CreateUserCommand
{
}
```

Pass the name of a class or interface that implements `ValidatorInterface`. `ValidatorFactoryInterface::create()` resolves that name as a service ID, including explicit factories and interface mappings. Use `ConfigKey::VALIDATORS_MAP` for other service IDs. Combining `#[ValidatedBy]` with property validation rules raises `InvalidArgumentException`.

### Composable conditions (PHP 8.4+)

Use Componenta\Validation\Conditions with When: equals(field, value) checks strict equality of a present reference; anyFilled(...fields) and allFilled(...fields) check related field presence and non-empty values; not(condition) negates a boolean predicate. Conditions share wildcard binding with all rules, reject duplicate resolved references, distinguish absent fields from explicit null, and treat false, zero and '0' as filled. They do not produce violations. A When composition returns the selected branch's own diagnostics.

The former required_if, required_unless, required_with, required_with_all, required_without, required_without_all, prohibited_if and prohibited_unless PHP classes have been replaced by compositions. Their string declarations and createNamed() forms retain the original diagnostic metadata. Use When with Conditions for new programmatic code.

`FilledFields` counts the current field and specified related fields. It accepts inclusive `min` and `max` bounds (at least one is required). Example: `new FilledFields(['email', 'phone'], min: 2, max: 3)` or `filled_fields(2,3,"email","phone")`. An absent bound is `null`. The declarations `exactly_one`, `at_least_one`, and `mutually_exclusive` are shortcuts for the same rule, using the canonical min/max/range diagnostics.

### Programmatic callbacks (PHP 8.4+)

`Componenta\Validation\Rule\Callback` adapts a trusted callable to `RuleInterface`. The callable receives the current `FieldValue` and `RuleContext` and must return `true` or `Violations`. It can be passed directly to `Validator` or nested in any rule composition. When delegating to another rule, use `$context->evaluate($rule, $field)` to share the execution budget. Exceptions and invalid return types propagate. Callables are application code, not values to resolve from user input; the string grammar does not expose arbitrary callable execution.

### Field callbacks in PHP 8.5

`#[Callback]` receives `FieldValue` and `RuleContext`. It returns `true` on success or `Violations` on failure. A field can declare several `#[Callback]` attributes alongside `#[Validate]`.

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

### Callable conditions in PHP 8.5

`#[WhenCallback]` accepts a capture-free static closure or a first-class callable. The condition receives `FieldValue` and `RuleContext` during validation. It returns a boolean to select `then` or `else`. Omit `else` or pass `null` to skip the false branch; an explicit empty declaration is invalid.

Each branch accepts a rule string or a validation callback. During validation a callback receives `FieldValue` and `RuleContext` and returns `true` or `Violations`. Only the selected branch runs. An omitted `else` branch skips validation when the condition is false.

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

PHP 8.5.13 fixes scope resolution for first-class callables declared in trait attributes. The native provider handles classes using `#[Callback]` or `#[WhenCallback]` when the application uses a compiled validation map.

## Development and production providers

The default factory creates CompositeValidationProvider in this order: ValidatableProvider, explicit services in ConfigKey::VALIDATORS_MAP, then AttributeValidationProvider. The core works the same way in every environment.

With componenta/validation-app, app:build exports complete validation definitions using the exact built-in Validate, Field and ValidatedBy attributes. The artifact maps class names to field-to-rule strings or validator service names. String literals, class-name expressions and a null Validate::as can be exported without evaluating arguments.

Production inserts MapValidationProvider before AttributeValidationProvider. A class with custom attributes, rule objects, dynamic arguments or conflicting declarations is omitted from the map and handled entirely through native attributes. Field determines an alias and has priority over Validate::as; it does not define a rule itself. An absent entry returns null from MapValidationProvider so the composite can delegate to the next provider.

Inherited private properties retain their own rule declarations. They are processed after ordinary reflected properties, starting with the nearest ancestor. Assign distinct field aliases if private declarations share a name; duplicate field mappings are rejected. Classes with inherited private validation attributes use native resolution instead of a compiled map.

Each provide() creates rules through the current RuleFactoryInterface and validators through ValidatorFactoryInterface. Native attributes and nested constructor arguments are fresh for each provided validator. Validator services follow their container lifetime. Repeated validate() calls retain the returned validator's own state.

An application factory registration for ValidationProviderInterface, supplied after the package ConfigProviders, replaces the default provider entirely. Its returned provider is used directly, including null results. Existing provider instances can be returned from that factory.

Missing or invalid artifacts fall back to native attributes without starting a build. Configure the path with Componenta\Validation\App\ConfigKey::MAP_FILE. The single generated PHP file and matching source code belong to one deployment.

## Rule syntax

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

Use the typed call grammar for all declarations. Arguments are numbers, `true`, `false`, `null`, JSON double-quoted strings, or nested rules. Quote decimals that cannot be represented exactly in native PHP numeric types when the rule supports decimal strings, e.g. `max("9223372036854775809")`.

Pipes compose rules with `AllOf`. Modifiers wrap their own child: `nullable(email)` skips explicitly present null; `sometimes(email)` skips absence. `exclude_if` does not remove input. Siblings and enclosing groups are not implicitly skipped. Wrap the whole group to skip it.

Colon declarations and implicit modifier scope are not supported. Use `required|nullable(email)` to preserve the preceding required constraint and `exclude_if("field",true,required|email)` to conditionally skip an entire group. Missing nested rules and malformed definitions are rejected.

`IfThen` and `IfElse` remain available programmatically. Use `When::forField()`, the `when` string rule, or `#[When]` for field-based conditions. Use `createNamed()` to supply typed arguments directly.

## Built-in rules

The package includes required/optional, scalar type, string, numeric, comparison, date, array, conditional, password, upload, database, and composite rules. Common names include:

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

`OneOf` evaluates alternatives until one succeeds, or all fail, unless a configuration, infrastructure or resource-limit exception aborts evaluation. `ValidationOptions::stopOnFirstFailure` does not change the logical truth of a completed disjunction. It retains only the first failed branch instead of aggregating every failed branch, so it can also reduce the aggregate violation budget consumed; an exhausted budget aborts validation even if a later unexecuted alternative would succeed. Composite predicate methods evaluate children through `RuleInterface::validate()`, so custom rules need only implement the published interface.

The `mime_type` and `file` rules use the MIME Type Detector 3.x nullable `Componenta\Mime\MimeType` result. Image rules use the shared `componenta/image-metadata` reader and its immutable `Dimensions` value. MIME restrictions are exact allowlists of concrete type/subtype strings, compared case-insensitively. Wildcard patterns are rejected as configuration errors. Client-supplied file names and MIME declarations are not used to determine the type. MIME detection is heuristic and does not independently establish upload safety. Programmatic allowlists and `createNamed()` accept bare MIME strings or parameter-free `Componenta\Mime\MimeType` instances. The image rules accept an optional `ImageMetadataReaderInterface`; `RuleFactory` uses its configured reader or the native reader by default. `RuleFactoryFactory` resolves an explicitly registered reader service and rejects invalid bindings.

The stock `file` rule validates upload status before size or MIME access. `MimeType` rejects failed uploads without calling `getStream()`. A configured size limit requires the uploaded file to report a size.


### Specialized contracts

- `semver` validates SemVer 2.0.0 syntax (no version ordering); `ulid` validates the 128-bit Crockford Base32 encoding including overflow boundaries.
- `luhn` accepts ASCII digit strings of at least two digits with a valid checksum. `isbn` accepts compact ISBN-10/13, rejecting incorrect check digits and the ISMN prefix 979-0. Neither establishes existence or assignment. `bic` checks ISO 9362 lexical structure only, not registry membership.
- `country`, `currency`, `language`, and `locale` require `composer require symfony/intl:^8.0`. They validate against installed ICU code datasets: uppercase country alpha-2, uppercase currency alpha-3 (including historical codes where present), lowercase ISO 639-1/639-2 language codes, and canonical locale IDs (underscore or hyphen separators, without mixing them). These are not arbitrary BCP 47 or legal-tender checks.
- `iban` requires `composer require jschaedl/iban-validation:^2.7`. It accepts uppercase electronic-format IBAN strings only, validates country-specific structure, length and checksum using the installed SWIFT registry, and does not verify an account's existence. Spaces, lowercase and punctuation must be normalized explicitly by the caller if desired.
- Optional dependency absence is a configuration error when constructing a corresponding rule, not an input validation failure.

```php
$rules->createRule('digits(4,12)|luhn');
$rules->createRule('required|country');
$rules->createRule('semver');
$rules->createRule('sequential(file_size("2 MiB"),image_dimensions(320,4096,180,4096),aspect_ratio(16,9))');
```

`file_extension("png","jpg")` inspects the final extension of the client-provided filename (case insensitive), not file contents. Do not trust that name for storage or security decisions. `image`, `image_dimensions(minWidth,maxWidth,minHeight,maxHeight,maxPixels)` and `aspect_ratio(width,height)` inspect at most the first 1 MiB of a readable, seekable upload stream. They restore the original position and propagate stream errors. Image types: JPEG, PNG, GIF, WebP, AVIF and BMP. Encoded dimensions are used before EXIF orientation; dimension bounds are inclusive, positive integers or null (at least one bound), and the ratio is exact. A recognizable header does not establish full decodability or safety. Dimension and ratio checks already reject unrecognized headers, so an additional `image` check is redundant in that sequence. Metadata is not cached across rules because upload streams may be mutable. Native header parser warnings/notices are suppressed in a scoped handler; stream and other infrastructure errors still propagate. Apply appropriate file size, MIME, decoding and storage policies separately. The optional fifth constraint limits total encoded pixels inclusively, without decoding or overflowing native integers.

### Verification

```bash
composer test
composer coverage
composer mutation
composer bench
```

CI tests PHP 8.4/8.5 with Config 4 and MIME Type Detector 3. Coverage, mutation and benchmark measurements run on PHP 8.5 with Config 4 / Detector 3. Integration with application-level consumers is separate from this library's CI.

## Custom rules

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

A rule receives a field and execution snapshot. `$field->path`, `$field->present`, and `$field->value` describe the current field. `$context->data` contains all prepared input. Resolve cross-field references with `$context->resolve($reference, $field->path)`. `$context->history->fields` and `->rules` record completed top-level checks, not only successful ones. `$context->now` returns a defensive copy of the run's reference time.

A `Violations` result must contain at least one `Violation`. For a generic rejection use the `validation.invalid` message ID. Configuration and infrastructure exceptions propagate separately. Register violation IDs in the message dictionary. Do not include secrets or an execution context in violation parameters.

Use `RuleFactory::withFactory($names, $factory)` and `withAlias($alias, $target)` to derive a new factory without changing earlier registrations. Custom factories receive a positional array of typed arguments and enforce their own argument contract. Built-in signatures and factories are registered together. Nested rules and literals are passed as typed arguments; no separate composite registration mode is necessary. `createRules(iterable $definitions)` returns a stable `RuleCollectorInterface` (the standard factory returns `Rules`) and does not reconsume one-shot sources. `When` accepts a callable condition; use `When::forField($field, $expected, $then, $else)` for strict field equality. The attribute accepts a separate field and expected value. A canonical registration replaces an existing alias of the same name; an alias cannot shadow an existing canonical registration.

## Configuration keys

| Key | Purpose |
|---|---|
| `ConfigKey::VALIDATORS_MAP` | Explicit entry-id to validator-service map. |
| `ConfigKey::DICTIONARY` | Custom message dictionary. |
| `ConfigKey::USED_LOCALES` | Loaded bundled locales: `en_US`, `fr_FR`, `de_DE`, `ru_RU`, `es_ES`, `es_US`. `Dictionary::loadAll()` loads all six. |
| `ConfigKey::DEFAULT_LOCALE` | Application-level locale default; the formatter still requires an explicit locale. |

The core `ConfigProvider` registers `ValidatorFactoryInterface`, `ValidationProviderInterface`, `RuleFactoryInterface`, `MessageFormatterInterface`, and default locale configuration.
