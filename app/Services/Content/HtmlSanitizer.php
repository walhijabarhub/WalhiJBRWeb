<?php

namespace App\Services\Content;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Str;

/**
 * Single source of truth for the HTMLPurifier policy applied to rich-text content.
 * Used when content is saved (so stored HTML is already safe) and when it is rendered.
 */
class HtmlSanitizer
{
    private static ?HTMLPurifier $purifier = null;

    public static function purify(string $html): string
    {
        return self::purifier()->purify($html);
    }

    /**
     * Sanitize a body for storage.
     *
     * The original is kept when purifying would only entity-encode it (plain text such as
     * "target <50%", "key: value" lines or JSON), so render-time formatting keeps working
     * and text is never double-encoded. Anything the purifier actually strips or rewrites
     * is stored in its purified form.
     */
    public static function forStorage(?string $body): ?string
    {
        if ($body === null || $body === '' || ! str_contains($body, '<')) {
            return $body;
        }

        $purified = self::purify($body);

        return html_entity_decode($purified, ENT_QUOTES | ENT_HTML5, 'UTF-8') === $body ? $body : $purified;
    }

    /**
     * Single-line plain text of a body. A "<" that does not start a tag ("target <50%")
     * is kept, whereas strip_tags() alone would drop everything after it. The result is
     * decoded text, not HTML: always escape it on output.
     */
    public static function plainText(?string $body): string
    {
        $html = preg_replace('#<(?![a-z/!?])#i', '&lt;', $body ?? '');
        $html = preg_replace('#<(?:br|/p|/li|/h[1-6]|/div|/blockquote|/figcaption|/td|/th)\b#i', ' $0', $html);

        return Str::squish(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier !== null) {
            return self::$purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.DefinitionID', 'walhi-html5-content');
        $config->set('HTML.DefinitionRev', 4);
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.TargetBlank', true);
        $config->set('URI.AllowedSchemes', [
            'http' => true,
            'https' => true,
            'mailto' => true,
            'tel' => true,
        ]);
        // Allow `style`/`class` on text-level block elements so Quill's alignment
        // (text-align: justify/center/right) survives purification. Inline CSS values
        // are still validated by HTMLPurifier's default (safe) CSS policy, which also
        // preserves existing image sizing/float styles — so this change is non-breaking.
        $config->set('HTML.Allowed', 'p[style|class],br,strong,b,em,i,u,ul,ol,li[style|class],h2[style|class],h3[style|class],h4[style|class],h5[style|class],blockquote[style|class],a[href|title|target],img[src|alt|width|height|style|class],table,thead,tbody,tr,th,td,figure,figcaption,hr,span[style|class],div[style|class]');

        if ($def = $config->maybeGetRawHTMLDefinition()) {
            $def->addElement('figure', 'Block', 'Flow', 'Common');
            $def->addElement('figcaption', 'Inline', 'Flow', 'Common');
        }

        return self::$purifier = new HTMLPurifier($config);
    }
}
