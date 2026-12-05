<?php
declare(strict_types=1);

namespace VazinCMS;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/** Convert saved WordPress markup to editable text-only VazinCMS blocks. */
final class WordPressBlockMapper
{
    private const MAX_TEXT = 1_000_000;
    private const IGNORED = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'noscript', 'template'];
    private const CONTAINERS = ['article', 'aside', 'div', 'figure', 'footer', 'header', 'main', 'section', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    /** @return array{body:string, document:array} */
    public static function convert(string $html): array
    {
        $blocks = [];
        $body = null;
        if ($html !== '' && class_exists(DOMDocument::class)) {
            $document = new DOMDocument();
            $parsed = $document->loadHTML(
                '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT
            );
            $body = $parsed ? $document->getElementsByTagName('body')->item(0) : null;
        }
        if ($body instanceof DOMElement) {
            self::collect($body, $blocks);
        } else {
            // Some supported self-hosted PHP builds have SimpleXML but no DOM.
            $text = mb_substr(trim(strip_tags($html)), 0, self::MAX_TEXT, 'UTF-8');
            $blocks = BlockEditor::legacy($text)['blocks'];
        }

        $text = [];
        foreach ($blocks as $block) {
            $data = $block['data'];
            $value = match ($block['type']) {
                'list' => implode("\n", $data['items']),
                'quote' => trim($data['text'] . "\n" . $data['cite']),
                'code' => $data['code'],
                default => $data['text'] ?? '',
            };
            if ($value !== '') {
                $text[] = $value;
            }
        }

        return [
            'body' => mb_substr(implode("\n\n", $text), 0, self::MAX_TEXT, 'UTF-8'),
            'document' => ['schema' => BlockEditor::SCHEMA, 'blocks' => $blocks],
        ];
    }

    private static function collect(DOMNode $parent, array &$blocks): void
    {
        $text = '';
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                if ($child instanceof DOMText) {
                    $text .= $child->nodeValue;
                }
                continue;
            }
            $tag = $child->tagName;
            if (in_array($tag, self::IGNORED, true)) {
                continue;
            }
            $block = self::elementBlock($child);
            $container = in_array($tag, self::CONTAINERS, true);
            if (!$container && $block === null) {
                $text .= self::text($child);
                continue;
            }
            self::paragraphs($text, $blocks);
            $text = '';
            if ($block !== null) {
                $blocks[] = $block;
            } else {
                self::collect($child, $blocks);
            }
        }
        self::paragraphs($text, $blocks);
    }

    private static function paragraphs(string $text, array &$blocks): void
    {
        foreach (BlockEditor::legacy($text)['blocks'] as $paragraph) {
            $blocks[] = $paragraph;
        }
    }

    private static function elementBlock(DOMElement $element): ?array
    {
        $tag = $element->tagName;
        if (preg_match('/^h[1-6]$/D', $tag) === 1) {
            return self::textBlock('heading', trim(self::text($element)), ['level' => max(2, (int) $tag[1])]);
        }

        return match ($tag) {
            'p', 'figcaption', 'caption' => self::textBlock('paragraph', trim(self::text($element))),
            'ul', 'ol' => self::listBlock($element),
            'blockquote' => self::textBlock('quote', trim(self::text($element, true)), [
                'cite' => trim(self::text($element->getElementsByTagName('cite')->item(0))),
            ]),
            'pre' => self::textBlock('code', self::text($element)),
            'hr' => ['type' => 'divider', 'data' => []],
            default => null,
        };
    }

    private static function textBlock(string $type, string $text, array $metadata = []): ?array
    {
        return trim($text) === '' ? null : [
            'type' => $type,
            'data' => [($type === 'code' ? 'code' : 'text') => $text] + $metadata,
        ];
    }

    private static function listBlock(DOMElement $element): ?array
    {
        $items = [];
        foreach ($element->childNodes as $item) {
            if ($item instanceof DOMElement && $item->tagName === 'li') {
                $text = trim(preg_replace('/\s+/u', ' ', self::text($item)) ?? '');
                if ($text !== '') {
                    $items[] = $text;
                }
            }
        }
        return $items === [] ? null : [
            'type' => 'list',
            'data' => ['ordered' => $element->tagName === 'ol', 'items' => $items],
        ];
    }

    private static function text(?DOMNode $node, bool $omitCitations = false): string
    {
        if ($node instanceof DOMText) {
            return $node->nodeValue;
        }
        if (!$node instanceof DOMElement || in_array($node->tagName, self::IGNORED, true)
            || ($omitCitations && $node->tagName === 'cite')) {
            return '';
        }
        if ($node->tagName === 'br') {
            return "\n";
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $fragment = self::text($child, $omitCitations);
            if ($fragment !== '' && $child instanceof DOMElement
                && in_array($child->tagName, ['p', 'li', 'ul', 'ol'], true)) {
                $text .= "\n" . $fragment . "\n";
            } else {
                $text .= $fragment;
            }
        }
        return $text;
    }
}
