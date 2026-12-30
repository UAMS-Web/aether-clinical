<?php

declare(strict_types=1);

use Statamic\Entries\Collection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Tests\Support\StacheIsolatedTestCase;

/**
 * Host-bound: a redirect rule stored for one condition's old address wins over the address this
 * add-on computes, through the host's installed `aether-redirects`, and removing the rule brings
 * the computed one back (UAMS-Web/aether-clinical#441). The add-on's own suite only stands in for
 * the redirects add-on.
 *
 * @command  php artisan test --compact vendor/uams-web/aether-clinical/tests/Feature/HostRetiredClinicalRedirectTest.php
 */
uses(StacheIsolatedTestCase::class);

/**
 * Store redirect rows on the default site's list.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function hostRetiredRules(array $rows): void
{
    $set = GlobalSet::findByHandle('redirects') ?? GlobalSet::make('redirects')->title('Redirects');
    $set->sites(['default' => null, 'health' => null])->save();

    foreach (['default' => $rows, 'health' => []] as $site => $siteRows) {
        $variables = $set->in($site) ?? $set->makeLocalization($site);
        $variables->data(['redirects' => $siteRows]);
        $variables->save();
    }
}

it('answers a condition with the stored rule, and computes it again once the rule is gone', function (): void {
    foreach (['pages' => '/{slug}', 'clinical_expertise' => '/expertise/{slug}', 'clinical_conditions' => null] as $handle => $route) {
        /** @var Collection $collection */
        $collection = CollectionFacade::make($handle);
        $collection->sites(['health']);

        if ($route !== null) {
            $collection->routes($route);
        }

        $collection->save();
    }

    foreach ([['pages', 'expertise'], ['clinical_conditions', 'angina']] as [$handle, $id]) {
        Entry::make()->collection($handle)->locale('health')->id($id)->slug($id)->data(['title' => $id])->saveQuietly();
    }

    CollectionFacade::findByHandle('clinical_expertise')->mount('expertise')->save();
    $url = rtrim((string) Site::get('health')->absoluteUrl(), '/').'/condition/angina';

    hostRetiredRules([[
        'id' => 'one-condition',
        'type' => 'redirect',
        'enabled' => true,
        'status' => 'approved',
        'source' => '/condition/angina',
        'use_regex' => false,
        'target_type' => 'url',
        'target_url' => '/elsewhere',
        'response' => '302',
        'order' => 30,
    ]]);

    $this->get($url)->assertStatus(302)->assertRedirectContains('/elsewhere');

    hostRetiredRules([]);

    $this->get($url)->assertStatus(301)->assertRedirectContains('/expertise?');
});
