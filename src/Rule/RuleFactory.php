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
    /** @var array<string, callable(array): RuleInterface> */
    private array $factories = [];

    /** @var array<string, array{target: string, composite: bool}> */
    private array $aliases = [];

    /** @var array<string, true> */
    private array $compositeRules = [];

    /** @var array<string, callable(array): RuleInterface> */
    private array $defaultFactories;

    public function __construct(
        private readonly ?DatabaseInterface $database = null,
        private readonly ?MimeTypeDetectorInterface $detector = null,
        private readonly ?PasswordValidatorInterface $passwordValidator = null,
        private readonly ImageMetadataReaderInterface $imageMetadataReader = new NativeImageMetadataReader(),
    ) {
        $this->registerDefaults();
        $this->defaultFactories = $this->factories;
    }

    public function createRule(string $definition): RuleInterface
    {
        return $this->createDefinition($definition, 0);
    }

    private function createDefinition(string $definition, int $depth): RuleInterface
    {
        self::assertDepth($depth);
        $definition = trim($definition);
        if ($definition === '') {
            throw new InvalidArgumentException('Rule definition cannot be empty.');
        }

        if (RuleDefinitionParser::supports($definition)) {
            return $this->buildSequence(RuleDefinitionParser::parse($definition, $depth));
        }

        $colon = strpos($definition, ':');
        $name = self::normalizeName($colon === false ? $definition : substr($definition, 0, $colon));
        if ($colon !== false && $this->isComposite($name)) {
            return $this->createSingleRule($definition, $depth);
        }

        return $this->composeLegacy($this->splitByPipe($definition), $depth);
    }

    private static function assertDepth(int $depth): void
    {
        if ($depth > RuleDefinitionParser::MAX_DEPTH) {
            throw new InvalidArgumentException('Rule nesting limit exceeded.');
        }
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
     * Lower legacy pipe modifiers at the declaration boundary. There are no
     * marker rules in the execution tree. An exclusion condition wraps its whole legacy
     * group; Nullable/Sometimes wrap only the suffix after the modifier.
     *
     * @param non-empty-list<string> $parts
     */
    private function composeLegacy(array $parts, int $depth, ?string $group = null): RuleInterface
    {
        $guards = [];
        $children = [];
        foreach ($parts as $part) {
            $colon = strpos($part, ':');
            $name = strtolower(trim($colon === false ? $part : substr($part, 0, $colon)));
            if ($this->resolveName($name) === 'exclude_if' && $this->usesDefault($name)) {
                if ($colon === false) {
                    throw new InvalidArgumentException('exclude_if requires a field, expected value and a wrapped rule.');
                }
                $arguments = $this->splitByComma(substr($part, $colon + 1));
                if (count($arguments) !== 2 || $arguments[0] === '') {
                    throw new InvalidArgumentException('exclude_if requires a field, expected value and a wrapped rule.');
                }
                $guards[] = [$arguments[0], RuleArguments::conditionValue($arguments[1])];
            } else {
                $children[] = $part;
            }
        }
        if ($children === []) {
            throw new InvalidArgumentException('A modifier requires a wrapped rule.');
        }

        // Prefix guards and suffix modifiers also create nested runtime
        // rules, even though the legacy pipe syntax has no parentheses.
        $guardDepth = $depth + count($guards);
        self::assertDepth($guardDepth);
        if ($group === null || $group === 'allof') {
            $childDepth = $guardDepth;
            $prepared = [];
            foreach ($children as $part) {
                $name = strtolower($part);
                $canonical = $this->resolveName($name);
                if (in_array($canonical, ['nullable', 'sometimes'], true) && $this->usesDefault($name)) {
                    self::assertDepth(++$childDepth);
                    $prepared[] = $canonical;
                } else {
                    $prepared[] = $this->createSingleRule($part, $childDepth);
                }
            }
            $rules = [];
            foreach (array_reverse($prepared) as $part) {
                if (is_string($part)) {
                    if ($rules === []) {
                        throw new InvalidArgumentException($part . ' requires a following rule.');
                    }
                    $inner = RuleComposer::all(...array_reverse($rules));
                    $rules = [$part === 'nullable' ? new Nullable($inner) : new Sometimes($inner)];
                } else {
                    $rules[] = $part;
                }
            }
            $result = RuleComposer::all(...array_reverse($rules));
        } else {
            $rules = array_map(fn (string $child): RuleInterface => $this->createDefinition($child, $guardDepth), $children);
            $result = $this->createNamed($group, $rules);
        }

        foreach (array_reverse($guards) as [$field, $expected]) {
            $result = $this->createNamed('exclude_if', [$field, $expected, $result]);
        }

        return $result;
    }

    /**
     * @param string|array<array-key, mixed> $names A rule name or names starting with the canonical name.
     * @param callable(array): RuleInterface $ruleFactory
     */
    public function withFactory(
        string|array $names,
        callable $ruleFactory,
        bool $composite = false,
    ): self {
        $next = clone $this;
        $next->register($names, $ruleFactory, $composite);
        return $next;
    }

    /** Create an independent factory with an additional alias. */
    public function withAlias(string $alias, string $target, bool $composite = false): self
    {
        $next = clone $this;
        $next->alias($alias, $target, $composite);
        return $next;
    }

    private function register(string|array $names, callable $ruleFactory, bool $composite = false): void
    {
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
        $this->factories[$name] = \Closure::fromCallable($ruleFactory);
        if ($composite) {
            $this->compositeRules[$name] = true;
        } else {
            unset($this->compositeRules[$name]);
        }

        foreach ($names as $alias) {
            $this->alias($alias, $name);
        }
    }

    private function alias(string $alias, string $target, bool $composite = false): void
    {
        $alias = self::registrationName($alias);
        $target = self::registrationName($target);

        if (!isset($this->factories[$target])) {
            throw new InvalidArgumentException(sprintf('Unknown rule: "%s"', $target));
        }

        $this->aliases[$alias] = ['target' => $target, 'composite' => $composite];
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

    private function createSingleRule(string $definition, int $depth): RuleInterface
    {
        self::assertDepth($depth);
        $definition = trim($definition);
        if (RuleDefinitionParser::supports($definition)) {
            return $this->buildSequence(RuleDefinitionParser::parse($definition, $depth));
        }

        $colon = strpos($definition, ':');
        $name = self::normalizeName($colon === false ? $definition : substr($definition, 0, $colon));
        $factory = $this->resolveFactory($name);
        if ($factory === null) {
            throw $this->unavailableRule($name, quoted: true);
        }

        $canonical = $this->resolveName($name);
        if ($colon !== false && $this->usesDefault($name)
            && in_array($canonical, ['allof', 'oneof', 'sequential'], true)
        ) {
            return $this->composeLegacy($this->splitCompositeRules(substr($definition, $colon + 1)), $depth + 1, $canonical);
        }

        $params = $colon === false
            ? []
            : $this->parseParams(substr($definition, $colon + 1), $name, $depth);

        if ($this->usesDefault($name)) {
            if ($canonical === 'when') {
                if (count($params) < 2 || count($params) > 3 || !str_contains($params[0], ':')
                    || (count($params) === 3 && $params[2] === '')
                ) {
                    throw new InvalidArgumentException('when requires a condition and one or two branches.');
                }
                [$field, $expected] = explode(':', $params[0], 2);
                $params = [
                    $field,
                    RuleArguments::conditionValue($expected),
                    $this->createDefinition($params[1], $depth + 1),
                    isset($params[2]) ? $this->createDefinition($params[2], $depth + 1) : null,
                ];
            }
        }
        return $this->instantiate($name, $params, legacy: $canonical !== 'when');
    }

    public function createNamed(string $name, array $arguments = []): RuleInterface
    {
        return $this->instantiate(self::normalizeName($name), $arguments);
    }

    private function instantiate(string $name, array $arguments, bool $legacy = false): RuleInterface
    {
        $factory = $this->resolveFactory($name) ?? throw $this->unavailableRule($name);
        if (!array_is_list($arguments)) {
            throw new InvalidArgumentException('Rule arguments must be a positional list.');
        }
        if ($this->usesDefault($name)) {
            $arguments = RuleArguments::normalize($this->resolveName($name), $arguments, $legacy);
        }
        return $factory($arguments);
    }

    private function unavailableRule(string $name, bool $quoted = false): InvalidArgumentException
    {
        return new InvalidArgumentException(match ($name) {
            'password' => 'The password rule requires a configured password validator.',
            'mime_type' => 'The mime_type rule requires a configured MIME detector.',
            default => $quoted ? sprintf('Unknown rule: "%s"', $name) : 'Unknown rule: ' . $name,
        });
    }

    private static function normalizeName(string $name): string
    {
        return strtolower(trim($name));
    }

    private function usesDefault(string $name): bool
    {
        $name = $this->resolveName($name);
        return isset($this->defaultFactories[$name]) && $this->factories[$name] === $this->defaultFactories[$name];
    }

    /** @return callable(array): RuleInterface|null */
    private function resolveFactory(string $name): ?callable
    {
        return $this->factories[$this->resolveName($name)] ?? null;
    }

    private function resolveName(string $name): string
    {
        return isset($this->factories[$name]) ? $name : ($this->aliases[$name]['target'] ?? $name);
    }

    private function isComposite(string $name): bool
    {
        if (isset($this->factories[$name])) {
            return isset($this->compositeRules[$name]);
        }
        $alias = $this->aliases[$name] ?? null;
        return $alias !== null && ($alias['composite'] || isset($this->compositeRules[$alias['target']]));
    }

    /** @return list<RuleInterface|string> */
    private function parseParams(string $content, string $parentRule, int $depth): array
    {
        $name = $this->resolveName($parentRule);
        if (in_array($name, ['regex', 'not_regex'], true)) {
            return [$content];
        }

        $nested = $this->isComposite($parentRule);
        if ($nested && in_array($name, ['arrayof', 'array_of', 'nullable', 'sometimes'], true)) {
            return [$this->createDefinition($content, $depth + 1)];
        }
        if ($nested) {
            return array_map(fn (string $child): RuleInterface => $this->createDefinition($child, $depth + 1), $this->splitCompositeRules($content));
        }

        return $this->splitByComma($content);
    }

    /** @return non-empty-list<string> */
    private function splitCompositeRules(string $content): array
    {
        $content = trim($content);
        if ($content === '') {
            throw new InvalidArgumentException('Composite rule requires at least one nested rule.');
        }

        if (str_contains($content, '|')) {
            return $this->splitByPipe($content);
        }

        if (!str_contains($content, ',') || RuleDefinitionParser::supports($content)) {
            return [$content];
        }

        $children = array_map('trim', explode(',', $content));

        if (count($children) > 1 && array_all(
            $children,
            fn (string $child): bool => !str_contains($child, ':') && $this->has($child),
        )) {
            return $children;
        }

        // Parameterized nested rules must use the unambiguous pipe separator,
        // for example: oneof:email|length:2,100.
        return [$content];
    }

    /** @return non-empty-list<string> */
    private function splitByPipe(string $content): array
    {
        $parts = [];
        $length = strlen($content);
        $offset = 0;
        do {
            $offset += strspn($content, " \t\n\r\0\v", $offset);
            $separator = strpos($content, '|', $offset);

            // Recognize a nested call or regex only at a rule boundary.
            // Parentheses and quotes in ordinary legacy parameters remain
            // literal; they do not change the meaning of a pipe.
            $nestedStart = $offset;
            while ($nestedStart < $length) {
                if (preg_match('/\G\s*[A-Za-z_][A-Za-z0-9_-]*\s*\(/', $content, $match, 0, $nestedStart) === 1) {
                    $opening = $nestedStart + strlen($match[0]) - 1;
                    $separator = strpos($content, '|', $this->findCallEnd($content, $opening) + 1);
                    break;
                }

                $colon = $nestedStart + strcspn($content, ':|', $nestedStart);
                if ($colon === $length || $content[$colon] !== ':') {
                    break;
                }
                $name = self::normalizeName(substr($content, $nestedStart, $colon - $nestedStart));
                if (in_array($this->resolveName($name), ['regex', 'not_regex'], true)) {
                    $regexEnd = $this->findRegexEnd($content, $colon + 1);
                    $separator = $regexEnd === false ? false : strpos($content, '|', $regexEnd + 1);
                    break;
                }
                if (!$this->isComposite($name)) {
                    break;
                }
                $nestedStart = $colon + 1;
            }

            $part = trim($separator === false
                ? substr($content, $offset)
                : substr($content, $offset, $separator - $offset));
            if ($part === '') {
                throw new InvalidArgumentException($offset === 0
                    ? 'Empty rule in pipe sequence.'
                    : 'A pipe must be followed by a rule.');
            }
            $parts[] = $part;
            if ($separator === false) {
                return $parts;
            }
            $offset = $separator + 1;
        } while (true);
    }

    /** Find the end of a nested call without interpreting any arguments. */
    private function findCallEnd(string $content, int $opening): int
    {
        $depth = 1;
        $quoted = false;
        $escaped = false;
        for ($index = $opening + 1, $length = strlen($content); $index < $length; ++$index) {
            $character = $content[$index];
            if ($quoted) {
                if (!$escaped && $character === '"') {
                    $quoted = false;
                }
                $escaped = !$escaped && $character === '\\';
                continue;
            }
            if ($character === '"') {
                $quoted = true;
            } elseif ($character === '(') {
                ++$depth;
            } elseif ($character === ')' && --$depth === 0) {
                return $index;
            }
        }
        throw new InvalidArgumentException('Unterminated rule call.');
    }

    /** @return list<string> */
    private function splitByComma(string $content): array
    {
        if (str_contains($content, '|')) {
            return [$content];
        }

        return array_map('trim', explode(',', $content));
    }

    private function findRegexEnd(string $content, int $start): int|false
    {
        $start += strspn($content, " \t\n\r\v\f", $start);
        if (!isset($content[$start])) {
            return false;
        }

        $opening = $content[$start];
        $closing = match ($opening) {
            '(' => ')',
            '[' => ']',
            '{' => '}',
            '<' => '>',
            default => $opening,
        };
        $depth = 1;
        $escaped = false;

        for ($index = $start + 1, $length = strlen($content); $index < $length; $index++) {
            $character = $content[$index];
            if (!$escaped && $opening !== $closing && $character === $opening) {
                $depth++;
            }
            if (!$escaped && $character === $closing && --$depth === 0) {
                return $index;
            }

            $escaped = !$escaped && $character === '\\';
        }

        return false;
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

        $this->register(['allof', 'all_of'], static fn (array $params): RuleInterface => RuleComposer::all(...$params), composite: true);
        $this->register(['oneof', 'one_of'], static fn (array $params): RuleInterface => new OneOf(...$params), composite: true);
        $this->register(['arrayof', 'array_of'], static fn (array $params): RuleInterface => new ArrayOf(...$params), composite: true);

        $this->factories['required'] = static fn (): RuleInterface => new Required();
        $this->register('nullable', static fn (array $params): RuleInterface => new Nullable(...$params), composite: true);
        $this->register('sometimes', static fn (array $params): RuleInterface => new Sometimes(...$params), composite: true);
        $this->register('sequential', static fn (array $params): RuleInterface => new Sequential(...$params), composite: true);
        $this->factories['present'] = static fn (): RuleInterface => new Present();
        $this->factories['missing'] = static fn (): RuleInterface => new Missing();
        $this->factories['is_null'] = static fn (): RuleInterface => new IsNull();
        $this->factories['not_null'] = static fn (): RuleInterface => new NotNull();
        $this->factories['filled'] = static fn (): RuleInterface => new Filled();
        $this->factories['in'] = static fn (array $params): RuleInterface => new In($params);
        $this->factories['not_in'] = static fn (array $params): RuleInterface => new NotIn($params);
        $this->factories['accepted'] = static fn (): RuleInterface => new Accepted();
        $this->factories['starts_with'] = static fn (array $params): RuleInterface => new StartsWith(...$params);
        $this->factories['ends_with'] = static fn (array $params): RuleInterface => new EndsWith(...$params);
        $this->factories['contains'] = static fn (array $params): RuleInterface => new Contains(...$params);
        $this->factories['ascii'] = static fn (array $params): RuleInterface => new Ascii();
        $this->factories['lowercase'] = static fn (array $params): RuleInterface => new Lowercase();
        $this->factories['uppercase'] = static fn (array $params): RuleInterface => new Uppercase();
        $this->factories['hostname'] = static fn (array $params): RuleInterface => new Hostname();
        $this->factories['mac_address'] = static fn (array $params): RuleInterface => new MacAddress();
        $this->factories['hex_color'] = static fn (array $params): RuleInterface => new HexColor();
        $this->factories['semver'] = static fn (): RuleInterface => new SemVer();
        $this->factories['ulid'] = static fn (): RuleInterface => new Ulid();
        $this->factories['luhn'] = static fn (): RuleInterface => new Luhn();
        $this->factories['isbn'] = static fn (): RuleInterface => new Isbn();
        $this->factories['bic'] = static fn (): RuleInterface => new Bic();
        $this->factories['country'] = static fn (): RuleInterface => new Country();
        $this->factories['currency'] = static fn (): RuleInterface => new Currency();
        $this->factories['language'] = static fn (): RuleInterface => new Language();
        $this->factories['locale'] = static fn (): RuleInterface => new Locale();
        $this->factories['iban'] = static fn (): RuleInterface => new Iban();
        $this->factories['file_extension'] = static fn (array $params): RuleInterface => new FileExtension(...$params);
        $this->factories['image'] = static fn (): RuleInterface => new Image($reader);
        $this->factories['image_dimensions'] = static fn (array $params): RuleInterface => new ImageDimensions(...$params, reader: $reader);
        $this->factories['aspect_ratio'] = static fn (array $params): RuleInterface => new AspectRatio(...$params, reader: $reader);
        $this->factories['declined'] = static fn (array $params): RuleInterface => new Declined();
        $this->factories['prohibited'] = static fn (array $params): RuleInterface => new Prohibited();
        $this->factories['literal'] = static fn (array $params): RuleInterface => new Literal(...$params);
        $this->factories['required_unless'] = static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), new Required());
        $this->factories['prohibited_unless'] = static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), new Prohibited());

        $this->factories['string'] = static fn (): RuleInterface => new IsString();
        $this->factories['int'] = static fn (array $params): RuleInterface => new IsInt(...$params);
        $this->factories['array'] = static fn (array $params): RuleInterface => new IsArray(...$params);
        $this->factories['numeric'] = static fn (): RuleInterface => new Numeric();
        $this->factories['float'] = static fn (array $params): RuleInterface => new IsFloat(...$params);
        $this->factories['digits'] = static fn (array $params): RuleInterface => new Digits(...$params);
        $this->factories['decimal'] = static fn (array $params): RuleInterface => new Decimal(...$params);
        $this->factories['multiple_of'] = static fn (array $params): RuleInterface => new MultipleOf(...$params);
        $this->factories['json'] = static fn (array $params): RuleInterface => new Json(...$params);
        $this->factories['enum'] = static fn (array $params): RuleInterface => new Enum(...$params);
        $this->alias('is_float', 'float');
        $this->factories['boolean'] = static fn (array $params): RuleInterface => new IsBoolean(...$params);
        $this->alias('integer', 'int');
        $this->alias('is_int', 'int');
        $this->alias('is_string', 'string');
        $this->alias('is_array', 'array');
        $this->alias('bool', 'boolean');
        $this->alias('is_bool', 'boolean');

        $this->factories['email'] = static fn (): RuleInterface => new Email();
        $this->factories['url'] = static fn (array $params): RuleInterface => $params === [] ? new Url() : new Url($params);
        $this->factories['regex'] = static fn (array $params): RuleInterface => new Regex(...$params);
        $this->factories['not_regex'] = static fn (array $params): RuleInterface => new NotRegex(...$params);
        $this->factories['uuid'] = static fn (array $params): RuleInterface => new Uuid(...$params);
        $this->factories['ip'] = static fn (array $params): RuleInterface => new Ip(...$params);
        $this->factories['cidr'] = static fn (array $params): RuleInterface => new Cidr(...$params);
        $this->factories['alpha'] = static fn (array $params): RuleInterface => new Alpha(...$params);
        $this->factories['alpha_num'] = static fn (array $params): RuleInterface => new AlphaNumeric(...$params);
        $this->factories['alpha_dash'] = static fn (array $params): RuleInterface => new AlphaDash(...$params);
        $this->factories['length'] = static fn (array $params): RuleInterface => new Length(...$params);
        $this->factories['phone'] = static fn (array $params): RuleInterface => new Phone(...$params);

        $this->factories['range'] = static fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) ? self::numericBound($params[0]) : null,
            max: isset($params[1]) ? self::numericBound($params[1]) : null,
        );
        $this->factories['min'] = static fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) ? self::numericBound($params[0]) : null,
        );
        $this->factories['max'] = static fn (array $params): RuleInterface => new Range(
            max: isset($params[0]) ? self::numericBound($params[0]) : null,
        );
        $this->factories['positive'] = static fn (array $params): RuleInterface => new Positive(...$params);
        $this->factories['negative'] = static fn (array $params): RuleInterface => new Negative(...$params);

        $this->factories['equals'] = static fn (array $params): RuleInterface => new Equals(...$params);
        $this->factories['not_equals'] = static fn (array $params): RuleInterface => new NotEquals(...$params);
        $this->factories['gt'] = static fn (array $params): RuleInterface => new GreaterThan(...$params);
        $this->factories['gte'] = static fn (array $params): RuleInterface => new GreaterThan($params[0], orEqual: true);
        $this->factories['lt'] = static fn (array $params): RuleInterface => new LessThan(...$params);
        $this->factories['lte'] = static fn (array $params): RuleInterface => new LessThan($params[0], orEqual: true);
        $this->factories['confirmed'] = static fn (array $params): RuleInterface => new Confirmed(...$params);

        $this->factories['date'] = static fn (array $params): RuleInterface => new Date(...$params);
        $this->factories['date_time'] = static fn (): RuleInterface => new DateTime();
        $this->factories['date_range'] = static fn (array $params): RuleInterface => new DateRange(...$params);
        $this->factories['time'] = static fn (): RuleInterface => new Time();
        $this->factories['timezone'] = static fn (): RuleInterface => new Timezone();
        $this->factories['date_format'] = static fn (array $params): RuleInterface => new DateFormat(...$params);
        $this->factories['before'] = static fn (array $params): RuleInterface => new Before(...$params);
        $this->factories['before_or_equal'] = static fn (array $params): RuleInterface => new Before(
            $params[0], orEqual: true, graceMinutes: $params[1] ?? 0,
        );
        $this->factories['after'] = static fn (array $params): RuleInterface => new After(...$params);
        $this->factories['after_or_equal'] = static fn (array $params): RuleInterface => new After(
            $params[0], orEqual: true, graceMinutes: $params[1] ?? 0,
        );

        $this->factories['count'] = static fn (array $params): RuleInterface => new Count(...$params);
        $this->factories['required_with_all'] = static fn (array $params): RuleInterface => new When(Conditions::allFilled(...$params), new Required());
        $this->factories['required_without_all'] = static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::anyFilled(...$params)), new Required());
        $this->factories['exactly_one'] = static fn (array $params): RuleInterface => new FilledFields($params, min: 1, max: 1);
        $this->factories['at_least_one'] = static fn (array $params): RuleInterface => new FilledFields($params, min: 1);
        $this->factories['mutually_exclusive'] = static fn (array $params): RuleInterface => new FilledFields($params, max: 1);
        $this->factories['filled_fields'] = static fn (array $params): RuleInterface => new FilledFields(array_slice($params, 2), min: $params[0], max: $params[1]);
        $this->factories['required_keys'] = static fn (array $params): RuleInterface => new RequiredKeys($params);
        $this->factories['allowed_keys'] = static fn (array $params): RuleInterface => new AllowedKeys($params);
        $this->factories['distinct'] = static fn (array $params): RuleInterface => new Distinct(...$params);

        $this->factories['required_if'] = static fn (array $params): RuleInterface => new When(Conditions::equals($params[0], $params[1]), new Required());
        $this->factories['required_with'] = static fn (array $params): RuleInterface => new When(Conditions::anyFilled(...$params), new Required());
        $this->factories['required_without'] = static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::allFilled(...$params)), new Required());
        $this->factories['prohibited_if'] = static fn (array $params): RuleInterface => new When(Conditions::equals($params[0], $params[1]), new Prohibited());
        $this->factories['exclude_if'] = static fn (array $params): RuleInterface => new When(Conditions::not(Conditions::equals($params[0], $params[1])), $params[2]);
        $this->factories['when'] = static fn (array $params): RuleInterface => self::createWhenRule($params);

        if ($passwordValidator !== null) {
            $this->factories['password'] = static fn (): RuleInterface => new Password($passwordValidator);
        }

        $this->factories['uploaded_file'] = static fn (): RuleInterface => new UploadedFile();
        $this->factories['file_size'] = static fn (array $params): RuleInterface => new FileSize(
            max: FileSize::parseSize($params[0]),
            min: isset($params[1]) ? FileSize::parseSize($params[1]) : 0,
        );

        if ($detector !== null) {
            $this->factories['mime_type'] = static fn (array $params): RuleInterface => new MimeType($detector, $params);
        }

        $this->factories['file'] = static function (array $params) use ($detector): RuleInterface {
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
        };

        $this->factories['exists'] = static fn (array $params): RuleInterface => new Exists(self::recordLookup($database, $params));
        $this->factories['unique'] = static fn (array $params): RuleInterface => new Unique(self::recordLookup($database, $params));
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
