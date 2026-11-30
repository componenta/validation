<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use LogicException;
use Symfony\Component\Intl\Countries;

/** An uppercase country code from the installed ICU alpha-2 dataset. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Country implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.country';
    public string $name { get => 'country'; }
    /** @var array<string, true> */
    private readonly array $codes;

    public function __construct()
    {
        if (!class_exists(Countries::class)) {
            throw new LogicException('The country rule requires symfony/intl.');
        }
        $this->codes = array_fill_keys(Countries::getCountryCodes(), true);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && strlen($value) === 2 && isset($this->codes[$value]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a recognized country code.'];
    }
}
