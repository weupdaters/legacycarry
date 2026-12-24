<?php

namespace App\Helpers;

class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'blockquote',
        'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'a', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span',
    ];

    /**
     * Sanitize CMS HTML against stored XSS (strips scripts, styles, iframes, event handlers, javascript: URIs).
     */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $stripped = strip_tags($html, '<' . implode('><', self::ALLOWED_TAGS) . '>');

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="utf-8" ?><div id="__sanitizer_root">' . $stripped . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__sanitizer_root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//*') as $node) {
            if (!($node instanceof \DOMElement)) {
                continue;
            }
            $attrs = [];
            foreach ($node->attributes as $attr) {
                $attrs[] = $attr->nodeName;
            }
            foreach ($attrs as $attrName) {
                $lower = strtolower($attrName);
                $val = trim($node->getAttribute($attrName));
                if (str_starts_with($lower, 'on') || $lower === 'style') {
                    $node->removeAttribute($attrName);
                    continue;
                }
                if ($node->tagName === 'a' && $lower === 'href') {
                    if (!preg_match('~^(https?://|mailto:|/|#)~i', $val)) {
                        $node->removeAttribute('href');
                    }
                    continue;
                }
                if (!in_array($lower, ['href', 'target', 'rel', 'class'], true)) {
                    $node->removeAttribute($attrName);
                }
            }
            if ($node->tagName === 'a') {
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }
}
