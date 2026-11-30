<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Clock\Clock;
use Componenta\Validation\ValidationLimits;
use Psr\Clock\ClockInterface;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use Psr\Container\ContainerInterface;

final readonly class ValidatorFactory implements ValidatorFactoryInterface
{
    public function __construct(
        private ContainerInterface $container,
        private RuleFactoryInterface $ruleFactory = new RuleFactory(),
        private WalkerInterface $walker = new Walker(),
        private ClockInterface $clock = new Clock(),
        private ValidationLimits $limits = new ValidationLimits(),
    ) {}

    public function create(string $cls): ValidatorInterface
    {
        $validator = $this->container->get($cls);
        if (!$validator instanceof ValidatorInterface) {
            throw new \InvalidArgumentException(sprintf('Validator service "%s" must implement %s.', $cls, ValidatorInterface::class));
        }
        return $validator;
    }

    public function createFrom(array $rules): Validator
    {
        return new Validator($this->ruleFactory->createRules($rules), $this->walker, $this->clock, $this->limits);
    }
}
