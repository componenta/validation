<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Clock\Clock;
use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

final readonly class ValidatorFactory implements ValidatorFactoryInterface
{
    public function __construct(
        private ContainerValue $container,
        private RuleFactoryInterface $ruleFactory = new RuleFactory(),
        private WalkerInterface $walker = new Walker(),
        private ClockInterface $clock = new Clock(),
        private ValidationLimits $limits = new ValidationLimits(),
    ) {}

    public function create(string $cls): ValidatorInterface
    {
        try {
            return $this->container->service($cls, ValidatorInterface::class);
        } catch (InvalidContainerValueException $exception) {
            throw new InvalidArgumentException(
                sprintf('Validator service "%s" must implement %s.', $cls, ValidatorInterface::class),
                previous: $exception,
            );
        }
    }

    public function createFrom(array $rules): Validator
    {
        return new Validator($this->ruleFactory->createRules($rules), $this->walker, $this->clock, $this->limits);
    }
}
