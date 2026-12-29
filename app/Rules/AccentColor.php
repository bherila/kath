<?php

namespace App\Rules;

use App\Models\SiteSettings;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class AccentColor implements ValidationRule
{
    public function __construct(private bool $dark) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $theme = $this->dark ? 'dark' : 'light';
        $suggestion = $this->dark ? SiteSettings::DARK : SiteSettings::LIGHT;
        if (! is_string($value) || ! preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
            $fail("Enter a six-digit {$theme} accent color such as {$suggestion}.");

            return;
        }

        // The muted surface is closest to the accent in each theme. Passing here
        // also covers normal text links, cards and the button foreground.
        $background = self::luminance($this->dark ? '#222c28' : '#eef1ee');
        $accent = self::luminance($value);
        if ((max($accent, $background) + 0.05) / (min($accent, $background) + 0.05) < 4.5) {
            $fail("Choose a {$theme} accent with at least 4.5 to 1 contrast. Try {$suggestion}.");
        }
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $channel): float {
            $c = hexdec($channel) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
