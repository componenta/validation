<?php
declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Validation\ConfigKey;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Provider\CompositeValidationProvider;
use Componenta\Validation\Provider\MappedValidationProvider;
use Componenta\Validation\Provider\MapValidationProvider;
use Componenta\Validation\Provider\ValidatableProvider;
use Componenta\Validation\Rule\RuleFactoryInterface;

/** @phpstan-import-type Entry from MapValidationProvider */
final readonly class ValidationProviderFactory
{
    /** @var array<array-key, mixed>|null */
    private ?array $map;

    /** @param array<string, Entry>|null $map Compiled declarations captured at construction. */
    public function __construct(?array $map = null)
    {
        $this->map = $map === null ? null : ValidationData::snapshotArray($map);
    }

    public function __invoke(ContainerValue $container): CompositeValidationProvider
    {
        $validators = $container->service(ValidatorFactoryInterface::class);
        $rules = $container->service(RuleFactoryInterface::class);
        $mapped = new MappedValidationProvider($container->container);
        foreach ($container->config->array(ConfigKey::VALIDATORS_MAP, []) as $entry => $validator) {
            if (!is_string($entry) || trim($entry) === '' || !is_string($validator) || trim($validator) === '') {
                throw new \InvalidArgumentException(ConfigKey::VALIDATORS_MAP . ' must map non-empty entry names to non-empty validator service IDs.');
            }
            $mapped->register($entry, $validator);
        }
        $providers = [
            new ValidatableProvider($validators),
            $mapped,
        ];
        if ($this->map !== null) {
            $providers[] = new MapValidationProvider($this->map, $validators, $rules);
        }
        $providers[] = new AttributeValidationProvider($validators, $rules);
        return new CompositeValidationProvider(...$providers);
    }
}
