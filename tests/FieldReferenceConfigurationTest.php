<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Confirmed;
use Componenta\Validation\Rule\Equals;
use Componenta\Validation\Rule\ExcludeIf;
use Componenta\Validation\Rule\NotEquals;
use Componenta\Validation\Rule\ProhibitedIf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RequiredIf;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldReferenceConfigurationTest extends TestCase
{
    #[DataProvider('invalidReferences')]
    public function testInvalidDirectReferencesFailDuringConfiguration(string $rule, string $reference): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::rule($rule, $reference);
    }

    public static function invalidReferences(): iterable
    {
        foreach (['equals', 'not_equals', 'confirmed', 'required_if', 'prohibited_if', 'exclude_if'] as $rule) {
            foreach (['', 'items.*suffix.name', 'broken\\q'] as $reference) {
                yield [$rule, $reference];
            }
        }
    }

    public function testDirectAndNamedEqualityResolveEscapedWildcardPaths(): void
    {
        $reference = 'items.*.literal\\.key';
        foreach ([self::rule('equals', $reference), (new RuleFactory())->createNamed('equals', [$reference])] as $rule) {
            $validator = new Validator(['items.*.match' => $rule]);
            self::assertTrue($validator->validate(['items' => [
                ['literal.key' => 7, 'match' => 7],
                ['literal.key' => '7', 'match' => '7'],
            ]]));
            $result = $validator->validate(['items' => [['literal.key' => 7, 'match' => '7']]]);
            self::assertInstanceOf(\Componenta\Validation\Error\ErrorMessageCollectorInterface::class, $result);
            self::assertSame(['items.0.match'], array_keys($result->toArray()));
        }
    }

    private static function rule(string $rule, string $reference): RuleInterface
    {
        return match ($rule) {
            'equals' => new Equals($reference),
            'not_equals' => new NotEquals($reference),
            'confirmed' => new Confirmed($reference),
            'required_if' => new RequiredIf($reference, true),
            'prohibited_if' => new ProhibitedIf($reference, true),
            'exclude_if' => new ExcludeIf($reference, true, new Required()),
        };
    }
}
