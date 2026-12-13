<?php

namespace App\Services\Site;

use DOMDocument;
use DOMElement;
use Illuminate\Validation\ValidationException;

/**
 * Cleans an SVG illustration (AI drafts, Sprint 8B) down to a safe list of drawing elements and
 * attributes: no scripts, event handlers, links, external images, styles or foreign content.
 */
class Svg
{
    private const ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'title', 'desc', 'text', 'tspan'];

    private const ATTRS = ['viewbox', 'width', 'height', 'xmlns', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'fill', 'stroke',
        'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'opacity', 'fill-opacity', 'stroke-opacity', 'transform', 'id', 'offset',
        'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'font-size', 'font-weight', 'text-anchor', 'role', 'aria-hidden', 'aria-label', 'preserveaspectratio', 'fill-rule'];

    public static function clean(string $svg): string
    {
        if (strlen($svg) > 60000) {
            throw ValidationException::withMessages(['illustration' => 'The illustration is too large (60 KB at most).']);
        }
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $svg)) {
            throw ValidationException::withMessages(['illustration' => 'That is not a valid SVG illustration.']);
        }
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if (! $ok || ! $doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') {
            throw ValidationException::withMessages(['illustration' => 'That is not a valid SVG illustration.']);
        }
        self::walk($doc->documentElement);
        $doc->documentElement->setAttribute('xmlns', 'http://www.w3.org/2000/svg');

        return (string) $doc->saveXML($doc->documentElement);
    }

    private static function walk(DOMElement $el): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            $value = (string) $attr->nodeValue;
            $url = preg_match('/url\(\s*([^)]*)\)/i', $value, $m) ? trim($m[1], " '\"") : null;
            if (! in_array($name, self::ATTRS, true) || ($url !== null && ! str_starts_with($url, '#')) || preg_match('/javascript:|expression\(/i', $value)) {
                $el->removeAttribute($attr->nodeName);
            }
        }
        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (! in_array(strtolower($child->localName), self::ELEMENTS, true)) {
                    $el->removeChild($child);

                    continue;
                }
                self::walk($child);
            } elseif ($child->nodeType !== XML_TEXT_NODE) {
                $el->removeChild($child); // comments, processing instructions, CDATA
            }
        }
    }
}
