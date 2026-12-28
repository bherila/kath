<?php

namespace App\Blocks;

use App\Models\Upload;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** Lets a post show only photos uploaded to this site. */
final class OwnPhotoUrls implements AttributeSanitizerInterface
{
    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['img'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['src', 'srcset'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $url = '/media/'.Upload::KEY_PATTERN.'/\d{1,4}\.webp';
        $pattern = $attribute === 'src' ? $url : "{$url} \d{1,4}w(, {$url} \d{1,4}w)*";

        return preg_match("#^{$pattern}$#D", $value) === 1 ? $value : null;
    }
}
