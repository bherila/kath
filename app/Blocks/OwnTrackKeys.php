<?php

namespace App\Blocks;

use App\Models\Upload;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** The map script reads this attribute to know which track to fetch. */
final class OwnTrackKeys implements AttributeSanitizerInterface
{
    /** @return list<string> */
    public function getSupportedElements(): array
    {
        return ['div'];
    }

    /** @return list<string> */
    public function getSupportedAttributes(): array
    {
        return ['data-track'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return preg_match('/^'.Upload::KEY_PATTERN.'$/D', $value) === 1 ? $value : null;
    }
}
