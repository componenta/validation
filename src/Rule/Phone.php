<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Stdlib\PhoneValidationError;
use Componenta\Stdlib\PhoneValidator;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/** Validates raw phone input through componenta/phone. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Phone implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.phone.not_string';
    public const string INVALID_PHONE_MESSAGE_ID = 'validation.phone.invalid';
    public const string INVALID_REGION_MESSAGE_ID = 'validation.phone.invalid_region';

    public string $name {
        get => 'phone';
    }

    /** @param string|null $region ISO 3166-1 alpha-2 region code. */
    public function __construct(private readonly ?string $region = null) {}

    public function __invoke(mixed $value): bool
    {
        return is_string($value) && PhoneValidator::validate($value, $this->region) === null;
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        if (!is_string($value)) {
            return $this->failure($context, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
        }

        $failure = PhoneValidator::validate($value, $this->region);
        if ($failure === null) {
            return true;
        }

        return match ($failure->reason) {
            PhoneValidationError::InvalidRegion => $this->failure($context, self::INVALID_REGION_MESSAGE_ID, [
                'region' => $this->region,
                'actual_region' => $failure->actualRegion,
            ]),
            PhoneValidationError::InvalidNumber => $this->failure($context, self::INVALID_PHONE_MESSAGE_ID, [
                'region' => $this->region ?? 'international',
                ...($failure->parseError === null ? [] : ['error' => $failure->parseError]),
            ]),
        };
    }

    /** @param array<string, mixed> $placeholders */
    private function failure(ContextInterface $context, string $messageId, array $placeholders): ErrorMessageCollectorInterface
    {
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, $this->name);
        $collector = new ErrorMessageCollector();
        $collector->add($path, new ErrorMessage($context, $messageId, $placeholders));

        return $collector;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Phone number must be a string, :type given.',
            self::INVALID_PHONE_MESSAGE_ID => 'Phone number is not valid for :region format.',
            self::INVALID_REGION_MESSAGE_ID => 'Phone number must be from :region region, but :actual_region was detected.',
        ];
    }
}
