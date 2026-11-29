# Migration to Validation 4

Validation 4 changes rule execution, modifier scope, error representation and declarative argument handling. The ValidatorInterface entry point still returns true or ErrorMessageCollectorInterface.

## Password

Register a `Componenta\Stdlib\PasswordValidatorInterface` service using a maintained blocklist, a `Componenta\Stdlib\PasswordPolicy` with limits compatible with the chosen password hasher, and an optional strength estimator. The default RuleFactoryFactory resolves this service from the container; for manual construction pass it as `passwordValidator` to RuleFactory.

- Replace parameterized `password:min,flags,confirmationField` declarations with `password` (no parameters). Set minimum and maximum lengths, byte limits and strength threshold in the service configuration.
- Replace direct `#[Password(...)]` attributes with `#[Validate('password')]`. Use `#[Validate('password|confirmed:password_confirmation')]` when confirmation is required.
- Replace programmatic `new Rule\Password(min: ..., flags: ...)` with `new Rule\Password($validator)`.
- Remove composition flags. Character composition is no longer required; use a maintained blocklist and appropriate length limits. Do not supply an empty blocklist as a migration shortcut.
- Remove custom messages for `validation.password.missing_upper`, `missing_lower`, `missing_digit`, `missing_special` and `not_confirmed` under the same prefix. Use `validation.confirmed.not_match` for confirmation. The `validation.password.too_short` template no longer accepts `:min`; new policy failures use the `validation.password.*` message IDs.
- Apply the new policy at password establishment/change only. Do not revalidate an existing password on login. Existing stored hashes are not changed by this migration.

Without a configured validator, the declarative `password` rule is unavailable; a missing or invalid service cannot result in accepting an unchecked password.

The Email and Phone rules still check the raw input rather than normalize it. Install compatible published versions of `componenta/email`, `componenta/phone` and `componenta/password` (2.x).


## Rule implementations and callbacks

- Implement `validate(FieldValue $field, RuleContext $context): true|RuleFailure` on custom rules. Use FieldValue::present() or FieldValue::missing() with a FieldPath for standalone rule execution.
- Read the current value and path through FieldValue. Read all materialized input through `$context->data`; resolve references using `$context->resolve($reference, $field->path)`.
- Read completed top-level evaluations from `$context->history->fields` and `$context->history->rules`. The history is not a success log.
- Return RuleFailure with zero or more Violation objects. Do not construct an error collector inside a rule. Empty RuleFailure still represents failure.
- Migrate Callback and WhenCallback functions and condition callbacks in IfThen/IfElse/When to the new field/context arguments. Conditions must return bool.
- MessageFormatterInterface now accepts a Violation and locale. ErrorMessage no longer retains the execution context. Custom dictionaries use immutable MessageFormatter::withMessage()/withMessages() instead of mutation.
- Custom RuleFactoryInterface implementations must implement createNamed(string $name, array $arguments = []): RuleInterface. RuleAttribute passes typed arguments directly.
- Rules::withRule() takes a field path or pattern and a rule; it no longer uses the rule name as the field key.

## Modifier scope

| Previous usage | Replacement |
|---|---|
| `new AllOf(new Nullable(), new Email())` | `new Nullable(new Email())` |
| `new OneOf(new Nullable(), new Email())` | `new OneOf(new IsNull(), new Email())` |
| `new Nullable()` for optional input | Explicitly choose Sometimes, Nullable, IsNull, or their composition according to the required absence/null semantics. |
| `new AllOf(new ExcludeIf('draft', true), new Required())` | `new ExcludeIf('draft', true, new Required())` |

Nullable only skips an explicitly present null. Sometimes only skips a missing field. Require both to accept both states. A skipped child is successful, including inside OneOf. ExcludeIf does not remove data. Group modifiers in one Validate declaration when they are intended to wrap multiple checks; they do not affect separate attributes.

## Declarative syntax and strict parameters

Prefer explicit call syntax: `required|nullable(email)`, `length(5,255)`, `in("001",1,true,null)`, `when("status","published",required,email)`. Legacy colon syntax is parsed separately. Invalid arity, invalid types, incomplete modifiers and empty pipe members now fail instead of being ignored or coerced. Strings in call syntax are double-quoted JSON strings; use quoted exact decimal bounds when a number does not fit native numeric representation.

For a file rule, an explicit null maximum means no size limit; an explicit zero in call syntax means a zero-byte maximum. The legacy colon form retains its historical zero sentinel.

`componenta/number` provides exact numeric comparisons and strict native integer parsing. The non-strict integer rule now requires a value representable as PHP int, and numeric rules reject NaN and infinity. Check any application-specific lexical restrictions separately.
