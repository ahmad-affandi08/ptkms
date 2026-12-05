<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Pembersih HTML dari editor teks kaya sebelum disimpan (dan untuk data lama): hanya tag format biasa, hanya tautan aman,
 * tanpa skrip, gaya, atribut `on*`, atau `javascript:`. Daftar putih, bukan daftar hitam: yang tidak dikenal dibuang.
 */
final class Html
{
    /** Tag yang boleh (keluaran Tiptap StarterKit, ditambah sub/sup yang sudah dipakai konten lama). */
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'sub', 'sup', 'a'];

    /** Tag yang dibuang beserta isinya. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'noscript', 'template', 'link', 'meta', 'base'];

    private const SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('root');
        if (! $root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $node instanceof DOMElement) {
                $parent->removeChild($node); // komentar, instruksi pemrosesan, dan sebagainya

                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROP, true)) {
                $parent->removeChild($node);

                continue;
            }

            self::walk($node);

            if (! in_array($tag, self::ALLOWED, true)) {
                // Tag tak dikenal: isinya dipertahankan, pembungkusnya dilepas.
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            $href = $tag === 'a' ? $node->getAttribute('href') : '';
            $newTab = $tag === 'a' && strtolower($node->getAttribute('target')) === '_blank';
            foreach (iterator_to_array($node->attributes) as $attr) {
                $node->removeAttributeNode($attr);
            }

            if ($tag === 'a') {
                $safe = self::safeUrl($href);
                if ($safe === null) {
                    // Tautan tidak aman atau kosong: teksnya dipertahankan tanpa tautan.
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);

                    continue;
                }
                $node->setAttribute('href', $safe);
                $node->setAttribute('rel', 'noopener noreferrer nofollow');
                $newTab && $node->setAttribute('target', '_blank');
            }
        }
    }

    /** URL yang boleh: http, https, mailto, tel, atau relatif (`/jalur`, `#bagian`, `?q`). Selain itu null. */
    private static function safeUrl(string $url): ?string
    {
        // Peramban mengabaikan spasi dan kontrol di dalam skema ("java\tscript:"), jadi periksa versi yang sudah dibersihkan.
        $probe = (string) preg_replace('/[\x00-\x20\x7F]+/', '', html_entity_decode($url, ENT_QUOTES | ENT_HTML5));
        if ($probe === '') {
            return null;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $m)) {
            return in_array(strtolower($m[1]), self::SAFE_SCHEMES, true) ? trim($url) : null;
        }

        return str_starts_with($probe, '//') ? null : trim($url);
    }
}
