<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\MedlinePlus;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Rebuilds another service's HTML from an allowlist. Nothing of the input is copied as markup: an
 * allowed element is written again with no attribute but a link's address, and all text is escaped.
 */
final class SummaryHtml
{
    private const array ALLOWED = ['a', 'b', 'br', 'em', 'h3', 'h4', 'i', 'li', 'ol', 'p', 'strong', 'sub', 'sup', 'ul'];

    /** Elements whose contents are not text to show. */
    private const array DROPPED = ['iframe', 'noscript', 'object', 'script', 'style', 'svg', 'template'];

    public function clean(string $html): string
    {
        $body = HTMLDocument::createFromString('<body>'.$html, LIBXML_NOERROR, 'UTF-8')->body;

        return $body === null ? '' : trim($this->children($body));
    }

    private function children(Node $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $out .= htmlspecialchars($child->data, ENT_NOQUOTES);
            } elseif ($child instanceof Element) {
                $out .= $this->element($child);
            }
        }

        return $out;
    }

    private function element(Element $element): string
    {
        $name = strtolower($element->localName);

        if (\in_array($name, self::DROPPED, true)) {
            return '';
        }

        if (! \in_array($name, self::ALLOWED, true)) {
            return $this->children($element);
        }

        if ($name === 'br') {
            return '<br>';
        }

        $href = $name === 'a' ? (string) $element->getAttribute('href') : '';
        $attribute = preg_match('~\Ahttps?://~i', $href) === 1 ? ' href="'.htmlspecialchars($href).'"' : '';

        return "<{$name}{$attribute}>".$this->children($element)."</{$name}>";
    }
}
