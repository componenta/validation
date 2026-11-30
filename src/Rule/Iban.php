<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use LogicException;
use Iban\Validation\Swift\Registry;
use Iban\Validation\Validator as IbanValidator;

/** Electronic-format IBAN checked against the installed SWIFT registry and modulo-97 checksum. No account existence check. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Iban implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.iban';
    public string $name { get => 'iban'; }
    private readonly IbanValidator $validator;

    public function __construct()
    {
        if (!class_exists(IbanValidator::class)) {
            throw new LogicException('The iban rule requires jschaedl/iban-validation.');
        }
        $this->validator = new IbanValidator(swiftRegistry: new Registry());
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        // Reject malformed input before the dependency can normalize it.
        if (!is_string($value) || strlen($value) > 34
            || preg_match('/\A[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}\z/', $value) !== 1
        ) {
            return false;
        }
        // Equivalent remainders must not admit noncanonical check digits.
        $digits = (int) substr($value, 2, 2);
        return $digits >= 2 && $digits <= 98 && $this->validator->validate($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a valid electronic-format IBAN.'];
    }
}
