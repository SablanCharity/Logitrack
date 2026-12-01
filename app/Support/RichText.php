<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

class RichText
{
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u'];

    private const DROP_CONTENT_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template'];

    public static function sanitize(mixed $html): string
    {
        if (! is_string($html) || trim($html) === '') {
            return '';
        }

        $previousErrorMode = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<?xml encoding="UTF-8"><!doctype html><html><body><div id="rich-text-root">'.$html.'</div></body></html>',
            LIBXML_NONET | LIBXML_HTML_NODEFDTD,
        );

        $root = (new DOMXPath($document))->query('//*[@id="rich-text-root"]')->item(0);

        if ($root === null) {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);

            return '';
        }

        foreach (iterator_to_array($root->childNodes) as $child) {
            self::sanitizeNode($child);
        }

        $safeHtml = '';

        foreach ($root->childNodes as $child) {
            $safeHtml .= $document->saveHTML($child);
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        return $safeHtml;
    }

    public static function plainText(mixed $content): string
    {
        if (! is_string($content) || trim($content) === '') {
            return '';
        }

        if (preg_match('/<\/?[a-z][^>]*>/i', $content) !== 1) {
            return trim(preg_replace('/\s+/u', ' ', html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? $content);
        }

        $html = self::sanitize($content);
        $html = preg_replace('/<\/(?:p|li)>|<br\s*\/?\s*>/i', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public static function editorHtml(mixed $content): string
    {
        if (! is_string($content) || trim($content) === '') {
            return '';
        }

        if (preg_match('/<\/?(?:p|br|strong|b|em|i|u)(?:\s|\/?>)/i', $content) === 1) {
            return self::sanitize($content);
        }

        $lines = preg_split('/\r\n|\r|\n/u', $content) ?: [$content];
        $escapedLines = array_map(
            fn (string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $lines,
        );

        return '<p>'.implode('<br>', $escapedLines).'</p>';
    }

    public static function inline(mixed $html): string
    {
        return preg_replace('/<\/?p\s*>/i', '', self::sanitize($html)) ?? '';
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        if (! $node instanceof DOMElement) {
            if ($node->nodeType !== XML_TEXT_NODE) {
                $node->parentNode?->removeChild($node);
            }

            return;
        }

        $tag = strtolower($node->tagName);

        if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
            $node->parentNode?->removeChild($node);

            return;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            self::sanitizeNode($child);
        }

        if (in_array($tag, self::ALLOWED_TAGS, true)) {
            while ($node->attributes->length > 0) {
                $node->removeAttributeNode($node->attributes->item(0));
            }

            return;
        }

        $parent = $node->parentNode;

        if ($parent === null) {
            return;
        }

        while ($node->firstChild !== null) {
            $parent->insertBefore($node->firstChild, $node);
        }

        $parent->removeChild($node);
    }
}
