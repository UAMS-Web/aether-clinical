<?php

declare(strict_types=1);

use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ClinicalExpertiseComputedFieldsService;
use UAMSWeb\Aether\Clinical\ClinicalExpertise\ExpertiseHealthTalkEpisodesResolver;
use UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseCollectionComputedsRegistrar;

uses(MockeryPHPUnitIntegration::class);

/**
 * Pad Pest's mutant-child timeout once per process under ``--mutate``.
 */
beforeEach(function (): void {
    padMutateChildTimeout();
});

/**
 * @covers \UAMSWeb\Aether\Clinical\Computeds\Registration\ClinicalExpertiseCollectionComputedsRegistrar
 *
 * @command vendor/bin/pest tests/Integration/Services/ComputedFields/Registration/ClinicalExpertiseCollectionComputedsRegistrarTest.php
 */
it('registers the four AoE computeds on clinical_expertise, each delegating to its service method', function (): void {
    $entry = Mockery::mock(Entry::class);
    $cta = ['heading' => 'Book a visit'];
    $nav = [['title' => 'Overview', 'url' => '/x']];

    $service = Mockery::mock(ClinicalExpertiseComputedFieldsService::class);
    $service->shouldReceive('isWithinExpertiseSubsite')->once()->with($entry)->andReturnTrue();
    $service->shouldReceive('resolveSectionNav')->once()->with($entry)->andReturn($nav);
    $service->shouldReceive('resolveEffectiveCta')->once()->with($entry)->andReturn($cta);

    $captured = [];
    Collection::shouldReceive('computed')->andReturnUsing(
        function (mixed $collection, string $handle, callable $callback) use (&$captured): void {
            $captured[$handle] = [$collection, $callback];
        }
    );

    // An area with no id has no episodes, so the real resolver answers without a query
    $entry->shouldReceive('id')->once()->andReturnNull();
    new ClinicalExpertiseCollectionComputedsRegistrar($service, new ExpertiseHealthTalkEpisodesResolver)->register();

    expect(array_keys($captured))->toBe(['is_within_aoe', 'aoe_section_nav', 'aoe_effective_cta', 'health_talk_episodes'])
        ->and(array_column($captured, 0))->toBe(array_fill(0, 4, 'clinical_expertise'))
        ->and(($captured['is_within_aoe'][1])($entry, null))->toBeTrue()
        ->and(($captured['aoe_section_nav'][1])($entry, null))->toBe($nav)
        ->and(($captured['aoe_effective_cta'][1])($entry, null))->toBe($cta)
        ->and(($captured['health_talk_episodes'][1])($entry, null))->toBe([]);
});
