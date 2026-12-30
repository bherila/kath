<?php

namespace App\Blocks;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The editor turns blocks into HTML in the browser and sends it here. Only the tags
 * our blocks use are kept, so a tampered request can't add scripts to a public page.
 */
final class BlockHtml
{
    private const TAGS = [
        'div', 'section', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'strong', 'em', 'code',
        'pre', 'blockquote', 'ul', 'li', 'dl', 'dt', 'dd', 'figure', 'figcaption', 'span',
    ];

    public static function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('a', ['href', 'title', 'data-page'])
            ->allowElement('ol', ['start'])
            ->allowElement('img', ['src', 'srcset', 'sizes', 'width', 'height', 'alt', 'loading', 'decoding'])
            ->allowRelativeMedias()
            ->withAttributeSanitizer(new OwnPhotoUrls)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->withMaxInputLength(-1); // SaveDraftRequest limits the length.
        foreach (self::TAGS as $tag) {
            $config = $config->allowElement($tag, ['class']);
        }

        $config = $config->allowAttribute('data-trip-list', ['div']);
        $config = $config->allowAttribute('data-collection-list', ['div']);
        $config = $config->allowAttribute('data-shared-part', ['div']);
        $config = $config->allowAttribute('data-track', ['div'])->withAttributeSanitizer(new OwnTrackKeys);

        return (new HtmlSanitizer($config))->sanitize($html);
    }
}
