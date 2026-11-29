<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\ContextInterface;
use Componenta\Validation\Internal\ValuePresence;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/**
 * RequiredWithout rule: field is required if any of the specified fields are missing/empty.
 *
 * Useful for "at least one of" scenarios.
 *
 * Example:
 *   new RequiredWithout('email') // required if email is not filled
 *   new RequiredWithout(['email', 'phone']) // required if any of them is missing
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RequiredWithout implements RuleInterface
{
    public const string REQUIRED_WITHOUT_MESSAGE_ID = 'validation.required_without';

    /** @var array<int, string> */
    private readonly array $fields;

    public string $name {
        get => 'required_without';
    }

    /**
     * @param string|array<int, string> $fields Fields to check
     */
    public function __construct(string|array $fields)
    {
        $this->fields = is_array($fields) ? $fields : [$fields];
    }

    /**
     * Quick check: if any other field is missing, value must not be empty.
     *
     * @param mixed $value Value to check
     * @param bool $otherMissing Whether any of the other fields is missing
     */
    public function __invoke(mixed $value, bool $otherMissing = false): bool
    {
        if (!$otherMissing) {
            return true;
        }

        return ValuePresence::isFilled($value);
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {

        // Check if any of the specified fields are missing
        $anyMissing = false;
        $missingFields = [];

        foreach ($this->fields as $field) {
            if (!ValuePresence::isFilled(FieldResolver::fromContext($context, $field)->value)) {
                $anyMissing = true;
                $missingFields[] = $field;
            }
        }

        // If all are present, this field is not required
        if (!$anyMissing) {
            return true;
        }

        // Check if current field is filled
        $isEmpty = !ValuePresence::isFilled($value);

        if ($isEmpty) {
            $collector = new ErrorMessageCollector();
            $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');
            $collector->add($path, new ErrorMessage($context, self::REQUIRED_WITHOUT_MESSAGE_ID, [
                'fields' => implode(', ', $missingFields),
            ]));
            return $collector;
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::REQUIRED_WITHOUT_MESSAGE_ID => 'This field is required when :fields is not present.',
        ];
    }
}
