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
        $rules = $container->has(RuleFactoryInterface::class)
            ? $container->get(RuleFactoryInterface::class)
            : new RuleFactory();
        if (!$rules instanceof RuleFactoryInterface) {
            throw new \InvalidArgumentException(sprintf(
                '%s service must implement %s.', RuleFactoryInterface::class, RuleFactoryInterface::class,
            ));
        }

        $walker = $container->has(WalkerInterface::class)
            ? $container->get(WalkerInterface::class)
            : new Walker();
        if (!$walker instanceof WalkerInterface) {
            throw new \InvalidArgumentException(sprintf(
                '%s service must implement %s.', WalkerInterface::class, WalkerInterface::class,
            ));
        }

        return new ValidatorFactory($container, $rules, $walker);
    }
}
