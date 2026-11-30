<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Conditions;
use Componenta\Validation\Internal\RuleArguments;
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
     *     factory: \Closure(array): RuleInterface,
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

    /** @param non-empty-list<array{name: string, arguments: list<mixed>}> $sequence */
    private function buildSequence(array $sequence): RuleInterface
    {
        $rules = [];
        foreach ($sequence as $node) {
            $arguments = [];
            foreach ($node['arguments'] as $argument) {
                $arguments[] = is_array($argument) ? $this->buildSequence($argument['rules']) : $argument;
            }
            $rules[] = $this->createNamed($node['name'], $arguments);
        }
        return RuleComposer::all(...$rules);
    }

    /**
     * @param string|array<array-key, mixed> $names A rule name or names starting with the canonical name.
     * @param callable(array): RuleInterface $ruleFactory
     */
    public function withFactory(
        string|array $names,
        callable $ruleFactory,
    ): self {
        $next = clone $this;
        $next->register($names, $ruleFactory);
        return $next;
    }

    /** Create an independent factory with an additional alias. */
    public function withAlias(string $alias, string $target): self
    {
        $next = clone $this;
        $next->alias($alias, $target);
        return $next;
    }

    /** @param array{0: int, 1: list<string>, 2?: string}|null $signature Null for application-owned argument contracts. */
    private function register(
        string|array $names,
        callable $ruleFactory,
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
        $this->factories[$name] = [
            'factory' => \Closure::fromCallable($ruleFactory),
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

    /** @return iterable<array-key, RuleInterface> */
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

    public function createNamed(string $name, array $arguments = []): RuleInterface
    {
        $name = self::normalizeName($name);
        $canonical = $this->resolveName($name);
        $registration = $this->factories[$canonical] ?? throw $this->unavailableRule($name);
        if (!array_is_list($arguments)) {
            throw new InvalidArgumentException('Rule arguments must be a positional list.');
        }
        if ($registration['signature'] !== null) {
            RuleArguments::assertValid($canonical, $registration['signature'], $arguments);
        }
        return ($registration['factory'])($arguments);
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

        $this->register(['allof', 'all_of'], static fn (array $params): RuleInterface => RuleComposer::all(...$params), signature: [1, [], 'rule']);
        $this->register(['oneof', 'one_of'], static fn (array $params): RuleInterface => new OneOf(...$params), signature: [1, [], 'rule']);
        $this->register(['arrayof', 'array_of'], static fn (array $params): RuleInterface => new ArrayOf(...$params), signature: [1, ['rule']]);

        $this->register('required', static fn (): RuleInterface => new Required(), signature: [0, []]);
        $this->register('nullable', static fn (array $params): RuleInterface => new Nullable(...$params), signature: [1, ['rule']]);
        $this->register('sometimes', static fn (array $params): RuleInterface => new Sometimes(...$params), signature: [1, ['rule']]);
        $this->register('sequential', static fn (array $params): RuleInterface => new Sequential(...$params), signature: [1, [], 'rule']);
        $this->register('present', static fn (): RuleInterface => new Present(), signature: [0, []]);
        $this->register('missing', static fn (): RuleInterface => new Missing(), signature: [0, []]);
        $this->register('is_null', static fn (): RuleInterface => new IsNull(), signature: [0, []]);
        $this->register('not_null', static fn (): RuleInterface => new NotNull(), signature: [0, []]);
        $this->register('filled', static fn (): RuleInterface => new Filled(), signature: [0, []]);
        $this->register('in', static fn (array $params): RuleInterface => new In($params), signature: [1, [], 'value']);
        $this->register('not_in', static fn (array $params): RuleInterface => new NotIn($params), signature: [1, [], 'value']);
        $this->register('accepted', static fn (): RuleInterface => new Accepted(), signature: [0, []]);
        $this->register('starts_with', static fn (array $params): RuleInterface => new StartsWith(...$params), signature: [1, [], 'text']);
        $this->register('ends_with', static fn (array $params): RuleInterface => new EndsWith(...$params), signature: [1, [], 'text']);
        $this->register('contains', static fn (array $params): RuleInterface => new Contains(...$params), signature: [1, [], 'text']);
        $this->register('ascii', static fn (array $params): RuleInterface => new Ascii(), signature: [0, []]);
        $this->register('lowercase', static fn (array $params): RuleInterface => new Lowercase(), signature: [0, []]);
        $this->register('uppercase', static fn (array $params): RuleInterface => new Uppercase(), signature: [0, []]);
        $this->register('hostname', static fn (array $params): RuleInterface => new Hostname(), signature: [0, []]);
        $this->register('mac_address', static fn (array $params): RuleInterface => new MacAddress(), signature: [0, []]);
        $this->register('hex_color', static fn (array $params): RuleInterface => new HexColor(), signature: [0, []]);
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
        $this->register('file_extension', static fn (array $params): RuleInterface => new FileExtension(...$params), signature: [1, [], 'text']);
        $this->register('image', static fn (): RuleInterface => new Image($reader), signature: [0, []]);
        $this->register('image_dimensions', static fn (array $params): RuleInterface => new ImageDimensions(...$params, reader: $reader), signature: [1, ['?int', '?int', '?int', '?int', '?int']]);
        $this->register('aspect_ratio', static fn (array $params): RuleInterface => new AspectRatio(...$params, reader: $reader), signature: [2, ['int', 'int']]);
        $this->register('declined', static fn (array $params): RuleInterface => new Declined(), signature: [0, []]);
        $this->register('prohibited', static fn (array $params): RuleInterface => new Prohibited(), signature: [0, []]);
        $this->register('literal', static fn (array $params): RuleInterface => new Literal(...$params), signature: [1, ['value']]);
        $this->register('required_unless', static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), new Required()), signature: [2, ['field', 'value']]);
        $this->register('prohibited_unless', static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), new Prohibited()), signature: [2, ['field', 'value']]);

        $this->register('string', static fn (): RuleInterface => new IsString(), signature: [0, []]);
        $this->register('int', static fn (array $params): RuleInterface => new IsInt(...$params), signature: [0, ['bool']]);
        $this->register('array', static fn (array $params): RuleInterface => new IsArray(...$params), signature: [0, ['bool']]);
        $this->register('numeric', static fn (): RuleInterface => new Numeric(), signature: [0, []]);
        $this->register('float', static fn (array $params): RuleInterface => new IsFloat(...$params), signature: [0, ['bool']]);
        $this->register('digits', static fn (array $params): RuleInterface => new Digits(...$params), signature: [1, ['int', '?int']]);
        $this->register('decimal', static fn (array $params): RuleInterface => new Decimal(...$params), signature: [1, ['int', '?int']]);
        $this->register('multiple_of', static fn (array $params): RuleInterface => new MultipleOf(...$params), signature: [1, ['number']]);
        $this->register('json', static fn (array $params): RuleInterface => new Json(...$params), signature: [0, ['int']]);
        $this->register('enum', static fn (array $params): RuleInterface => new Enum(...$params), signature: [1, ['text']]);
        $this->alias('is_float', 'float');
        $this->register('boolean', static fn (array $params): RuleInterface => new IsBoolean(...$params), signature: [0, ['bool']]);
        $this->alias('integer', 'int');
        $this->alias('is_int', 'int');
        $this->alias('is_string', 'string');
        $this->alias('is_array', 'array');
        $this->alias('bool', 'boolean');
        $this->alias('is_bool', 'boolean');

        $this->register('email', static fn (): RuleInterface => new Email(), signature: [0, []]);
        $this->register('url', static fn (array $params): RuleInterface => $params === [] ? new Url() : new Url($params), signature: [0, [], 'text']);
        $this->register('regex', static fn (array $params): RuleInterface => new Regex(...$params), signature: [1, ['text', '?text']]);
        $this->register('not_regex', static fn (array $params): RuleInterface => new NotRegex(...$params), signature: [1, ['text', '?text']]);
        $this->register('uuid', static fn (array $params): RuleInterface => new Uuid(...$params), signature: [0, ['?int', 'bool', 'bool']]);
        $this->register('ip', static fn (array $params): RuleInterface => new Ip(...$params), signature: [0, ['?int']]);
        $this->register('cidr', static fn (array $params): RuleInterface => new Cidr(...$params), signature: [0, ['?int', 'bool']]);
        $this->register('alpha', static fn (array $params): RuleInterface => new Alpha(...$params), signature: [0, ['bool']]);
        $this->register('alpha_num', static fn (array $params): RuleInterface => new AlphaNumeric(...$params), signature: [0, ['bool']]);
        $this->register('alpha_dash', static fn (array $params): RuleInterface => new AlphaDash(...$params), signature: [0, ['bool']]);
        $this->register('length', static fn (array $params): RuleInterface => new Length(...$params), signature: [1, ['?int', '?int', '?int']]);
        $this->register('phone', static fn (array $params): RuleInterface => new Phone(...$params), signature: [0, ['?text']]);

        $this->register('range', static fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) ? self::numericBound($params[0]) : null,
            max: isset($params[1]) ? self::numericBound($params[1]) : null,
        ), signature: [1, ['?number', '?number']]);
        $this->register('min', static fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) ? self::numericBound($params[0]) : null,
        ), signature: [1, ['number']]);
        $this->register('max', static fn (array $params): RuleInterface => new Range(
            max: isset($params[0]) ? self::numericBound($params[0]) : null,
        ), signature: [1, ['number']]);
        $this->register('positive', static fn (array $params): RuleInterface => new Positive(...$params), signature: [0, ['bool']]);
        $this->register('negative', static fn (array $params): RuleInterface => new Negative(...$params), signature: [0, ['bool']]);

        $this->register('equals', static fn (array $params): RuleInterface => new Equals(...$params), signature: [1, ['field', 'bool']]);
        $this->register('not_equals', static fn (array $params): RuleInterface => new NotEquals(...$params), signature: [1, ['field', 'bool']]);
        $this->register('gt', static fn (array $params): RuleInterface => new GreaterThan(...$params), signature: [1, ['field', 'bool']]);
        $this->register('gte', static fn (array $params): RuleInterface => new GreaterThan($params[0], orEqual: true), signature: [1, ['field']]);
        $this->register('lt', static fn (array $params): RuleInterface => new LessThan(...$params), signature: [1, ['field', 'bool']]);
        $this->register('lte', static fn (array $params): RuleInterface => new LessThan($params[0], orEqual: true), signature: [1, ['field']]);
        $this->register('confirmed', static fn (array $params): RuleInterface => new Confirmed(...$params), signature: [0, ['field']]);

        $this->register('date', static fn (array $params): RuleInterface => new Date(...$params), signature: [0, ['bool']]);
        $this->register('date_time', static fn (): RuleInterface => new DateTime(), signature: [0, []]);
        $this->register('date_range', static fn (array $params): RuleInterface => new DateRange(...$params), signature: [1, ['?absolute_date', '?absolute_date', 'text']]);
        $this->register('time', static fn (): RuleInterface => new Time(), signature: [0, []]);
        $this->register('timezone', static fn (): RuleInterface => new Timezone(), signature: [0, []]);
        $this->register('date_format', static fn (array $params): RuleInterface => new DateFormat(...$params), signature: [1, ['text']]);
        $this->register('before', static fn (array $params): RuleInterface => new Before(...$params), signature: [1, ['date', 'bool', 'int']]);
        $this->register('before_or_equal', static fn (array $params): RuleInterface => new Before(
            $params[0], orEqual: true, graceMinutes: $params[1] ?? 0,
        ), signature: [1, ['date', 'int']]);
        $this->register('after', static fn (array $params): RuleInterface => new After(...$params), signature: [1, ['date', 'bool', 'int']]);
        $this->register('after_or_equal', static fn (array $params): RuleInterface => new After(
            $params[0], orEqual: true, graceMinutes: $params[1] ?? 0,
        ), signature: [1, ['date', 'int']]);

        $this->register('count', static fn (array $params): RuleInterface => new Count(...$params), signature: [1, ['?int', '?int', '?int']]);
        $this->register('required_with_all', static fn (array $params): RuleInterface => new When(Conditions::allFilled(...$params), new Required()), signature: [1, [], 'field']);
        $this->register('required_without_all', static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::anyFilled(...$params)), new Required()), signature: [1, [], 'field']);
        $this->register('exactly_one', static fn (array $params): RuleInterface => new FilledFields($params, min: 1, max: 1), signature: [1, [], 'field']);
        $this->register('at_least_one', static fn (array $params): RuleInterface => new FilledFields($params, min: 1), signature: [1, [], 'field']);
        $this->register('mutually_exclusive', static fn (array $params): RuleInterface => new FilledFields($params, max: 1), signature: [1, [], 'field']);
        $this->register('filled_fields', static fn (array $params): RuleInterface => new FilledFields(array_slice($params, 2), min: $params[0], max: $params[1]), signature: [3, ['?int', '?int'], 'field']);
        $this->register('required_keys', static fn (array $params): RuleInterface => new RequiredKeys($params), signature: [1, [], 'key']);
        $this->register('allowed_keys', static fn (array $params): RuleInterface => new AllowedKeys($params), signature: [0, [], 'key']);
        $this->register('distinct', static fn (array $params): RuleInterface => new Distinct(...$params), signature: [0, ['?field', 'bool', 'bool']]);

        $this->register('required_if', static fn (array $params): RuleInterface => new When(Conditions::equals($params[0], $params[1]), new Required()), signature: [2, ['field', 'value']]);
        $this->register('required_with', static fn (array $params): RuleInterface => new When(Conditions::anyFilled(...$params), new Required()), signature: [1, [], 'field']);
        $this->register('required_without', static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::allFilled(...$params)), new Required()), signature: [1, [], 'field']);
        $this->register('prohibited_if', static fn (array $params): RuleInterface => new When(Conditions::equals($params[0], $params[1]), new Prohibited()), signature: [2, ['field', 'value']]);
        $this->register('exclude_if', static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), $params[2]), signature: [3, ['field', 'value', 'rule']]);
        $this->register('when', static fn (array $params): RuleInterface => self::createWhenRule($params), signature: [3, ['field', 'value', 'rule', '?rule']]);

        if ($passwordValidator !== null) {
            $this->register('password', static fn (): RuleInterface => new Password($passwordValidator), signature: [0, []]);
        }

        $this->register('uploaded_file', static fn (): RuleInterface => new UploadedFile(), signature: [0, []]);
        $this->register('file_size', static fn (array $params): RuleInterface => new FileSize(
            max: FileSize::parseSize($params[0]),
            min: isset($params[1]) ? FileSize::parseSize($params[1]) : 0,
        ), signature: [1, ['size', '?size']]);

        if ($detector !== null) {
            $this->register('mime_type', static fn (array $params): RuleInterface => new MimeType($detector, $params), signature: [1, [], 'mime']);
        }

        $this->register('file', static function (array $params) use ($detector): RuleInterface {
            $rules = [new UploadedFile()];
            if (isset($params[0])) {
                $rules[] = new FileSize(max: FileSize::parseSize($params[0]));
            }

            $mimeTypes = array_slice($params, 1);
            if ($mimeTypes !== []) {
                if ($detector === null) {
                    throw new InvalidArgumentException('The file rule requires a MIME detector when MIME types are configured.');
                }

                $rules[] = new MimeType($detector, $mimeTypes);
            }

            return count($rules) === 1 ? $rules[0] : new Sequential(...$rules);
        }, signature: [0, ['?size'], 'mime']);

        $this->register('exists', static fn (array $params): RuleInterface => new Exists(self::recordLookup($database, $params)), signature: [1, ['lookup', 'text']]);
        $this->register('unique', static fn (array $params): RuleInterface => new Unique(self::recordLookup($database, $params)), signature: [1, ['lookup', 'text']]);
    }

    private static function recordLookup(?DatabaseInterface $database, array $params): RecordLookupInterface
    {
        if ($params[0] instanceof RecordLookupInterface) {
            if (count($params) !== 1) {
                throw new InvalidArgumentException('A configured lookup does not accept a column argument.');
            }
            return $params[0];
        }
        if ($database === null) {
            throw new InvalidArgumentException('A database or configured record lookup is required.');
        }
        return new CycleRecordLookup($database, $params[0], $params[1] ?? 'id');
    }

    /** Retain exact decimal bounds when native representation would change their value. */
    private static function numericBound(int|float|string $value): int|float|string
    {
        if (!NumericComparator::isNumeric($value)) {
            throw new InvalidArgumentException('Invalid numeric bound.');
        }
        if (!is_string($value)) {
            return $value;
        }
        $parsed = NumberParser::tryParse($value);
        return $parsed !== null && NumericComparator::compareDecimal($parsed, $value) === 0
            ? $parsed
            : $value;
    }

    /** @param list<mixed> $params */
    private static function createWhenRule(array $params): When
    {
        [$field, $expected, $then] = $params;
        return When::forField($field, $expected, $then, $params[3] ?? null);
    }
}
