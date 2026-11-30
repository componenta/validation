<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Exception\ValidationException;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\ValidationEnforcer;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ValidationEnforcerContractTest extends TestCase
{
    public function testSuccessConsumesInputAndCallsValidatorOnceWithExactOptions(): void
    {
        $options = new ValidationOptions(stopOnFirstFailure: true);
        $data = (static function (): iterable { yield 'name' => 'Ada'; })();
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with(self::identicalTo($data), self::identicalTo($options))->willReturn(true);
        (new ValidationEnforcer($validator))->enforce($data, $options);
    }

    public function testFailureThrowsWithTheExactResultWithoutRevalidating(): void
    {
        $result = (new Validator(['name' => new Required()]))->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with([], null)->willReturn($result);
        try {
            (new ValidationEnforcer($validator))->enforce([]);
            self::fail('Rejection was not enforced.');
        } catch (ValidationException $exception) {
            self::assertSame($result, $exception->errors);
        }
    }

    public function testInfrastructureFailureIsNotWrapped(): void
    {
        $failure = new RuntimeException('provider unavailable');
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->willThrowException($failure);
        try {
            (new ValidationEnforcer($validator))->enforce([]);
            self::fail('Provider failure swallowed.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
    }
}
