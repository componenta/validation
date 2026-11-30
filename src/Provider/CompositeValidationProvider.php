<?php

declare(strict_types=1);

namespace Componenta\Validation\Provider;

use Componenta\Validation\ValidatorInterface;

/**
 * Composite validation provider delegating to multiple providers.
 *
 * Implements Chain of Responsibility pattern.
 * Tries each registered provider sequentially until one returns a validator.
 * Allows dynamic addition and prioritization of providers.
 */
final class CompositeValidationProvider implements ValidationProviderInterface
{
    /** @var list<ValidationProviderInterface> */
    private array $providers;

    /**
     * @param ValidationProviderInterface ...$providers Initial providers in priority order
     */
    public function __construct(ValidationProviderInterface ...$providers)
    {
        foreach ($providers as $provider) {
            $this->assertNoCycle($provider);
        }
        $this->providers = array_values($providers);
    }

    public function provide(string $entryId): ?ValidatorInterface
    {
        foreach ($this->providers as $provider) {
            $validator = $provider->provide($entryId);

            if ($validator !== null) {
                return $validator;
            }
        }

        return null;
    }

    /**
     * Add provider to end of chain.
     *
     * @param ValidationProviderInterface $provider Provider to add
     */
    public function add(ValidationProviderInterface $provider): void
    {
        $this->assertNoCycle($provider);
        $this->providers[] = $provider;
    }

    /**
     * Add provider to beginning of chain with highest priority.
     *
     * @param ValidationProviderInterface $provider Provider to prepend
     */
    public function prepend(ValidationProviderInterface $provider): void
    {
        $this->assertNoCycle($provider);
        array_unshift($this->providers, $provider);
    }

    /** Reject cycles among composite providers without restricting shared acyclic subchains. */
    private function assertNoCycle(ValidationProviderInterface $provider): void
    {
        if (!$provider instanceof self) {
            return;
        }

        $pending = [$provider];
        $seen = [];
        while ($pending !== []) {
            $current = array_pop($pending);
            if ($current === $this) {
                throw new \InvalidArgumentException('Composite validation providers cannot contain cycles.');
            }
            $id = spl_object_id($current);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($current->providers as $child) {
                if ($child instanceof self) {
                    $pending[] = $child;
                }
            }
        }
    }
}
