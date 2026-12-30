<?php

namespace App\Rules;

use Closure;
use Dom\HTMLDocument;
use Illuminate\Contracts\Validation\ValidationRule;

/** Extra meta tags, one per line: "name = content", or a tag pasted from another service. */
final class MetaTags implements ValidationRule
{
    /** These have their own controls, or change how the page works. */
    private const array RESERVED = [
        'title', 'description', 'robots', 'viewport', 'color-scheme', 'referrer', 'csrf-token',
        'og:title', 'og:description', 'og:url', 'og:type', 'og:site_name', 'twitter:card',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return; // The string rule reports this.
        }
        $names = [];
        foreach (self::lines($value) as $line) {
            [$name, $content] = self::read($line);
            $key = strtolower($name);
            $problem = match (true) {
                ! preg_match('/^[a-z][a-z0-9:._-]{0,99}$/iD', $name) || $content === '' => 'Write each meta tag on its own line, such as author = Example Name. Check “'.mb_substr($line, 0, 60).'”.',
                in_array($key, self::RESERVED, true) || str_starts_with($key, 'og:image') => "The site already sets “{$name}”. Remove that line.",
                mb_strlen($content) > 1000 => "Shorten “{$name}” to 1,000 characters.",
                isset($names[$key]) => "Use “{$name}” only once.",
                default => null,
            };
            if ($problem) {
                $fail($problem);

                return;
            }
            $names[$key] = true;
        }
        if (count($names) > 20) {
            $fail('Use up to 20 extra meta tags.');
        }
    }

    /** @return list<array{name: string, content: string}> */
    public static function parse(?string $text): array
    {
        return array_map(fn (string $line) => array_combine(['name', 'content'], self::read($line)), self::lines((string) $text));
    }

    /** @param list<array{name: string, content: string}> $tags */
    public static function text(array $tags): string
    {
        return implode("\n", array_map(fn (array $tag) => $tag['name'].' = '.$tag['content'], $tags));
    }

    /** Open Graph and similar vocabularies use "property". Everything else uses "name". */
    public static function attribute(string $name): string
    {
        return str_contains($name, ':') && ! str_starts_with(strtolower($name), 'twitter:') ? 'property' : 'name';
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $text) ?: []), fn (string $line) => $line !== ''));
    }

    /** @return array{string, string} */
    private static function read(string $line): array
    {
        if (stripos($line, '<meta') === 0) {
            $tag = HTMLDocument::createFromString('<!doctype html>'.$line, LIBXML_NOERROR, 'UTF-8')->querySelector('meta');

            return [trim($tag?->getAttribute('name') ?? $tag?->getAttribute('property') ?? ''), trim($tag?->getAttribute('content') ?? '')];
        }

        return array_map(trim(...), array_pad(explode('=', $line, 2), 2, ''));
    }
}
