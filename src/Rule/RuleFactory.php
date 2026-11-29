<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Stdlib\PasswordValidatorInterface;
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
    ) {
        $this->registerDefaults();
        $this->defaultFactories = $this->factories;
    }

    public function createRule(string $definition): RuleInterface
    {
        $definition = trim($definition);
        if ($definition === '') {
            throw new InvalidArgumentException('Rule definition cannot be empty.');
        }

        $colon = strpos($definition, ':');
        $name = strtolower($colon === false ? $definition : substr($definition, 0, $colon));
        if ($colon !== false && $this->isComposite($name)) {
            return $this->createSingleRule($definition);
        }

        return $this->composeLegacy($this->splitByPipe($definition));
    }

    /**
     * Lower legacy pipe modifiers at the declaration boundary. There are no
     * marker rules in the execution tree. ExcludeIf wraps its whole legacy
     * group; Nullable/Sometimes wrap only the suffix after the modifier.
     *
     * @param non-empty-list<string> $parts
     */
    private function composeLegacy(array $parts, ?string $group = null): RuleInterface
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
                $guards[] = [$arguments[0], $this->castValue($arguments[1])];
            } else {
                $children[] = $part;
            }
        }
        if ($children === []) {
            throw new InvalidArgumentException('A modifier requires a wrapped rule.');
        }

        if ($group === null || $group === 'allof') {
            $prepared = [];
            foreach ($children as $part) {
                $name = strtolower($part);
                $canonical = $this->resolveName($name);
                $prepared[] = in_array($canonical, ['nullable', 'sometimes'], true) && $this->usesDefault($name)
                    ? $canonical
                    : $this->createSingleRule($part);
            }
            $rules = [];
            foreach (array_reverse($prepared) as $part) {
                if (is_string($part)) {
                    if ($rules === []) {
                        throw new InvalidArgumentException($part . ' requires a following rule.');
                    }
                    $inner = RuleComposer::all(...$rules);
                    $rules = [$part === 'nullable' ? new Nullable($inner) : new Sometimes($inner)];
                } else {
                    array_unshift($rules, $part);
                }
            }
            $result = RuleComposer::all(...$rules);
        } else {
            $rules = array_map($this->createRule(...), $children);
            $result = $this->createNamed($group, $rules);
        }

        foreach (array_reverse($guards) as [$field, $expected]) {
            $result = new ExcludeIf($field, $expected, $result);
        }

        return $result;
    }

    /**
     * @param string|array<array-key, mixed> $names A rule name or names starting with the canonical name.
     * @param callable(array): RuleInterface $ruleFactory
     */
    public function register(
        string|array $names,
        callable $ruleFactory,
        bool $composite = false,
    ): RuleFactory {
        $names = is_array($names) ? array_values($names) : [$names];
        if ($names === []) {
            throw new InvalidArgumentException('Rule name must be a non-empty string.');
        }

        $names = array_map(static function (mixed $name): string {
            if (!is_string($name) || trim($name) === '') {
                throw new InvalidArgumentException('Rule name must be a non-empty string.');
            }

            return strtolower(trim($name));
        }, $names);
        $name = array_shift($names);
        $this->factories[$name] = $ruleFactory;
        if ($composite) {
            $this->compositeRules[$name] = true;
        } else {
            unset($this->compositeRules[$name]);
        }

        foreach ($names as $alias) {
            $this->alias($alias, $name);
        }

        return $this;
    }

    public function alias(string $alias, string $target, bool $composite = false): RuleFactory
    {
        $alias = strtolower(trim($alias));
        $target = strtolower(trim($target));

        if ($alias === '' || !isset($this->factories[$target])) {
            throw new InvalidArgumentException(sprintf('Unknown rule: "%s"', $target));
        }

        $this->aliases[$alias] = ['target' => $target, 'composite' => $composite];

        return $this;
    }

    public function has(string $name): bool
    {
        $name = strtolower($name);

        return isset($this->factories[$name]) || isset($this->aliases[$name]);
    }

    /** @param array<array-key, mixed> $definitions */
    public function createRules(array $definitions): array
    {
        $rules = [];

        foreach ($definitions as $field => $definition) {
            if ($definition instanceof RuleInterface) {
                $rules[$field] = $definition;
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

            $rules[$field] = $this->createRule($definition);
        }

        return $rules;
    }

    private function createSingleRule(string $definition): RuleInterface
    {
        $definition = trim($definition);

        $colon = strpos($definition, ':');
        $name = strtolower($colon === false ? $definition : substr($definition, 0, $colon));
        $factory = $this->resolveFactory($name);
        if ($factory === null) {
            throw new InvalidArgumentException(sprintf('Unknown rule: "%s"', $name));
        }

        $canonical = $this->resolveName($name);
        if ($colon !== false && $this->usesDefault($name)
            && in_array($canonical, ['allof', 'oneof', 'sequential'], true)
        ) {
            return $this->composeLegacy($this->splitCompositeRules(substr($definition, $colon + 1)), $canonical);
        }

        $params = $colon === false
            ? []
            : $this->parseParams(substr($definition, $colon + 1), $name);

        return $this->createNamed($name, $params);
    }

    public function createNamed(string $name, array $arguments = []): RuleInterface
    {
        $name = strtolower(trim($name));
        $factory = $this->resolveFactory($name) ?? throw new InvalidArgumentException('Unknown rule: ' . $name);
        if (!array_is_list($arguments)) {
            throw new InvalidArgumentException('Rule arguments must be a positional list.');
        }
        return $factory($arguments);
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
    private function parseParams(string $content, string $parentRule): array
    {
        $name = $this->resolveName($parentRule);
        if ($name === 'regex') {
            return [$content];
        }

        $nested = $this->isComposite($parentRule);
        if ($nested && in_array($name, ['arrayof', 'array_of', 'nullable', 'sometimes'], true)) {
            return [$this->createRule($content)];
        }
        if ($nested) {
            return array_map($this->createRule(...), $this->splitCompositeRules($content));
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

        if (!str_contains($content, ',')) {
            return [$content];
        }

        $children = array_values(array_filter(
            array_map('trim', explode(',', $content)),
            static fn (string $child): bool => $child !== '',
        ));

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

        while (($content = ltrim($content)) !== '') {
            $separator = strpos($content, '|');

            // A regex can be the child of several nested composite rules.
            $start = 0;
            while (($colon = strpos($content, ':', $start)) !== false
                && ($separator === false || $colon < $separator)
            ) {
                $name = strtolower(ltrim(substr($content, $start, $colon - $start)));
                if ($this->resolveName($name) === 'regex') {
                    $regexEnd = $this->findRegexEnd($content, $colon + 1);
                    $separator = $regexEnd === false ? false : strpos($content, '|', $regexEnd + 1);
                    break;
                }
                if (!$this->isComposite($name)) {
                    break;
                }
                $start = $colon + 1;
            }

            if ($separator === false) {
                $parts[] = trim($content);
                break;
            }

            $part = trim(substr($content, 0, $separator));
            if ($part !== '') {
                $parts[] = $part;
            }

            $content = substr($content, $separator + 1);
        }

        return $parts === [] ? [''] : $parts;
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
        if (!isset($content[$start])) {
            return false;
        }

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
                while (isset($content[$index + 1])
                    && preg_match('/[imsxADSUXJu]/', $content[$index + 1]) === 1
                ) {
                    $index++;
                }

                return $index;
            }

            $escaped = $character === '\\' && !$escaped;
            if ($character !== '\\') {
                $escaped = false;
            }
        }

        return false;
    }

    private function registerDefaults(): void
    {
        $this->register(['allof', 'all_of'], static fn (array $params): RuleInterface => RuleComposer::all(...$params), composite: true);
        $this->register(['oneof', 'one_of'], static fn (array $params): RuleInterface => new OneOf(...$params), composite: true);
        $this->register(['arrayof', 'array_of'], static fn (array $params): RuleInterface => new ArrayOf(
            $params[0] ?? throw new InvalidArgumentException('arrayof requires a nested rule.'),
        ), composite: true);

        $this->factories['required'] = static fn (): RuleInterface => new Required();
        $this->register('nullable', static fn (array $params): RuleInterface => count($params) === 1 && $params[0] instanceof RuleInterface
            ? new Nullable($params[0])
            : throw new InvalidArgumentException('nullable requires one wrapped rule.'), composite: true);
        $this->register('sometimes', static fn (array $params): RuleInterface => count($params) === 1 && $params[0] instanceof RuleInterface
            ? new Sometimes($params[0])
            : throw new InvalidArgumentException('sometimes requires one wrapped rule.'), composite: true);
        $this->register('sequential', static fn (array $params): RuleInterface => new Sequential(...$params), composite: true);
        $this->factories['present'] = static fn (): RuleInterface => new Present();
        $this->factories['missing'] = static fn (): RuleInterface => new Missing();
        $this->factories['is_null'] = static fn (): RuleInterface => new IsNull();
        $this->factories['not_null'] = static fn (): RuleInterface => new NotNull();
        $this->factories['filled'] = static fn (): RuleInterface => new Filled();
        $this->factories['in'] = static fn (array $params): RuleInterface => new In($params);
        $this->factories['not_in'] = static fn (array $params): RuleInterface => new NotIn($params);
        $this->factories['accepted'] = static fn (): RuleInterface => new Accepted();

        $this->factories['string'] = static fn (): RuleInterface => new IsString();
        $this->factories['int'] = static fn (array $params): RuleInterface => new IsInt(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'strict'], true),
        );
        $this->factories['array'] = static fn (array $params): RuleInterface => new IsArray(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'list'], true),
        );
        $this->factories['numeric'] = static fn (): RuleInterface => new Numeric();
        $this->factories['boolean'] = static fn (array $params): RuleInterface => new IsBoolean(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'strict'], true),
        );
        $this->alias('integer', 'int');
        $this->alias('is_int', 'int');
        $this->alias('is_string', 'string');
        $this->alias('is_array', 'array');
        $this->alias('bool', 'boolean');
        $this->alias('is_bool', 'boolean');

        $this->factories['email'] = static fn (): RuleInterface => new Email();
        $this->factories['url'] = static fn (array $params): RuleInterface => $params === [] ? new Url() : new Url($params);
        $this->factories['regex'] = static fn (array $params): RuleInterface => new Regex((string) ($params[0] ?? throw new InvalidArgumentException('regex requires a pattern.')));
        $this->factories['uuid'] = static fn (array $params): RuleInterface => new Uuid(
            isset($params[0]) && $params[0] !== '' ? (int) $params[0] : null,
        );
        $this->factories['alpha'] = static fn (array $params): RuleInterface => new Alpha(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'ascii'], true),
        );
        $this->factories['alpha_num'] = static fn (array $params): RuleInterface => new AlphaNumeric(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'ascii'], true),
        );
        $this->factories['alpha_dash'] = static fn (array $params): RuleInterface => new AlphaDash(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1', 'ascii'], true),
        );
        $this->factories['length'] = static fn (array $params): RuleInterface => new Length(
            min: isset($params[0]) && $params[0] !== '' ? (int) $params[0] : null,
            max: isset($params[1]) && $params[1] !== '' ? (int) $params[1] : null,
        );
        $this->factories['phone'] = static fn (array $params): RuleInterface => new Phone(
            isset($params[0]) && $params[0] !== '' ? (string) $params[0] : null,
        );

        $this->factories['range'] = fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) && $params[0] !== '' ? $this->numericBound((string) $params[0]) : null,
            max: isset($params[1]) && $params[1] !== '' ? $this->numericBound((string) $params[1]) : null,
        );
        $this->factories['min'] = fn (array $params): RuleInterface => new Range(
            min: isset($params[0]) && $params[0] !== '' ? $this->numericBound((string) $params[0]) : null,
        );
        $this->factories['max'] = fn (array $params): RuleInterface => new Range(
            max: isset($params[0]) && $params[0] !== '' ? $this->numericBound((string) $params[0]) : null,
        );
        $this->factories['positive'] = static fn (array $params): RuleInterface => new Positive(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1'], true),
        );
        $this->factories['negative'] = static fn (array $params): RuleInterface => new Negative(
            isset($params[0]) && in_array(strtolower((string) $params[0]), ['true', '1'], true),
        );

        $this->factories['equals'] = static fn (array $params): RuleInterface => new Equals(
            (string) ($params[0] ?? throw new InvalidArgumentException('equals requires field.')),
            !isset($params[1]) || !in_array(strtolower((string) $params[1]), ['false', '0'], true),
        );
        $this->factories['not_equals'] = static fn (array $params): RuleInterface => new NotEquals(
            (string) ($params[0] ?? throw new InvalidArgumentException('not_equals requires field.')),
            !isset($params[1]) || !in_array(strtolower((string) $params[1]), ['false', '0'], true),
        );
        $this->factories['gt'] = static fn (array $params): RuleInterface => new GreaterThan(
            (string) ($params[0] ?? throw new InvalidArgumentException('gt requires field.')),
            isset($params[1]) && in_array(strtolower((string) $params[1]), ['true', '1'], true),
        );
        $this->factories['gte'] = static fn (array $params): RuleInterface => new GreaterThan(
            (string) ($params[0] ?? throw new InvalidArgumentException('gte requires field.')),
            orEqual: true,
        );
        $this->factories['lt'] = static fn (array $params): RuleInterface => new LessThan(
            (string) ($params[0] ?? throw new InvalidArgumentException('lt requires field.')),
            isset($params[1]) && in_array(strtolower((string) $params[1]), ['true', '1'], true),
        );
        $this->factories['lte'] = static fn (array $params): RuleInterface => new LessThan(
            (string) ($params[0] ?? throw new InvalidArgumentException('lte requires field.')),
            orEqual: true,
        );
        $this->factories['confirmed'] = static fn (array $params): RuleInterface => new Confirmed((string) ($params[0] ?? 'confirmation'));

        $this->factories['date'] = static fn (): RuleInterface => new Date();
        $this->factories['date_format'] = static fn (array $params): RuleInterface => new DateFormat(
            (string) ($params[0] ?? throw new InvalidArgumentException('date_format requires format.')),
        );
        $this->factories['before'] = static fn (array $params): RuleInterface => new Before(
            $params[0] ?? throw new InvalidArgumentException('before requires date.'),
            isset($params[1]) && in_array(strtolower((string) $params[1]), ['true', '1'], true),
            isset($params[2]) && $params[2] !== '' ? (int) $params[2] : 0,
        );
        $this->factories['before_or_equal'] = static fn (array $params): RuleInterface => new Before(
            $params[0] ?? throw new InvalidArgumentException('before_or_equal requires date.'),
            orEqual: true,
            graceMinutes: isset($params[1]) && $params[1] !== '' ? (int) $params[1] : 0,
        );
        $this->factories['after'] = static fn (array $params): RuleInterface => new After(
            $params[0] ?? throw new InvalidArgumentException('after requires date.'),
            isset($params[1]) && in_array(strtolower((string) $params[1]), ['true', '1'], true),
            isset($params[2]) && $params[2] !== '' ? (int) $params[2] : 0,
        );
        $this->factories['after_or_equal'] = static fn (array $params): RuleInterface => new After(
            $params[0] ?? throw new InvalidArgumentException('after_or_equal requires date.'),
            orEqual: true,
            graceMinutes: isset($params[1]) && $params[1] !== '' ? (int) $params[1] : 0,
        );

        $this->factories['count'] = static fn (array $params): RuleInterface => new Count(
            min: isset($params[0]) && $params[0] !== '' ? (int) $params[0] : null,
            max: isset($params[1]) && $params[1] !== '' ? (int) $params[1] : null,
        );
        $this->factories['distinct'] = static fn (array $params): RuleInterface => new Distinct(
            isset($params[0]) && $params[0] !== '' ? (string) $params[0] : null,
        );

        $this->factories['required_if'] = fn (array $params): RuleInterface => new RequiredIf(
            (string) ($params[0] ?? throw new InvalidArgumentException('required_if requires field.')),
            $this->castValue((string) ($params[1] ?? throw new InvalidArgumentException('required_if requires value.'))),
        );
        $this->factories['required_with'] = static fn (array $params): RuleInterface => $params === []
            ? throw new InvalidArgumentException('required_with requires fields.')
            : new RequiredWith(array_map('strval', $params));
        $this->factories['required_without'] = static fn (array $params): RuleInterface => $params === []
            ? throw new InvalidArgumentException('required_without requires fields.')
            : new RequiredWithout(array_map('strval', $params));
        $this->factories['prohibited_if'] = fn (array $params): RuleInterface => new ProhibitedIf(
            (string) ($params[0] ?? throw new InvalidArgumentException('prohibited_if requires field.')),
            $this->castValue((string) ($params[1] ?? throw new InvalidArgumentException('prohibited_if requires value.'))),
        );
        $this->factories['exclude_if'] = static fn (array $params): RuleInterface => count($params) === 3 && is_string($params[0]) && $params[2] instanceof RuleInterface
            ? new ExcludeIf($params[0], $params[1], $params[2])
            : throw new InvalidArgumentException('exclude_if requires a field, expected value and wrapped rule.');
        $this->factories['when'] = fn (array $params): RuleInterface => $this->createWhenRule($params);

        if ($this->passwordValidator !== null) {
            $this->factories['password'] = fn (array $params): RuleInterface => $params === []
                ? new Password($this->passwordValidator)
                : throw new InvalidArgumentException('password does not accept parameters; configure the password validator service.');
        }

        $this->factories['uploaded_file'] = static fn (): RuleInterface => new UploadedFile();
        $this->factories['file_size'] = static fn (array $params): RuleInterface => new FileSize(
            max: FileSize::parseSize((string) ($params[0] ?? throw new InvalidArgumentException('file_size requires max size.'))),
            min: isset($params[1]) && $params[1] !== '' ? FileSize::parseSize((string) $params[1]) : 0,
        );

        if ($this->detector !== null) {
            $this->factories['mime_type'] = fn (array $params): RuleInterface => $params === []
                ? throw new InvalidArgumentException('mime_type requires at least one type.')
                : new MimeType($this->detector, array_map('strval', $params));
        }

        $this->factories['file'] = function (array $params): RuleInterface {
            $rules = [new UploadedFile()];
            if (isset($params[0]) && $params[0] !== '' && $params[0] !== '0') {
                $rules[] = new FileSize(max: FileSize::parseSize((string) $params[0]));
            }

            $mimeTypes = array_slice($params, 1);
            if ($mimeTypes !== []) {
                if ($this->detector === null) {
                    throw new InvalidArgumentException('The file rule requires a MIME detector when MIME types are configured.');
                }

                $rules[] = new MimeType($this->detector, $mimeTypes);
            }

            return count($rules) === 1 ? $rules[0] : new Sequential(...$rules);
        };

        if ($this->database !== null) {
            $this->factories['exists'] = fn (array $params): RuleInterface => new Exists(
                $this->database,
                (string) ($params[0] ?? throw new InvalidArgumentException('exists requires table.')),
                (string) ($params[1] ?? 'id'),
            );
            $this->factories['unique'] = fn (array $params): RuleInterface => new Unique(
                $this->database,
                (string) ($params[0] ?? throw new InvalidArgumentException('unique requires table.')),
                (string) ($params[1] ?? 'id'),
            );
        }
    }

    /** Retain exact decimal bounds when native representation would change their value. */
    private function numericBound(string $value): int|float|string
    {
        if (!NumericComparator::isNumeric($value)) {
            throw new InvalidArgumentException('Invalid numeric bound.');
        }
        $parsed = NumberParser::tryParse($value);
        return $parsed !== null && NumericComparator::compare($parsed, $value) === 0
            ? $parsed
            : $value;
    }

    private function toNumber(string $value): int|float
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException(sprintf('Invalid numeric bound: "%s".', $value));
        }

        return $value + 0;
    }

    private function castValue(string $value): mixed
    {
        $lower = strtolower($value);

        return match (true) {
            $lower === 'true' => true,
            $lower === 'false' => false,
            $lower === 'null' => null,
            is_numeric($value) => $this->toNumber($value),
            default => $value,
        };
    }

    /** @param list<RuleInterface|string> $params */
    private function createWhenRule(array $params): When
    {
        $condition = (string) ($params[0] ?? throw new InvalidArgumentException('when requires condition (field:value).'));
        $then = (string) ($params[1] ?? throw new InvalidArgumentException('when requires then rules.'));
        $else = isset($params[2]) && $params[2] !== '' ? (string) $params[2] : null;

        return new When(
            $condition,
            $this->createRule($then),
            $else === null ? null : $this->createRule($else),
        );
    }
}
