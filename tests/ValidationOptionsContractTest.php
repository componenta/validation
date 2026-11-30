<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ValidationOptionsContractTest extends TestCase
{
    public function testDefaultSettingsAndExplicitNullMetadata(): void
    {
        $options = new ValidationOptions(attributes: ['value' => null, 'zero' => 0, 'false' => false]);
        self::assertFalse($options->stopOnFirstFailure);
        self::assertTrue($options->skipUnknownFields);
        self::assertSame(['value' => null, 'zero' => 0, 'false' => false], $options->attributes);
        self::assertArrayHasKey('value', $options->attributes);
        self::assertArrayNotHasKey('absent', $options->attributes);
    }

    public function testAttributesAreDetachedAndReadonly(): void
    {
        $name = 'Ada';
        $options = new ValidationOptions(stopOnFirstFailure: true, skipUnknownFields: false, attributes: ['name' => &$name]);
        $name = 'Grace';
        self::assertTrue($options->stopOnFirstFailure);
        self::assertFalse($options->skipUnknownFields);
        self::assertSame(['name' => 'Ada'], $options->attributes);
        $this->expectException(\Error::class);
        $options->attributes['name'] = 'changed';
    }

    public function testNumericAttributeNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ValidationOptions(attributes: [1 => 'invalid']);
    }
}
