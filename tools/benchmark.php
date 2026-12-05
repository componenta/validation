<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// A comparison uses one dependency installation and fresh PHP processes.
// Restrict the alternative source tree to this package's namespace; never
// fall back to current source if a class is missing in the baseline.
$sourceRoot = realpath($argv[1] ?? dirname(__DIR__));
if ($sourceRoot === false || !is_dir($sourceRoot . '/src')) {
    throw new InvalidArgumentException('Expected a Validation source checkout.');
}
spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    $prefix = 'Componenta\\Validation\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $path = $sourceRoot . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (!is_file($path)) {
        throw new RuntimeException('Benchmark source is missing ' . $class);
    }
    require $path;
}, prepend: true);

$actual = (new ReflectionClass(\Componenta\Validation\Validator::class))->getFileName();
$expected = rtrim($sourceRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Validator.php';
if ($actual !== $expected) {
    throw new RuntimeException('Benchmark loaded Validation from an unexpected source tree.');
}

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\History;
use Componenta\Validation\Internal\RulePathMatcher;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\IsInt;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Walker;

function measure(string $name, int $size, Closure $operation): void
{
    // Setup is outside the measured operation. Warm-up and all samples verify
    // the expected result; timing an unexpectedly skipped validation is invalid.
    $operation();
    $samples = [];
    $peak = 0;
    for ($i = 0; $i < 7; ++$i) {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $baseline = memory_get_usage();
        $start = hrtime(true);
        $operation();
        $samples[] = (hrtime(true) - $start) / 1_000_000;
        $peak = max($peak, memory_get_peak_usage() - $baseline);
    }
    sort($samples);
    printf("%-24s %6d %10.3f ms %10.1f KiB\n", $name, $size, $samples[3], $peak / 1024);
}

function requireSuccess(mixed $value): void
{
    if ($value !== true) {
        throw new RuntimeException('Benchmark workload did not validate successfully.');
    }
}

printf("PHP %s; median of 7 samples; peak extra allocated memory\n", PHP_VERSION);
// Separate construction cost from reuse and from actual validation work.
$factory = new RuleFactory();
foreach ([100, 1000, 10000] as $size) {
    measure('factory construction', $size, static function () use ($size): void {
        for ($i = 0; $i < $size; ++$i) {
            $factory = new RuleFactory();
            if (!$factory->has('required') || $factory->has('password')) {
                throw new RuntimeException('Unexpected default registration.');
            }
        }
    });
    measure('named rule creation', $size, static function () use ($size, $factory): void {
        for ($i = 0; $i < $size; ++$i) {
            $rule = $factory->createNamed('length', [2, 4]);
            requireSuccess($rule('abc'));
            if ($rule('a')) {
                throw new RuntimeException('Named rule did not enforce its lower bound.');
            }
        }
    });
    $length = $factory->createNamed('length', [2, 4]);
    measure('length predicate reuse', $size, static function () use ($length, $size): void {
        for ($i = 0; $i < $size; ++$i) {
            requireSuccess($length('é中'));
            if ($length('é') || $length('abcdef')) {
                throw new RuntimeException('Length predicate lost a bound.');
            }
        }
    });
    measure('nested declaration', $size, static function () use ($size, $factory): void {
        for ($i = 0; $i < $size; ++$i) {
            $rule = $factory->createRule('allof(required,oneof(regex("~^ok$~D"),length(3,5)))');
            requireSuccess($rule('ok'));
            requireSuccess($rule('valid'));
            if ($rule('') || $rule('x')) {
                throw new RuntimeException('Nested declaration lost a constraint.');
            }
        }
    });
    $definitions = [];
    for ($i = 0; $i < $size; ++$i) {
        $definitions['field_' . $i] = 'required|int(true)';
    }
    measure('schema construction', $size, static function () use ($definitions, $factory, $size): void {
        $rules = $factory->createRules($definitions);
        if (count($rules) !== $size || !$rules->get('field_0')(1) || $rules->get('field_0')('1')) {
            throw new RuntimeException('Schema compilation changed its rules.');
        }
    });
}

foreach ([100, 1000, 10000] as $size) {
    $data = [];
    $rules = [];
    $required = new Required();
    for ($i = 0; $i < $size; ++$i) {
        $key = 'field_' . $i;
        $data[$key] = $i;
        $rules[$key] = $required;
    }
    $flat = new Validator($rules);
    measure('flat exact', $size, static fn () => requireSuccess($flat->validate($data)));

    $items = [];
    for ($i = 0; $i < $size; ++$i) {
        $items[] = ['sku' => $i, 'email' => 'a@example.com'];
    }
    $nested = new Validator(['items.*.sku' => new IsInt(true), 'items.*.email' => new Email()]);
    measure('nested wildcard', $size, static fn () => requireSuccess($nested->validate(['items' => $items])));

    // Many independently configured nested fields must not scan every
    // rule again for every parent container.
    $branches = [];
    $branchRules = [];
    for ($i = 0; $i < $size; ++$i) {
        $key = 'branch_' . $i;
        $branches[$key] = ['value' => $i];
        $branchRules[$key . '.value'] = $required;
    }
    $branchValidator = new Validator($branchRules);
    $strictOptions = new ValidationOptions(skipUnknownFields: false);
    $incomplete = $branches;
    $incomplete['branch_0'] = [];
    $result = $branchValidator->validate($incomplete, $strictOptions);
    if (!$result instanceof Violations || array_keys($result->groupByPath()) !== ['branch_0.value']) {
        throw new RuntimeException('Exact branch benchmark did not enforce the rule.');
    }
    measure('many exact branches', $size, static fn () => requireSuccess($branchValidator->validate($branches, $strictOptions)));

    $observer = new class implements RuleInterface {
        public string $name { get => 'history_observer'; }
        public function validate(FieldValue $field, RuleContext $context): true|Violations
        {
            if ($field->value > 0 && $context->history->lastField !== 'field_' . ($field->value - 1)) {
                throw new RuntimeException('History was not preserved.');
            }
            return true;
        }
    };
    $historyValidator = new Validator(array_fill_keys(array_keys($data), $observer));
    measure('history last field', $size, static fn () => requireSuccess($historyValidator->validate($data)));

    // Every rule resolves the same collection. A defensive deep copy per
    // lookup would turn this linear workload into a quadratic one.
    $values = range(0, $size - 1);
    $relatedData = $data + ['shared' => $values];
    $related = new Validator(array_fill_keys(array_keys($data), (new RuleFactory())->createNamed('required_with', ['shared'])));
    $missing = $relatedData;
    unset($missing['field_0']);
    if ($related->validate($missing) === true) {
        throw new RuntimeException('Related-field benchmark did not enforce the rule.');
    }
    measure('related shared array', $size, static fn () => requireSuccess($related->validate($relatedData)));

    $distinct = new Distinct();
    measure('distinct integers', $size, static fn () => requireSuccess($distinct($values)));

    $errors = new Validator(['value' => new AllOf(...array_fill(0, $size, $required))]);
    measure('same-path failures', $size, static function () use ($errors, $size): void {
        $result = $errors->validate([]);
        if (!$result instanceof Violations || count($result) !== $size) {
            throw new RuntimeException('Incorrect failure count.');
        }
    });
}


// A separate matcher workload measures the cost of a large schema without
// conflating it with missing-target expansion or rule evaluation.
// Concrete paths are prepared outside timing, as Walker already owns them.
$wildcardRules = [];
$required = new Required();
for ($i = 0; $i < 1000; ++$i) {
    $wildcardRules['rows.*.f' . $i] = $required;
}
$collection = new Rules($wildcardRules);
foreach ([1000, 10000] as $size) {
    $paths = [];
    for ($i = 0; $i < $size; ++$i) {
        $paths[] = FieldPath::fromSegments(['rows', $i, 'f' . ($i % 1000)]);
    }
    measure('many wildcard matches', $size, static function () use ($collection, $paths, $required): void {
        $matcher = new RulePathMatcher($collection);
        foreach ($paths as $path) {
            if ($matcher->resolveWildcard($path) !== $required) {
                throw new RuntimeException('Incorrect wildcard match.');
            }
        }
        if ($matcher->resolveWildcard(FieldPath::fromString('other.0.f0')) !== null) {
            throw new RuntimeException('Unrelated path matched a wildcard.');
        }
    });
}


// Compare traversal alone for terminal wildcards, present and absent literals.
$walker = new Walker();
foreach ([1000, 10000] as $size) {
    $rows = ['rows' => array_fill(0, $size, ['a' => 1, 'b' => 2])];
    foreach ([
        'terminal wildcard walk' => ['rows.*.*' => $required],
        'present literal walk' => ['rows.*.a' => $required, 'rows.*.b' => $required],
        'missing literal walk' => ['rows.*.a' => $required, 'rows.*.missing' => $required],
    ] as $label => $definitions) {
        $rules = new Rules($definitions);
        measure($label, $size, static function () use ($walker, $rows, $rules, $size): void {
            $count = 0;
            foreach ($walker->walk($rows, $rules, new ValidationBudget()) as $target) {
                $count += (int) ($target->rule !== null);
            }
            if ($count !== 2 * $size) {
                throw new RuntimeException('Incorrect traversal target count.');
            }
        });
    }
}

// Shared-prefix traversal of a wide, fully populated schema.
$wideFields = [];
$wideDefinitions = [];
for ($i = 0; $i < 50; ++$i) {
    $wideFields['f' . $i] = 1;
    $wideDefinitions['rows.*.f' . $i] = $required;
}
$wideRows = ['rows' => array_fill(0, 1000, $wideFields)];
$wideRules = new Rules($wideDefinitions);
$wideLimits = new \Componenta\Validation\ValidationLimits(maxTargets: 200000);
measure('wide wildcard walk', 1000, static function () use ($walker, $wideRows, $wideRules, $wideLimits): void {
    $count = 0;
    foreach ($walker->walk($wideRows, $wideRules, new ValidationBudget($wideLimits)) as $target) {
        if ($target->rule !== null) {
            if (!$target->present) {
                throw new RuntimeException('Unexpected missing wide wildcard target.');
            }
            ++$count;
        }
    }
    if ($count !== 50000) {
        throw new RuntimeException('Wide traversal lost targets.');
    }
});

// Keep rejected membership diagnostics alive to expose repeated large labels.
$membershipValues = array_map(static fn (int $i): string => str_pad((string) $i, 128, 'x'), range(1, 500));
$membershipLabel = implode(', ', $membershipValues);
$membershipInput = ['rows' => array_fill(0, 400, 'not allowed')];
$membershipValidator = new Validator(['rows.*' => new \Componenta\Validation\Rule\In($membershipValues)]);
measure('membership diagnostics', 400, static function () use ($membershipValidator, $membershipInput, $membershipLabel): void {
    $result = $membershipValidator->validate($membershipInput);
    if (!$result instanceof Violations || count($result) !== 400) {
        throw new RuntimeException('Unexpected membership rejection count.');
    }
    foreach ($result as $violation) {
        if ($violation->parameters !== ['values' => $membershipLabel]) {
            throw new RuntimeException('Membership diagnostic lost configured values.');
        }
    }
});

// Large strict membership lists: successful and unsuccessful native predicates.
$largeMembership = array_map(static fn (int $i): string => 'candidate-' . $i, range(1, 10000));
$largeMembershipRule = new \Componenta\Validation\Rule\In($largeMembership);
measure('strict membership lookup', 10000, static function () use ($largeMembershipRule): void {
    for ($i = 1; $i <= 10000; ++$i) {
        if (!$largeMembershipRule('candidate-' . $i) || $largeMembershipRule('missing-' . $i)) {
            throw new RuntimeException('Strict membership result changed.');
        }
    }
});

// A cached float label must not rescan all numeric candidates on every failure.
$floatMembership = array_map(static fn (int $i): float => $i / 7.0, range(1, 1000));
$floatMembershipLabel = implode(', ', array_map(static fn (float $value): string => (string) $value, $floatMembership));
$floatMembershipInput = ['rows' => array_fill(0, 400, 'not allowed')];
$floatMembershipValidator = new Validator(['rows.*' => new \Componenta\Validation\Rule\In($floatMembership)]);
measure('float membership errors', 400, static function () use ($floatMembershipValidator, $floatMembershipInput, $floatMembershipLabel): void {
    $result = $floatMembershipValidator->validate($floatMembershipInput);
    if (!$result instanceof Violations || count($result) !== 400) {
        throw new RuntimeException('Unexpected float membership rejection count.');
    }
    foreach ($result as $violation) {
        if ($violation->parameters !== ['values' => $floatMembershipLabel]) {
            throw new RuntimeException('Float membership diagnostic changed.');
        }
    }
});
