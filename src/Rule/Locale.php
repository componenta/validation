<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use LogicException;
use Symfony\Component\Intl\Locales;

/** An installed ICU locale ID with canonical casing and underscore or hyphen separators. Not an arbitrary BCP 47 tag. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Locale implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.locale';
    public string $name { get => 'locale'; }
    /** @var array<string, true> */
    private readonly array $codes;

    public function __construct()
    {
        if (!class_exists(Locales::class)) {
            throw new LogicException('The locale rule requires symfony/intl.');
        }
        $this->codes = array_fill_keys(Locales::getLocales(), true);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && !(str_contains($value, '-') && str_contains($value, '_'))
            && isset($this->codes[str_replace('-', '_', $value)]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a recognized locale.'];
    }
}
