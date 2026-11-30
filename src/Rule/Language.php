<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use LogicException;
use Symfony\Component\Intl\Languages;

/** A lowercase language code from the installed ICU ISO 639-1/639-2 datasets. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Language implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.language';
    public string $name { get => 'language'; }
    /** @var array<string, true> */
    private readonly array $codes;

    public function __construct()
    {
        if (!class_exists(Languages::class)) {
            throw new LogicException('The language rule requires symfony/intl.');
        }
        $this->codes = array_fill_keys([...Languages::getLanguageCodes(), ...Languages::getAlpha3Codes()], true);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && (strlen($value) === 2 || strlen($value) === 3)
            && isset($this->codes[$value]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a recognized language code.'];
    }
}
