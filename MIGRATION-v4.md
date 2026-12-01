# Migration to Validation 4

Validation 4 changes rule execution, modifier scope, error representation and declarative argument handling. Both ValidatorInterface and RuleInterface return true or a nonempty immutable Violations. The old error collectors and message wrappers have been removed.

## Password

Register a `Componenta\Stdlib\PasswordValidatorInterface` service using a maintained blocklist, a `Componenta\Stdlib\PasswordPolicy` with limits compatible with the chosen password hasher, and an optional strength estimator. The default RuleFactoryFactory resolves this service from the container; for manual construction pass it as `passwordValidator` to RuleFactory.

- Replace parameterized `password:min,flags,confirmationField` declarations with `password` (no parameters). Set minimum and maximum lengths, byte limits and strength threshold in the service configuration.
- Replace direct `#[Password(...)]` attributes with `#[Validate('password')]`. Use `#[Validate('password|confirmed("password_confirmation")')]` when confirmation is required.
- Replace programmatic `new Rule\Password(min: ..., flags: ...)` with `new Rule\Password($validator)`.
- Remove composition flags. Character composition is no longer required; use a maintained blocklist and appropriate length limits. Do not supply an empty blocklist as a migration shortcut.
- Remove custom messages for `validation.password.missing_upper`, `missing_lower`, `missing_digit`, `missing_special` and `not_confirmed` under the same prefix. Use `validation.confirmed.not_match` for confirmation. The `validation.password.too_short` template no longer accepts `:min`; new policy failures use the `validation.password.*` message IDs.
- Apply the new policy at password establishment/change only. Do not revalidate an existing password on login. Existing stored hashes are not changed by this migration.

Without a configured validator, the declarative `password` rule is unavailable; a missing or invalid service cannot result in accepting an unchecked password.

The Email and Phone rules still check the raw input rather than normalize it. Install compatible published versions of `componenta/email`, `componenta/phone` and `componenta/password` (2.x).


## Rule implementations and callbacks

- Implement `validate(FieldValue $field, RuleContext $context): true|Violations` on custom rules. Use FieldValue::present() or FieldValue::missing() with a FieldPath for standalone rule execution.
- Custom walkers implement `walk(array $data, RuleCollectorInterface $rules, TraversalBudgetInterface $budget): iterable`. RuleCollectorInterface provides stable declaration lookup; get(string|FieldPath $path) returns null for an absent exact declaration. Standard Walker snapshots external collections once. Input is already materialized; call `$budget->visit($path)` before every visited path, including intermediate and repeated visits. Do not materialize again. Construct `Target` from a `FieldValue` and an optional `RuleInterface`. Its `field`, `path`, `value` and `present` properties are derived from that observation. Standalone `FieldValue::present()` snapshots array references; objects and resources remain borrowed.
- Read the current value and path through FieldValue. Read all materialized input through `$context->data`; resolve references using `$context->resolve($reference, $field->path)`.
- Pass `new ValidationOptions(stopOnFirstFailure: true, skipUnknownFields: false, attributes: [...])` as needed, instead of Context. There are no reserved attribute keys and no seed history. The context no longer exposes the rules map or root rule name. Every independent validation starts with empty history.
- Configure the rule schema through Validator construction or withRules(). To enforce rejection, use `new ValidationEnforcer($validator)` and call `enforce($data, $options)`. A ValidationException exposes the exact immutable `violations` result; infrastructure failures are not converted into validation rejection. Read field paths from `violations` rather than parsing the exception's fixed default message.
- `ValidationException` is final. Catch `ValidationExceptionInterface` to handle rejection across implementations and implement that interface to supply a custom exception with a `violations` property.
- Read completed top-level evaluations from `$context->history->fields` and `$context->history->rules`. These are projections of one sequence of paired path/rule entries. `last`, `lastField`, `lastRule` and count() expose the final observation and count; the history is not a success log. Context and ContextInterface have been removed.
- Return `Componenta\Validation\Error\Violations` with at least one `Violation`. The old `RuleFailure` class is removed. Do not construct an error collector inside a rule. A general rejection uses `validation.invalid`; empty failures are impossible through the constructor.
- Migrate Callback and WhenCallback functions and condition callbacks in When to the new field/context arguments. Conditions must return bool. In WhenCallback, omit else or pass null rather than an empty string. An explicitly empty declaration is rejected in either branch. For programmatic checks, use the public `Componenta\Validation\Rule\Callback` instead of the former internal `CallbackRule`.
- MessageFormatterInterface now accepts a Violation and locale. Violations contain metadata only, without formatting services or execution state. Use `MessageFormatter::formatAll($violations, $locale)` for a field-to-list projection. There is no `toArray()` method on validation results or per-validator locale/formatter configuration. `MessageFormatter` receives a `DictionaryInterface`. Construct `new Dictionary($messages)` or `Dictionary::fromDefaults($locales)` and use the dictionary's immutable `withMessages($locale, $messages)` to override templates. `Dictionary::loadAll()` returns a dictionary object. The formatter no longer has dictionary mutation methods. Built-in getMessages() methods are removed. A missing template or required placeholder throws a MessageFormattingExceptionInterface; write :: for a literal colon.
- Custom RuleFactoryInterface implementations must implement createNamed(string $name, array $arguments = []): RuleInterface and createRules(iterable $definitions): RuleCollectorInterface. The standard factory returns a stable Rules snapshot. RuleAttribute passes typed arguments directly. Replace mutable register()/alias() calls with withFactory()/withAlias() and retain the returned factory; existing instances are unchanged. A canonical registration supersedes an alias with the same name; registering an alias that conflicts with an existing canonical name is an error.
- Rules::withRule() takes a field path or pattern and a rule; it no longer uses the rule name as the field key.
- Replace `RuleCollectorInterface::has($path)` with `$rules->get($path) !== null` to check for an exact declaration. Use the declaration's pattern as the lookup key when checking a wildcard rule.

## Modifier scope

| Previous usage | Replacement |
|---|---|
| `new AllOf(new Nullable(), new Email())` | `new Nullable(new Email())` |
| `new OneOf(new Nullable(), new Email())` | `new OneOf(new IsNull(), new Email())` |
| `new Nullable()` for optional input | Explicitly choose Sometimes, Nullable, IsNull, or their composition according to the required absence/null semantics. |
| `new AllOf(new ExcludeIf('draft', true), new Required())` or `new ExcludeIf('draft', true, new Required())` | `new When(Conditions::not(Conditions::equals('draft', true)), new Required())` |

Nullable only skips an explicitly present null. Sometimes only skips a missing field. Require both to accept both states. A skipped child is successful, including inside OneOf. The `exclude_if` declaration builds a `When` with an inverted condition; it skips the wrapped rule, not the input data. The separate `ExcludeIf` class has been removed. Group modifiers in one Validate declaration when they are intended to wrap multiple checks; they do not affect separate attributes.

## Conditional rule composition

The dedicated PHP classes RequiredIf, RequiredUnless, RequiredWith, RequiredWithAll, RequiredWithout, RequiredWithoutAll, ProhibitedIf and ProhibitedUnless are removed. Their declarative names remain supported by RuleFactory (typed call syntax), as syntax sugar for canonical `When` compositions. Rejections now use the branch's `validation.required` or `validation.prohibited` message ID and parameters; configured condition values are not copied into violations. Replace direct attributes with Validate using the corresponding declaration.

For programmatic checks import Componenta\Validation\Conditions and Rule\When. Compose Required or Prohibited with equals(field, value), anyFilled(...fields), allFilled(...fields), or not(condition). For example, new When(Conditions::not(Conditions::allFilled('a', 'b')), new Required()) replaces RequiredWithout. The equivalent RuleFactory::createNamed('required_without', ['a', 'b']) uses the same canonical composition. The special cardinality declarations exactly_one, at_least_one and mutually_exclusive construct FilledFields with the corresponding bounds and its canonical diagnostics. The former conditional and cardinality message IDs are removed.

IfThen and IfElse are also removed: use new When($condition, $then) or new When($condition, $then, $else), respectively. The condition must be callable; replace string conditions with When::forField($field, $expected, $then, $else) or Conditions::equals(). For attributes, replace #[When('status:published', then: 'required')] with #[When('status', 'published', then: 'required')]. The expected value retains its exact PHP type; omit else or pass null to skip the false branch. When defaults to the name 'when'; pass name explicitly if the old rule name is required in History.

The selected branch of a composition consumes a separate rule-evaluation unit. Conditions validate all related references (including duplicate concrete references) even when a boolean result could otherwise short-circuit.

Replace AtLeastOne, ExactlyOne and MutuallyExclusive with Rule\FilledFields using min: 1, min: 1 and max: 1, or max: 1, respectively. Their declarative names are retained as shortcuts; use the canonical FilledFields violation IDs and parameters. For arbitrary inclusive bounds use FilledFields($fields, min: 2, max: 3) or filled_fields(2,3,"a","b"). The current field is always part of the group.

## Declarative syntax and strict parameters

Only the typed call grammar is supported. Rule names are matched case-insensitively. Invalid arity, invalid types, incomplete modifiers and empty pipe members fail rather than being ignored or coerced. Nesting is limited to 64 levels. Strings are double-quoted JSON strings; quote exact decimal bounds when they do not fit native numeric representation. Remove the third `composite` parameter from custom factory and alias registration: the grammar distinguishes rule references from literals without registration metadata.

| Removed declaration | Replacement |
| --- | --- |
| `length:5,255` | `length(5,255)` |
| `required\|nullable\|email` | `required\|nullable(email)` |
| `oneof:email,url` | `oneof(email,url)` |
| `arrayof:required\|email` | `arrayof(required\|email)` |
| `exclude_if:draft,true\|required\|email` | `exclude_if("draft",true,required\|email)` |
| `required_if:status,active` | `required_if("status","active")` |
| `int:strict` | `int(true)` |
| `regex:~^(a\|b)$~` | `regex("~^(a\|b)$~")` |
| `file:0,image/png` | `file(null,"image/png")` |

Choose argument types deliberately. For example, `in("001",1,true,null)` retains four distinct values and `when("status","published",required,email)` performs strict field equality. Do not mechanically convert separators inside strings or regular expressions.

For a file rule, an explicit null maximum means no size limit; an explicit zero means a zero-byte maximum. The old zero sentinel must be migrated to null.

`componenta/number` provides exact numeric comparisons and strict native integer parsing. The non-strict integer rule now requires a value representable as PHP int, and numeric rules reject NaN and infinity. Check any application-specific lexical restrictions separately.

## Additional contract changes

- Input and rule iterables must yield string or integer keys. Invalid key types are rejected rather than coerced to another field name. Valid duplicate keys retain normal PHP array semantics (the last value wins).
- Immutable field and context snapshots retain reference-free arrays through PHP copy-on-write. Reference slots are detached and nested iterators materialized where applicable; modified array branches acquire independent storage. This preserves native identity for unchanged shared arrays, including arrays containing `NAN`.
- Direct comparison predicates (`Equals`, `NotEquals`, `Confirmed`, `Distinct`, `In`, `NotIn`, and conditional comparisons through `Conditions::equals()`) reject cyclic array input before native PHP comparison, matching the input domain of `FieldValue`. Object/resource identities remain borrowed; loose comparison of objects retains native PHP semantics and requires comparable object graphs.
- Count treats a negative result from a custom `Countable::count()` as a broken provider contract (`UnexpectedValueException`), not as a valid collection size. Provider exceptions propagate in both invocation modes.
- Length checks valid UTF-8 code points regardless of process encoding; malformed UTF-8 is rejected. Distinct checks the presence of a configured nested key and uses type-sensitive equality in strict mode.
- Use DateRange for dates, Range for finite numeric values. Relative date constraints share one run reference time.
- UUID enforces the configured RFC variant and version; special nil/max values are opt-in. URL schemes are HTTP/HTTPS by default. SI and IEC file size units are distinct and size parsing is exact.
- Native rules and factory-backed attribute declarations execute in source declaration order. A property with one attribute implementing both supported rule roles is evaluated once.
- Validation options require actual booleans. Bundled dictionary names are allowlisted; custom locales require an explicitly supplied dictionary.
- Record existence and uniqueness can be delegated to RecordLookupInterface, with the Cycle adapter implementing scalar parameter binding. Uniqueness validation alone does not replace a database unique constraint.
- Validation results contain detached `Violation` metadata, not formatted messages, input values or the execution context. The former error collectors are removed.
- Required, Filled, Prohibited and related-field conditions use the same emptiness policy: null, empty arrays and strings consisting entirely of Unicode White_Space characters or NUL are empty. Invalid UTF-8 is nonempty data; use an encoding-aware rule when valid text is required. Zero and false remain filled.
- Composite validation providers reject direct and indirect provider cycles. Shared acyclic subchains remain valid.
- Membership rules serialize their configuration, not derived search indexes or diagnostic strings. Loose membership and strict array membership now spend the same pairwise-comparison budget as Distinct; standalone calls use its default limit. Strict non-array search preserves native identity without spending that quota. Restore only trusted PHP serialization payloads; PHP does not preserve resource handles across serialization.
- International codes and IBAN require opt-in packages as described in the [rule reference](docs/rules.md). Header-based image rules are bounded metadata checks, not full image decoding.
- Application-level DI, Validation App and Skeleton integration with the breaking contracts requires separate verification before deploying this major version.

- MIME allowlists now compare concrete type/subtype names case-insensitively. Wildcard entries are configuration errors; enumerate the permitted concrete types explicitly.

- Validation executions now use finite configurable resource limits. `Validator::withLimits()` adjusts the immutable policy. `ValidatorFactory` accepts a PSR clock and limits, and its container factory honors explicit `ClockInterface` and `ValidationLimits` services. Exceeding a limit throws `ValidationLimitExceeded` rather than returning a partial successful result. Custom composites should use `RuleContext::evaluate()` for child rules and `$context->budget->checkViolationCount()` before aggregating violations. Expensive rules charge the separate quotas using `$context->budget->consume(WorkType::RecordLookup)` or the appropriate `WorkType`. `remaining()` returns null for an unlimited category. See the [usage guide](docs/guide.md#resource-limits) for defaults and scope.

- Exact decimal divisibility now has a configurable cumulative `maxDivisibilityWork` budget. Exhaustion is reported separately from a mathematical non-match.

## Image and MIME integration

The image rules use `componenta/image-metadata:^1.0` and MIME rules require the extracted MIME value type returned by Detector 3.x (`Componenta\Mime\MimeType`). The rules keep their parameter lists and encoded-dimension semantics. Older Detector versions are no longer accepted by this branch.

Image rules accept an optional `ImageMetadataReaderInterface` (native reader by default). Direct and named MIME allowlists may contain the extracted MIME value objects, but neither parameterized types nor wildcard ranges are accepted. Config 4 is required.

`image_dimensions` accepts an optional fifth bound, `maxPixels`. Existing four-axis declarations are unchanged. The limit concerns encoded dimensions, not decompressed bytes or complete image safety.
