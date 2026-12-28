<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Sections;

use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseSectionResolver;

/**
 * The kinds of entry whose sections have pages of their own.
 *
 * The route's `{section}` constraint comes from this list, so the route and the strategies
 * cannot drift apart (UAMS-Web/uams-statamic#160).
 */
final readonly class SectionStrategies
{
    /**
     * The strategies, in the order an address is offered to them.
     *
     * @var list<SectionStrategy>
     */
    private array $strategies;

    /**
     * @param  ClinicalExpertiseSectionResolver  $clinicalExpertise  The sections of an area of expertise.
     */
    public function __construct(ClinicalExpertiseSectionResolver $clinicalExpertise)
    {
        $this->strategies = [$clinicalExpertise];
    }

    /**
     * The strategies, in the order an address is offered to them.
     *
     * @return list<SectionStrategy>
     */
    public function all(): array
    {
        return $this->strategies;
    }

    /**
     * The regular expression the route holds `{section}` to: every strategy's tokens.
     */
    public function routeConstraint(): string
    {
        return implode('|', array_merge(...array_map(
            static fn (SectionStrategy $strategy): array => $strategy::tokens(),
            $this->strategies,
        )));
    }
}
