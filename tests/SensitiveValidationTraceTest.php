<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Count;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use Countable;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SensitiveParameter;
use SensitiveParameterValue;
use UnexpectedValueException;

final class SensitiveValidationTraceTest extends TestCase
{
    public function testBuiltinStandalonePredicatesMarkRawInputAsSensitive(): void
    {
        $files = glob(dirname(__DIR__) . '/src/Rule/*.php');
        self::assertIsArray($files);

        $checked = 0;
        foreach ($files as $file) {
            $name = 'Componenta\\Validation\\Rule\\' . basename($file, '.php');
            $class = new ReflectionClass($name);
            if (!$class->implementsInterface(RuleInterface::class) || !$class->hasMethod('__invoke')) {
                continue;
            }

            $parameters = $class->getMethod('__invoke')->getParameters();
            self::assertNotEmpty($parameters, $name);
            foreach ($parameters as $parameter) {
                self::assertCount(1, $parameter->getAttributes(SensitiveParameter::class), $name . '::$' . $parameter->getName());
            }
            ++$checked;
        }

        // Do not let a broken namespace or discovery pattern make this test vacuous.
        self::assertGreaterThan(50, $checked);
    }

    public function testRuntimeFramesRedactInputEvenWhenPhpIncludesTraceArguments(): void
    {
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $value = new class implements Countable {
                public string $privateValue = 'private-input-sentinel';
                public function count(): int { return -1; }
            };
            $validator = new Validator(['items' => new Count(max: 10)]);
            try {
                $validator->validate(['items' => $value]);
                self::fail('Invalid cardinality was accepted.');
            } catch (UnexpectedValueException $failure) {
                self::assertSame('Countable returned a negative count.', $failure->getMessage());

                $expected = [
                    Count::class . '::readCount' => [0],
                    Count::class . '::validate' => [0, 1],
                    RuleContext::class . '::evaluate' => [1],
                    Validator::class . '::validate' => [0],
                ];
                foreach ($failure->getTrace() as $frame) {
                    $name = ($frame['class'] ?? '') . '::' . $frame['function'];
                    if (!array_key_exists($name, $expected)) {
                        continue;
                    }
                    foreach ($expected[$name] as $index) {
                        self::assertInstanceOf(SensitiveParameterValue::class, $frame['args'][$index], $name);
                    }
                    unset($expected[$name]);
                }
                self::assertSame([], $expected);
            }
        } finally {
            if ($previous !== false) {
                ini_set('zend.exception_ignore_args', $previous);
            }
        }
    }
}
