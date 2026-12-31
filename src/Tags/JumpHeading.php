<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;

/**
 * Lists a section under "On this page" whose heading a shared partial prints
 * (UAMS-Web/aether-clinical#489), as `{{ jump_heading label="About" }} ... {{ /jump_heading }}`.
 * It marks the first `<h2>` of what it wraps with `data-jump-link`, which the host's `jump_links`
 * tag reads. A section that rendered nothing has no heading and is not listed.
 */
final class JumpHeading extends Tags
{
    /**
     * The wrapped section, with its first heading marked.
     */
    public function index(): string
    {
        $content = (string) $this->parse();
        $given = $this->params->get('label');
        $label = htmlspecialchars(\is_string($given) ? $given : '', ENT_QUOTES);

        return (string) preg_replace_callback(
            '/<h2\b/i',
            fn (array $match): string => $match[0].' data-jump-link="'.$label.'"',
            $content,
            1
        );
    }
}
