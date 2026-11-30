<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Conditions;
use Componenta\Validation\Internal\RuleArguments;
use Componenta\Validation\Internal\RuleCall;
use Componenta\Mime\MimeType as MediaType;
use DateTimeInterface;
use Closure;
use Componenta\Validation\Lookup\CycleRecordLookup;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\Internal\RuleDefinitionParser;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;

/** Creates validation rules from the package's declarative string grammar. */
final class RuleFactory implements RuleFactoryInterface
{
    /**
     * @var array<string, array{
     *     factory: Closure,
     *     signature: array{0: int, 1: list<string>, 2?: string}|null
     * }>
     */
    private array $factories = [];

    /** @var array<string, string> */
    private array $aliases = [];

    public function __construct(
        private readonly ?DatabaseInterface $database = null,
        private readonly ?MimeTypeDetectorInterface $detector = null,
        private readonly ?PasswordValidatorInterface $passwordValidator = null,
        private readonly ImageMetadataReaderInterface $imageMetadataReader = new NativeImageMetadataReader(),
    ) {
        $this->registerDefaults();
    }

    public function createRule(string $definition): RuleInterface
    {
        if (trim($definition, " \t\r\n\v\f") === '') {
            throw new InvalidArgumentException('Rule definition cannot be empty.');
        }
        return $this->buildSequence(RuleDefinitionParser::parse($definition));
    }

    /** @param non-empty-list<RuleCall> $sequence */
    private function buildSequence(array $sequence): RuleInterface
    {
        $rules = [];
        foreach ($sequence as $node) {
            $arguments = [];
            foreach ($node->arguments as $argument) {
                $arguments[] = is_array($argument) ? $this->buildSequence($argument) : $argument;
            }
            $rules[] = $this->createNamed($node->name, $arguments);
        }
        return RuleComposer::all(...$rules);
    }

    /**
     * @param string|array<array-key, mixed> $names A rule name or names starting with the canonical name.
     * @param callable(list<mixed>): RuleInterface $ruleFactory
     */
    public function withFactory(
        string|array $names,
        callable $ruleFactory,
    ): self {
        $next = clone $this;
        $next->register($names, Closure::fromCallable($ruleFactory));
        return $next;
    }

    /** Create an independent factory with an additional alias. Canonical names cannot be shadowed. */
    public function withAlias(string $alias, string $target): self
    {
        $next = clone $this;
        $next->alias($alias, $target);
        return $next;
    }

    /**
     * @param string|array<array-key, mixed> $names
     * @param array{0: int, 1: list<string>, 2?: string}|null $signature Null for application-owned argument contracts.
     * Built-ins receive positional arguments only after their strict signature has been checked.
     * Application factories retain the public list-of-arguments callback contract.
     */
    private function register(
        string|array $names,
        Closure $ruleFactory,
        ?array $signature = null,
    ): void {
        $names = is_array($names) ? array_values($names) : [$names];
        if ($names === []) {
            throw new InvalidArgumentException('Rule name must be a non-empty string.');
        }

        $names = array_map(static function (mixed $name): string {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Rule name must be a valid identifier.');
            }

            return self::registrationName($name);
        }, $names);
        $name = array_shift($names);
        // A canonical registration supersedes any previous alias of that name.
        unset($this->aliases[$name]);
        $this->factories[$name] = [
            'factory' => $ruleFactory,
            'signature' => $signature,
        ];

        foreach ($names as $alias) {
            $this->alias($alias, $name);
        }
    }

    private function alias(string $alias, string $target): void
    {
        $alias = self::registrationName($alias);
        $target = self::registrationName($target);

        if (!isset($this->factories[$target])) {
            throw new InvalidArgumentException(sprintf('Unknown rule: "%s"', $target));
        }

        if (isset($this->factories[$alias])) {
            throw new InvalidArgumentException(sprintf('Alias "%s" conflicts with a canonical rule name.', $alias));
        }
        $this->aliases[$alias] = $target;
    }

    private static function registrationName(string $name): string
    {
        $name = self::normalizeName($name);
        if (preg_match('/\A[a-z_][a-z_0-9-]*\z/', $name) !== 1) {
            throw new InvalidArgumentException('Rule name must be a valid identifier.');
        }
        return $name;
    }

    public function has(string $name): bool
    {
        $name = self::normalizeName($name);

        return isset($this->factories[$name]) || isset($this->aliases[$name]);
    }

    /** @param iterable<array-key, string|RuleInterface> $definitions */
    public function createRules(iterable $definitions): Rules
    {
        if ($definitions instanceof Rules) {
            return $definitions;
        }

        return new Rules($this->resolveDefinitions($definitions));
    }

    /**
     * @param iterable<mixed, mixed> $definitions
     * @return iterable<array-key, RuleInterface>
     */
    private function resolveDefinitions(iterable $definitions): iterable
    {
        foreach ($definitions as $field => $definition) {
            if (!is_int($field) && !is_string($field)) {
                throw new InvalidArgumentException('Rule collection keys must be strings or integers.');
            }

            if ($definition instanceof RuleInterface) {
                yield $field => $definition;
                continue;
            }

            if (!is_string($definition)) {
                throw new InvalidArgumentException(sprintf(
                    'Rule definition for field "%s" must be a string or %s; got %s.',
                    (string) $field,
                    RuleInterface::class,
                    get_debug_type($definition),
                ));
            }

            yield $field => $this->createRule($definition);
        }
    }

    /** @param array<array-key, mixed> $arguments */
    public function createNamed(string $name, array $arguments = []): RuleInterface
    {
        $name = self::normalizeName($name);
        $canonical = $this->resolveName($name);
        $registration = $this->factories[$canonical] ?? throw $this->unavailableRule($name);
        if (!array_is_list($arguments)) {
            throw new InvalidArgumentException('Rule arguments must be a positional list.');
        }
        $factory = $registration['factory'];
        if ($registration['signature'] !== null) {
            RuleArguments::assertValid($canonical, $registration['signature'], $arguments);
            $rule = $factory(...$arguments);
        } else {
            $rule = $factory($arguments);
        }
        if (!$rule instanceof RuleInterface) {
            throw new \TypeError('A rule factory must return ' . RuleInterface::class . '.');
        }
        return $rule;
    }

    private function unavailableRule(string $name): InvalidArgumentException
    {
        return new InvalidArgumentException(match ($name) {
            'password' => 'The password rule requires a configured password validator.',
            'mime_type' => 'The mime_type rule requires a configured MIME detector.',
            default => sprintf('Unknown rule: "%s"', $name),
        });
    }

    private static function normalizeName(string $name): string
    {
        return strtolower(trim($name, " \t\r\n\v\f"));
    }

    private function resolveName(string $name): string
    {
        return isset($this->factories[$name]) ? $name : ($this->aliases[$name] ?? $name);
    }

    private function registerDefaults(): void
    {
        // All built-in arguments pass through RuleArguments before these factories run.
        // Keep constructor defaults and type/domain checks in the constructors.
        // Capture only services, not this factory or its previous snapshots.
        $reader = $this->imageMetadataReader;
        $detector = $this->detector;
        $database = $this->database;
        $passwordValidator = $this->passwordValidator;

        $this->register(['allof', 'all_of'], static fn (RuleInterface ...$rules): RuleInterface => RuleComposer::all(...$rules), signature: [1, [], 'rule']);
        $this->register(['oneof', 'one_of'], static fn (RuleInterface $rule, RuleInterface ...$rules): RuleInterface => new OneOf($rule, ...$rules), signature: [1, [], 'rule']);
        $this->register(['arrayof', 'array_of'], static fn (RuleInterface $rule): RuleInterface => new ArrayOf($rule), signature: [1, ['rule']]);

        $this->register('required', static fn (): RuleInterface => new Required(), signature: [0, []]);
        $this->register('nullable', static fn (RuleInterface $rule): RuleInterface => new Nullable($rule), signature: [1, ['rule']]);
        $this->register('sometimes', static fn (RuleInterface $rule): RuleInterface => new Sometimes($rule), signature: [1, ['rule']]);
        $this->register('sequential', static fn (RuleInterface $rule, RuleInterface ...$rules): RuleInterface => new Sequential($rule, ...$rules), signature: [1, [], 'rule']);
        $this->register('present', static fn (): RuleInterface => new Present(), signature: [0, []]);
        $this->register('missing', static fn (): RuleInterface => new Missing(), signature: [0, []]);
        $this->register('is_null', static fn (): RuleInterface => new IsNull(), signature: [0, []]);
        $this->register('not_null', static fn (): RuleInterface => new NotNull(), signature: [0, []]);
        $this->register('filled', static fn (): RuleInterface => new Filled(), signature: [0, []]);
        $this->register('in', static fn (mixed ...$values): RuleInterface => new In($values), signature: [1, [], 'value']);
        $this->register('not_in', static fn (mixed ...$values): RuleInterface => new NotIn($values), signature: [1, [], 'value']);
        $this->register('accepted', static fn (): RuleInterface => new Accepted(), signature: [0, []]);
        $this->register('starts_with', static fn (string $needle, string ...$needles): RuleInterface => new StartsWith($needle, ...$needles), signature: [1, [], 'text']);
        $this->register('ends_with', static fn (string $needle, string ...$needles): RuleInterface => new EndsWith($needle, ...$needles), signature: [1, [], 'text']);
        $this->register('contains', static fn (string $needle, string ...$needles): RuleInterface => new Contains($needle, ...$needles), signature: [1, [], 'text']);
        $this->register('ascii', static fn (): RuleInterface => new Ascii(), signature: [0, []]);
        $this->register('lowercase', static fn (): RuleInterface => new Lowercase(), signature: [0, []]);
        $this->register('uppercase', static fn (): RuleInterface => new Uppercase(), signature: [0, []]);
        $this->register('hostname', static fn (): RuleInterface => new Hostname(), signature: [0, []]);
        $this->register('mac_address', static fn (): RuleInterface => new MacAddress(), signature: [0, []]);
        $this->register('hex_color', static fn (): RuleInterface => new HexColor(), signature: [0, []]);
        $this->register('semver', static fn (): RuleInterface => new SemVer(), signature: [0, []]);
        $this->register('ulid', static fn (): RuleInterface => new Ulid(), signature: [0, []]);
        $this->register('luhn', static fn (): RuleInterface => new Luhn(), signature: [0, []]);
        $this->register('isbn', static fn (): RuleInterface => new Isbn(), signature: [0, []]);
        $this->register('bic', static fn (): RuleInterface => new Bic(), signature: [0, []]);
        $this->register('country', static fn (): RuleInterface => new Country(), signature: [0, []]);
        $this->register('currency', static fn (): RuleInterface => new Currency(), signature: [0, []]);
        $this->register('language', static fn (): RuleInterface => new Language(), signature: [0, []]);
        $this->register('locale', static fn (): RuleInterface => new Locale(), signature: [0, []]);
        $this->register('iban', static fn (): RuleInterface => new Iban(), signature: [0, []]);
        $this->register('file_extension', static fn (string $extension, string ...$extensions): RuleInterface => new FileExtension($extension, ...$extensions), signature: [1, [], 'text']);
        $this->register('image', static fn (): RuleInterface => new Image($reader), signature: [0, []]);
        $this->register('image_dimensions', static fn (?int $minWidth = null, ?int $maxWidth = null, ?int $minHeight = null, ?int $maxHeight = null, ?int $maxPixels = null): RuleInterface => new ImageDimensions($minWidth, $maxWidth, $minHeight, $maxHeight, $maxPixels, reader: $reader), signature: [1, ['?int', '?int', '?int', '?int', '?int']]);
        $this->register('aspect_ratio', static fn (int $width, int $height): RuleInterface => new AspectRatio($width, $height, reader: $reader), signature: [2, ['int', 'int']]);
        $this->register('declined', static fn (): RuleInterface => new Declined(), signature: [0, []]);
        $this->register('prohibited', static fn (): RuleInterface => new Prohibited(), signature: [0, []]);
        $this->register('literal', static fn (string|int|float|bool|null $expected): RuleInterface => new Literal($expected), signature: [1, ['value']]);
        $this->register('required_unless', static fn (string $field, mixed $expected): RuleInterface => new When(Conditions::not(Conditions::equals($field, $expected)), new Required()), signature: [2, ['field', 'value']]);
        $this->register('prohibited_unless', static fn (string $field, mixed $expected): RuleInterface => new When(Conditions::not(Conditions::equals($field, $expected)), new Prohibited()), signature: [2, ['field', 'value']]);

        $this->register('string', static fn (): RuleInterface => new IsString(), signature: [0, []]);
        $this->register('int', static fn (bool $strict = false): RuleInterface => new IsInt($strict), signature: [0, ['bool']]);
        $this->register('array', static fn (bool $list = false): RuleInterface => new IsArray($list), signature: [0, ['bool']]);
        $this->register('numeric', static fn (): RuleInterface => new Numeric(), signature: [0, []]);
        $this->register('float', static fn (bool $strict = false): RuleInterface => new IsFloat($strict), signature: [0, ['bool']]);
        $this->register('digits', static fn (int $min, ?int $max = null): RuleInterface => new Digits($min, $max), signature: [1, ['int', '?int']]);
        $this->register('decimal', static fn (int $min, ?int $max = null): RuleInterface => new Decimal($min, $max), signature: [1, ['int', '?int']]);
        $this->register('multiple_of', static fn (int|float|string $divisor): RuleInterface => new MultipleOf($divisor), signature: [1, ['number']]);
        $this->register('json', static fn (int $maxDepth = 512): RuleInterface => new Json($maxDepth), signature: [0, ['int']]);
        $this->register('enum', static fn (string $enum): RuleInterface => new Enum($enum), signature: [1, ['text']]);
        $this->alias('is_float', 'float');
        $this->register('boolean', static fn (bool $strict = false): RuleInterface => new IsBoolean($strict), signature: [0, ['bool']]);
        $this->alias('integer', 'int');
        $this->alias('is_int', 'int');
        $this->alias('is_string', 'string');
        $this->alias('is_array', 'array');
        $this->alias('bool', 'boolean');
        $this->alias('is_bool', 'boolean');

        $this->register('email', static fn (): RuleInterface => new Email(), signature: [0, []]);
        $this->register('url', static fn (string ...$protocols): RuleInterface => $protocols === [] ? new Url() : new Url($protocols), signature: [0, [], 'text']);
        $this->register('regex', static fn (string $pattern, ?string $messageId = null): RuleInterface => new Regex($pattern, $messageId), signature: [1, ['text', '?text']]);
        $this->register('not_regex', static fn (string $pattern, ?string $messageId = null): RuleInterface => new NotRegex($pattern, $messageId), signature: [1, ['text', '?text']]);
        $this->register('uuid', static fn (?int $version = null, bool $allowNil = false, bool $allowMax = false): RuleInterface => new Uuid($version, $allowNil, $allowMax), signature: [0, ['?int', 'bool', 'bool']]);
        $this->register('ip', static fn (?int $version = null): RuleInterface => new Ip($version), signature: [0, ['?int']]);
        $this->register('cidr', static fn (?int $version = null, bool $allowHostBits = false): RuleInterface => new Cidr($version, $allowHostBits), signature: [0, ['?int', 'bool']]);
        $this->register('alpha', static fn (bool $ascii = false): RuleInterface => new Alpha($ascii), signature: [0, ['bool']]);
        $this->register('alpha_num', static fn (bool $ascii = false): RuleInterface => new AlphaNumeric($ascii), signature: [0, ['bool']]);
        $this->register('alpha_dash', static fn (bool $ascii = false): RuleInterface => new AlphaDash($ascii), signature: [0, ['bool']]);
        $this->register('length', static fn (?int $min = null, ?int $max = null, ?int $exact = null): RuleInterface => new Length($min, $max, $exact), signature: [1, ['?int', '?int', '?int']]);
        $this->register('phone', static fn (?string $region = null): RuleInterface => new Phone($region), signature: [0, ['?text']]);

        $this->register('range', static fn (int|float|string|null $min = null, int|float|string|null $max = null): RuleInterface => new Range($min, $max), signature: [1, ['?number', '?number']]);
        $this->register('min', static fn (int|float|string $min): RuleInterface => new Range(min: $min), signature: [1, ['number']]);
        $this->register('max', static fn (int|float|string $max): RuleInterface => new Range(max: $max), signature: [1, ['number']]);
        $this->register('positive', static fn (bool $allowZero = false): RuleInterface => new Positive($allowZero), signature: [0, ['bool']]);
        $this->register('negative', static fn (bool $allowZero = false): RuleInterface => new Negative($allowZero), signature: [0, ['bool']]);

        $this->register('equals', static fn (string $field, bool $strict = true): RuleInterface => new Equals($field, $strict), signature: [1, ['field', 'bool']]);
        $this->register('not_equals', static fn (string $field, bool $strict = true): RuleInterface => new NotEquals($field, $strict), signature: [1, ['field', 'bool']]);
        $this->register('gt', static fn (string $field, bool $orEqual = false): RuleInterface => new GreaterThan($field, $orEqual), signature: [1, ['field', 'bool']]);
        $this->register('gte', static fn (string $field): RuleInterface => new GreaterThan($field, orEqual: true), signature: [1, ['field']]);
        $this->register('lt', static fn (string $field, bool $orEqual = false): RuleInterface => new LessThan($field, $orEqual), signature: [1, ['field', 'bool']]);
        $this->register('lte', static fn (string $field): RuleInterface => new LessThan($field, orEqual: true), signature: [1, ['field']]);
        $this->register('confirmed', static fn (string $field = 'confirmation'): RuleInterface => new Confirmed($field), signature: [0, ['field']]);

        $this->register('date', static fn (bool $allowRelative = true): RuleInterface => new Date($allowRelative), signature: [0, ['bool']]);
        $this->register('date_time', static fn (): RuleInterface => new DateTime(), signature: [0, []]);
        $this->register('date_range', static fn (string|int|DateTimeInterface|null $min = null, string|int|DateTimeInterface|null $max = null, string $timezone = 'UTC'): RuleInterface => new DateRange($min, $max, $timezone), signature: [1, ['?absolute_date', '?absolute_date', 'text']]);
        $this->register('time', static fn (): RuleInterface => new Time(), signature: [0, []]);
        $this->register('timezone', static fn (): RuleInterface => new Timezone(), signature: [0, []]);
        $this->register('date_format', static fn (string $format): RuleInterface => new DateFormat($format), signature: [1, ['text']]);
        $this->register('before', static fn (string|DateTimeInterface $date, bool $orEqual = false, int $graceMinutes = 0): RuleInterface => new Before($date, $orEqual, $graceMinutes), signature: [1, ['date', 'bool', 'int']]);
        $this->register('before_or_equal', static fn (string|DateTimeInterface $date, int $graceMinutes = 0): RuleInterface => new Before($date, orEqual: true, graceMinutes: $graceMinutes), signature: [1, ['date', 'int']]);
        $this->register('after', static fn (string|DateTimeInterface $date, bool $orEqual = false, int $graceMinutes = 0): RuleInterface => new After($date, $orEqual, $graceMinutes), signature: [1, ['date', 'bool', 'int']]);
        $this->register('after_or_equal', static fn (string|DateTimeInterface $date, int $graceMinutes = 0): RuleInterface => new After($date, orEqual: true, graceMinutes: $graceMinutes), signature: [1, ['date', 'int']]);

        $this->register('count', static fn (?int $min = null, ?int $max = null, ?int $exact = null): RuleInterface => new Count($min, $max, $exact), signature: [1, ['?int', '?int', '?int']]);
        $this->register('required_with_all', static fn (string ...$fields): RuleInterface => new When(Conditions::allFilled(...$fields), new Required()), signature: [1, [], 'field']);
        $this->register('required_without_all', static fn (string ...$fields): RuleInterface => new When(Conditions::not(Conditions::anyFilled(...$fields)), new Required()), signature: [1, [], 'field']);
        $this->register('exactly_one', static fn (string ...$fields): RuleInterface => new FilledFields($fields, min: 1, max: 1), signature: [1, [], 'field']);
        $this->register('at_least_one', static fn (string ...$fields): RuleInterface => new FilledFields($fields, min: 1), signature: [1, [], 'field']);
        $this->register('mutually_exclusive', static fn (string ...$fields): RuleInterface => new FilledFields($fields, max: 1), signature: [1, [], 'field']);
        $this->register('filled_fields', static fn (?int $min, ?int $max, string ...$fields): RuleInterface => new FilledFields($fields, min: $min, max: $max), signature: [3, ['?int', '?int'], 'field']);
        $this->register('required_keys', static fn (int|string ...$keys): RuleInterface => new RequiredKeys($keys), signature: [1, [], 'key']);
        $this->register('allowed_keys', static fn (int|string ...$keys): RuleInterface => new AllowedKeys($keys), signature: [0, [], 'key']);
        $this->register('distinct', static fn (?string $key = null, bool $strict = true, bool $ignoreCase = false): RuleInterface => new Distinct($key, $strict, $ignoreCase), signature: [0, ['?path', 'bool', 'bool']]);

        $this->register('required_if', static fn (string $field, mixed $expected): RuleInterface => new When(Conditions::equals($field, $expected), new Required()), signature: [2, ['field', 'value']]);
        $this->register('required_with', static fn (string ...$fields): RuleInterface => new When(Conditions::anyFilled(...$fields), new Required()), signature: [1, [], 'field']);
        $this->register('required_without', static fn (string ...$fields): RuleInterface => new When(Conditions::not(Conditions::allFilled(...$fields)), new Required()), signature: [1, [], 'field']);
        $this->register('prohibited_if', static fn (string $field, mixed $expected): RuleInterface => new When(Conditions::equals($field, $expected), new Prohibited()), signature: [2, ['field', 'value']]);
        $this->register('exclude_if', static fn (string $field, mixed $expected, RuleInterface $then): RuleInterface => new When(Conditions::not(Conditions::equals($field, $expected)), $then), signature: [3, ['field', 'value', 'rule']]);
        $this->register('when', static fn (string $field, mixed $expected, RuleInterface $then, ?RuleInterface $else = null): RuleInterface => When::forField($field, $expected, $then, $else), signature: [3, ['field', 'value', 'rule', '?rule']]);

        if ($passwordValidator !== null) {
            $this->register('password', static fn (): RuleInterface => new Password($passwordValidator), signature: [0, []]);
        }

        $this->register('uploaded_file', static fn (): RuleInterface => new UploadedFile(), signature: [0, []]);
        $this->register('file_size', static fn (int|string $max, int|string|null $min = null): RuleInterface => new FileSize(max: FileSize::parseSize($max), min: $min === null ? 0 : FileSize::parseSize($min)), signature: [1, ['size', '?size']]);

        if ($detector !== null) {
            $this->register('mime_type', static fn (MediaType|string ...$types): RuleInterface => new MimeType($detector, $types), signature: [1, [], 'mime']);
        }

        $this->register('file', static function (int|string|null $max = null, MediaType|string ...$mimeTypes) use ($detector): RuleInterface {
            $rules = [new UploadedFile()];
            if ($max !== null) {
                $rules[] = new FileSize(max: FileSize::parseSize($max));
            }

            if ($mimeTypes !== []) {
                if ($detector === null) {
                    throw new InvalidArgumentException('The file rule requires a MIME detector when MIME types are configured.');
                }

                $rules[] = new MimeType($detector, $mimeTypes);
            }

            return count($rules) === 1 ? $rules[0] : new Sequential(...$rules);
        }, signature: [0, ['?size'], 'mime']);

        $this->register('exists', static fn (RecordLookupInterface|string $table, ?string $column = null): RuleInterface => new Exists(self::recordLookup($database, $table, $column)), signature: [1, ['lookup', 'text']]);
        $this->register('unique', static fn (RecordLookupInterface|string $table, ?string $column = null): RuleInterface => new Unique(self::recordLookup($database, $table, $column)), signature: [1, ['lookup', 'text']]);
    }

    private static function recordLookup(
        ?DatabaseInterface $database,
        RecordLookupInterface|string $table,
        ?string $column,
    ): RecordLookupInterface {
        if ($table instanceof RecordLookupInterface) {
            if ($column !== null) {
                throw new InvalidArgumentException('A configured lookup does not accept a column argument.');
            }
            return $table;
        }
        if ($database === null) {
            throw new InvalidArgumentException('A database or configured record lookup is required.');
        }
        return new CycleRecordLookup($database, $table, $column ?? 'id');
    }
}
