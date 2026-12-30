<?php

namespace App\Models;

use App\Collections\TripRecords;
use App\Layouts\LayoutLibrary;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;
use LogicException;

/** Domain resolution and provisioning are installation operations. Content always belongs to one site. */
final class Site extends Model
{
    protected $fillable = ['editors', 'enabled', 'language'];

    protected $hidden = ['editors'];

    protected function casts(): array
    {
        return ['editors' => 'array', 'enabled' => 'boolean'];
    }

    public static function normalize(string $host): string
    {
        if (str_ends_with($host, '.')) {
            $host = substr($host, 0, -1);
        }
        if (preg_match('/[^\x00-\x7f]/', $host)) {
            $host = function_exists('idn_to_ascii') ? idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_USE_STD3_RULES) : false;
        }
        if (! $host || str_ends_with($host, '.') || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new InvalidArgumentException('Invalid site hostname.');
        }

        return strtolower($host);
    }

    /** Only a verified primary belonging to the same site can accept traffic. */
    public static function available(): Builder
    {
        return self::query()->where('enabled', true)->whereExists(fn ($domains) => $domains
            ->selectRaw('1')->from('site_domains')->whereColumn('site_id', 'sites.id')
            ->whereColumn('host', 'sites.primary_host')->whereNotNull('verified_at'));
    }

    public static function resolve(string $host): ?self
    {
        return self::available()->join('site_domains as d', 'd.site_id', '=', 'sites.id')
            ->where('d.host', self::normalize($host))->whereNotNull('d.verified_at')->first(['sites.*']);
    }

    public static function current(): self
    {
        return request()->attributes->get(self::class) ?? throw new LogicException('A verified site context is required.');
    }

    public static function currentId(): int
    {
        return (int) self::current()->getKey();
    }

    public static function storagePath(string $relative): string
    {
        return 'sites/'.self::currentId().'/'.$relative;
    }

    public static function urlRoot(): string
    {
        return self::current()->origin();
    }

    public function origin(): string
    {
        $url = config('app.url');
        if (app()->environment(['local', 'testing']) && parse_url($url, PHP_URL_HOST) === $this->primary_host) {
            return rtrim($url, '/');
        }

        return 'https://'.$this->primary_host;
    }

    public function allows(string $subject): bool
    {
        // Only the original site can inherit the installation's existing editor list.
        $editors = $this->editors ?? ($this->id === 1 ? config('site.editors') : []);

        return $subject !== '' && in_array($subject, $editors, true);
    }

    /** Enter a verified context explicitly for a job. Restore it even if the task fails. */
    public function run(Closure $task): mixed
    {
        $site = self::available()->findOrFail($this->getKey());
        $attributes = request()->attributes;
        $previous = $attributes->get(self::class);
        $attributes->set(self::class, $site);
        URL::useOrigin($site->origin());
        URL::forceScheme(parse_url($site->origin(), PHP_URL_SCHEME));
        try {
            return $task($site);
        } finally {
            $attributes->remove(SiteSettings::class.':'.$site->id);
            if ($previous) {
                $attributes->set(self::class, $previous);
            } else {
                $attributes->remove(self::class);
            }
            URL::useOrigin($previous?->origin());
            URL::forceScheme($previous ? parse_url($previous->origin(), PHP_URL_SCHEME) : null);
        }
    }

    /** Operator-only. Verify control and provision TLS for all hosts before calling. */
    public static function provision(string $host, array $editors, array $aliases = []): self
    {
        $host = self::normalize($host);

        return DB::transaction(function () use ($host, $editors, $aliases): self {
            $site = new self(['editors' => array_values($editors)]);
            $site->primary_host = $host;
            $site->save();
            foreach ([$host, ...$aliases] as $name) {
                DB::table('site_domains')->insert(['site_id' => $site->id, 'host' => self::normalize($name), 'verified_at' => now()]);
            }
            DB::table('site_menus')->insert(['id' => $site->id, 'site_id' => $site->id]);
            DB::table('site_settings')->insert(['site_id' => $site->id, 'settings' => json_encode(['name' => $host, 'tagline' => '', 'categories' => []], JSON_THROW_ON_ERROR)]);

            TripRecords::install($site->id);
            LayoutLibrary::install($site->id);

            return $site;
        });
    }
}
