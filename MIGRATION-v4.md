# Migration to Validation 4

This is a breaking change to the password rule. Other changes in the release integrate the specialized Email and Phone packages.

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
