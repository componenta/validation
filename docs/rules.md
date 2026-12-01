# Built-in rule reference

[Overview](../README.md) · [Usage guide](guide.md) · [Русский](rules.ru.md)

Every canonical rule name in the standard `RuleFactory`. Signatures describe positional arguments and defaults, not executable named arguments. Supply earlier positions before later optional arguments. Use `null` to omit a nullable bound; `...values` denotes additional positional arguments. Bare names equal zero-argument calls.

Use JSON double-quoted strings for paths, dates, patterns, exact decimal bounds and literal strings. Nested rule arguments are unquoted declarations. `createNamed()` accepts typed PHP arguments, including rule objects. Programmatic constructors can have additional parameters.

## Presence and types

| Declaration | Contract |
| --- | --- |
| `required` | Present and nonempty; zero and false count as filled. |
| `present` | Field exists, including null. |
| `missing` | Field is absent. |
| `is_null` | Present null. |
| `not_null` | Present non-null value. |
| `filled` | Absent or nonempty. |
| `prohibited` | Absent or empty. |
| `accepted` | true, integer 1, strings 1/true/on/yes (case insensitive). |
| `declined` | false, integer 0, strings 0/false/off/no (case insensitive). |
| `string` | PHP string; not an encoding check. |
| `int(strict=false)` | Native or exactly convertible integer; strict mode accepts only int. |
| `float(strict=false)` | Finite convertible number; strict mode accepts only finite float. |
| `boolean(strict=false)` | Bool, integers 0/1, strings 0/1/true/false; strict mode accepts only bool. |
| `array(list=false)` | Array; true requires sequential integer keys from zero. |
| `numeric` | Componenta Number decimal contract; rejects native NAN and infinities. |
| `literal(value)` | Strict finite scalar/null equality; missing never matches. |
| `in(value, ...values)` | Present value in a strict scalar/null allowlist. |
| `not_in(value, ...values)` | Present value outside a strict scalar/null list. |
| `enum(class)` | Enum case, exact backing value or exact unit-enum case name. |
| `json(maxDepth=512)` | Valid UTF-8 JSON, including scalar documents. |

## Text and identifiers

| Declaration | Contract |
| --- | --- |
| `length(min=null, max=null, exact=null)` | Inclusive UTF-8 code-point count. |
| `alpha(ascii=false)` | Letters; Unicode marks allowed following a letter. |
| `alpha_num(ascii=false)` | Letters and numbers; marks only following letters/marks. |
| `alpha_dash(ascii=false)` | Letters, numbers, underscore, hyphen; same mark policy. |
| `ascii` | ASCII bytes, including controls and empty strings. |
| `lowercase` | Valid UTF-8 unchanged by Unicode lowercasing. |
| `uppercase` | Valid UTF-8 unchanged by Unicode uppercasing. |
| `starts_with(text, ...texts)` | At least one nonempty literal prefix; case sensitive. |
| `ends_with(text, ...texts)` | At least one nonempty literal suffix; case sensitive. |
| `contains(text, ...texts)` | At least one nonempty literal substring; case sensitive. |
| `email` | Raw address syntax via Componenta Email. |
| `phone(region=null)` | Raw number, optional required region and parsing hint. |
| `url(...schemes)` | PHP URL syntax; HTTP/HTTPS default; supplied schemes replace defaults. |
| `regex(pattern, messageId=null)` | Positive PCRE match; optional custom mismatch message ID. |
| `not_regex(pattern, messageId=null)` | Negative PCRE match; engine exhaustion aborts. |
| `hostname` | ASCII LDH labels, optional root dot, nonnumeric final label. |
| `mac_address` | 48-bit MAC, colon/hyphen/dotted notation. |
| `hex_color` | CSS hexadecimal color, including alpha. |
| `uuid(version=null, allowNil=false, allowMax=false)` | Canonical RFC UUID versions 1–8; Nil/Max opt-in. |
| `ulid` | Crockford Base32 ULID with overflow check. |
| `semver` | SemVer 2.0.0 syntax only. |
| `ip(version=null)` | IPv4/IPv6 address. |
| `cidr(version=null, allowHostBits=false)` | Network with explicit prefix; host bits rejected by default. |
| `luhn` | ASCII digits (at least two), Luhn checksum. |
| `isbn` | Compact ISBN-10/13 with checksum; excludes ISMN 979-0. |
| `bic` | ISO 9362 lexical BIC structure. |

## Numbers

| Declaration | Contract |
| --- | --- |
| `range(min=null, max=null)` | Inclusive decimal interval. |
| `min(bound)` | Inclusive decimal lower bound. |
| `max(bound)` | Inclusive decimal upper bound. |
| `positive(allowZero=false)` | Positive number; optionally zero. |
| `negative(allowZero=false)` | Negative number; optionally zero. |
| `digits(min, max=null)` | ASCII digit string; exact length if max omitted. |
| `decimal(min, max=null)` | Decimal lexeme or integer; counts fractional digits, no exponent/float coercion. |
| `multiple_of(divisor)` | Exact decimal divisibility by a nonzero divisor. |

## Cross-field comparisons

| Declaration | Contract |
| --- | --- |
| `equals(field, strict=true)` | Both present and equal. |
| `not_equals(field, strict=true)` | Both present and unequal. |
| `confirmed(field="confirmation")` | Strict equality of two present fields. |
| `gt(field, orEqual=false)` | Greater decimal number or later date/time. |
| `gte(field)` | Greater or equal. |
| `lt(field, orEqual=false)` | Smaller decimal number or earlier date/time. |
| `lte(field)` | Less or equal. |

## Dates and times

| Declaration | Contract |
| --- | --- |
| `date(allowRelative=true)` | Absolute or permitted relative date/time; no native integer timestamp. |
| `date_time` | Absolute full date/time, integer timestamp or DateTimeInterface. |
| `date_range(min=null, max=null, timezone="UTC")` | Inclusive absolute instant interval. |
| `date_format(format)` | Strict configured date/time format. |
| `time` | HH:MM or HH:MM:SS with optional microseconds. |
| `timezone` | IANA identifier, including historical aliases supported by PHP. |
| `before(date, orEqual=false, graceMinutes=0)` | Before reference, optional elapsed-time grace. |
| `before_or_equal(date, graceMinutes=0)` | Before or equal. |
| `after(date, orEqual=false, graceMinutes=0)` | After reference, optional elapsed-time grace. |
| `after_or_equal(date, graceMinutes=0)` | After or equal. |

## Collections

| Declaration | Contract |
| --- | --- |
| `count(min=null, max=null, exact=null)` | Inclusive cardinality of array or Countable. |
| `distinct(key=null, strict=true, ignoreCase=false)` | Unique items or selected nested keys, optional Unicode case folding. |
| `required_keys(key, ...keys)` | Every configured array key exists, including null values. |
| `allowed_keys(...keys)` | No keys outside configured set; empty set allows only empty arrays. |

## Composition and conditions

| Declaration | Contract |
| --- | --- |
| `allof(rule, ...rules)` | All children succeed; collect failures. |
| `oneof(rule, ...rules)` | At least one succeeds; stop upon success. |
| `sequential(rule, ...rules)` | All succeed; stop at first rejection. |
| `arrayof(rule)` | Apply child rule to each array item. |
| `sometimes(rule)` | Skip absence only. |
| `nullable(rule)` | Skip explicitly present null only. |
| `when(field, value, then, else=null)` | Choose branch by strict field equality. |
| `exclude_if(field, value, rule)` | Skip child on equality; does not remove data. |
| `required_if(field, value)` | Required when present reference strictly equals value. |
| `required_unless(field, value)` | Required unless present reference strictly equals value. |
| `required_with(field, ...fields)` | Required if any referenced field is filled. |
| `required_with_all(field, ...fields)` | Required if every referenced field is filled. |
| `required_without(field, ...fields)` | Required if any referenced field is absent or empty. |
| `required_without_all(field, ...fields)` | Required if every referenced field is absent or empty. |
| `prohibited_if(field, value)` | Prohibited on strict equality of present reference. |
| `prohibited_unless(field, value)` | Prohibited unless present reference strictly equals value. |
| `filled_fields(min, max, field, ...fields)` | Inclusive count of filled fields including current; bounds may be null. |
| `exactly_one(field, ...fields)` | Exactly one filled field including current. |
| `at_least_one(field, ...fields)` | At least one filled field including current. |
| `mutually_exclusive(field, ...fields)` | At most one filled field including current. |

## Files, passwords and database records

| Declaration | Contract |
| --- | --- |
| `uploaded_file` | PSR-7 upload with UPLOAD_ERR_OK. |
| `file_size(max, min=null)` | Inclusive size bounds; omitted or null min means zero. |
| `mime_type(type, ...types)` | Exact content-detected MIME allowlist; requires detector. |
| `file(max=null, ...types)` | Sequential upload, optional size and MIME checks. |
| `file_extension(extension, ...extensions)` | Client filename's final extension, not content. |
| `image` | Recognized raster header via metadata reader. |
| `image_dimensions(minWidth=null, maxWidth=null, minHeight=null, maxHeight=null, maxPixels=null)` | Inclusive encoded dimensions and optional area. |
| `aspect_ratio(width, height)` | Exact encoded width:height ratio. |
| `password` | Explicit configured password validator service. |
| `exists(table, column="id")` | Configured record source contains key. |
| `unique(table, column="id")` | Configured record source lacks key; not a database constraint. |

## Optional registries

| Declaration | Contract |
| --- | --- |
| `country` | Installed ICU uppercase alpha-2 country code. |
| `currency` | Installed ICU uppercase alpha-3 currency code, including historical codes. |
| `language` | Installed ICU lowercase ISO 639-1/639-2 code. |
| `locale` | Installed canonical ICU locale, underscore or hyphen separators. |
| `iban` | Uppercase electronic-format IBAN, SWIFT registry and checksum. |

## Argument constraints

- `length`, `count`, `range`, `date_range`, `image_dimensions`: require at least one non-null bound. Bounds must be ordered; length/count are nonnegative, image bounds and ratio axes positive. Do not combine exact with min/max. Digits needs positive bounds; Decimal permits zero.
- UUID version is 1–8; a required version cannot be combined with Nil/Max permission. IP/CIDR versions: null, 4 or 6.
- Distinct accepts a concrete nested key path. Related-field conditions reject duplicate resolved paths and self references. Before/After accept absolute or relative dates or a field reference such as `"field:items.*.start"`.
- Programmatic In/NotIn also accept arrays, objects, resources and `strict: false`; the string grammar supports finite scalar/null candidates and strict comparison only. Programmatic `new Url(null)` permits any PHP-valid scheme.
- Size accepts whole bytes or explicit SI/IEC strings such as `"2 MiB"`. `file(null,"image/png")` omits size checking. MIME restrictions require a detector. Header checks do not prove complete file integrity or safety.
- Use trusted database identifiers. Supply a configured `RecordLookupInterface` as the sole argument of `createNamed('exists', [$lookup])` or `createNamed('unique', [$lookup])`; omit the column, do not pass explicit null.
- Install `symfony/intl:^8.0` for international codes and `jschaedl/iban-validation:^2.7` for IBAN. Missing services or optional packages are configuration errors.

## Aliases

| Alias | Canonical name |
| --- | --- |
| `all_of` | `allof` |
| `array_of` | `arrayof` |
| `bool` | `boolean` |
| `integer` | `int` |
| `is_array` | `array` |
| `is_bool` | `boolean` |
| `is_float` | `float` |
| `is_int` | `int` |
| `is_string` | `string` |
| `one_of` | `oneof` |

See the [usage guide](guide.md) for limits, formatting and integration.
