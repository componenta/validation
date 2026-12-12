<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Clock\Clock;
use Componenta\Config\ContainerValue;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use Psr\Clock\ClockInterface;

class ValidatorFactoryFactory
{
    public function __invoke(ContainerValue $container): ValidatorFactory
    {
        return new ValidatorFactory(
            $container->container,
            $container->findService(RuleFactoryInterface::class) ?? new RuleFactory(),
            $container->findService(WalkerInterface::class) ?? new Walker(),
            $container->findService(ClockInterface::class) ?? new Clock(),
            $container->findService(ValidationLimits::class) ?? new ValidationLimits(),
        );
    }
}
