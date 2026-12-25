<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Canonical;

use UAMSWeb\Aether\Seo\Canonical\CanonicalResolver;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

/**
 * Gives a syndicated clinical resource its external source as the canonical URL.
 */
final class SyndicatedSourceResolver implements CanonicalResolver
{
    /**
     * The `syndication_url` of a resource whose `syndication_query` is on.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context.
     * @return string|null The source URL, or null to let the next source decide.
     */
    public function resolve(array $context): ?string
    {
        // Only a resource marked as syndicated has an external source
        if (! CanonicalUrl::value($context, 'syndication_query')) {
            return null;
        }

        // A blank or non-string URL leaves the decision to the next source
        $url = CanonicalUrl::value($context, 'syndication_url');

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
    }
}
