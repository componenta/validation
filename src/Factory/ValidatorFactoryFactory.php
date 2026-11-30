<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use Psr\Container\ContainerInterface;

class ValidatorFactoryFactory
{
    public function __invoke(ContainerInterface $container): ValidatorFactory
    {
        return new ValidatorFactory(
            $container,
            $container->has(RuleFactoryInterface::class) ? $container->get(RuleFactoryInterface::class) : new RuleFactory(),
            $container->has(WalkerInterface::class) ? $container->get(WalkerInterface::class) : new Walker(),
        );
    }
}
