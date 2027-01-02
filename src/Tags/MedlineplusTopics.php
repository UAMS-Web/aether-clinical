<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Statamic\Tags\Tags;
use Stringable;
use UAMSWeb\Aether\Clinical\MedlinePlus\MedlinePlusTopics as Topics;

/**
 * Loops the MedlinePlus topics of a condition or treatment, as
 * `{{ medlineplus_topics :type="medline_code_type" :code="medline_code_id" }}` (UAMS-Web/aether-clinical#648).
 */
final class MedlineplusTopics extends Tags
{
    /**
     * @return list<array{title: string, summary: string, url: string}>
     */
    public function index(): array
    {
        return app(Topics::class)->for($this->text('type'), $this->text('code'));
    }

    private function text(string $name): string
    {
        $value = $this->params->get($name);

        return \is_string($value) || $value instanceof Stringable ? (string) $value : '';
    }
}
