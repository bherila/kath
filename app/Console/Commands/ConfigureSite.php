<?php

namespace App\Console\Commands;

use App\Models\Site;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Operators verify DNS, TLS and callback registration before attesting domain ownership. */
final class ConfigureSite extends Command
{
    protected $signature = 'sites:configure
        {host : Primary hostname, without scheme or path}
        {--site= : Immutable site ID to update. Omit only to provision a new site}
        {--alias=* : Add a public hostname, preserving existing aliases}
        {--editor=* : Replace the editor list with these identity subjects}
        {--clear-editors : Remove all editor access for this site}
        {--enable : Serve this site}
        {--disable : Stop serving this site}
        {--verified : Confirm all new or changed domains, TLS and sign-in callbacks are provisioned}
        {--apply : Commit these changes. Otherwise display a preview}';

    protected $description = 'Preview or apply a single site configuration without changing its content';

    public function handle(): int
    {
        try {
            return DB::transaction(fn () => $this->applyOptions());
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }

    private function applyOptions(): int
    {
        $host = Site::normalize($this->argument('host'));
        $aliases = array_unique(array_map(Site::normalize(...), $this->option('alias')));
        $id = $this->option('site');
        $site = $id === null ? null : Site::lockForUpdate()->find($id);
        if ($id !== null && (! $site || (string) $id !== (string) $site->id)) {
            throw new InvalidArgumentException('Specify an existing numeric site ID.');
        }
        if (in_array($host, $aliases, true) || ($this->option('enable') && $this->option('disable'))) {
            throw new InvalidArgumentException('Conflicting host or enabled options.');
        }
        $editors = array_values(array_unique(array_map('trim', $this->option('editor'))));
        if (in_array('', $editors, true) || ($this->option('clear-editors') && $editors)) {
            throw new InvalidArgumentException('Specify editor IDs or --clear-editors.');
        }
        $domains = [$host, ...$aliases];
        $claims = DB::table('site_domains')->whereIn('host', $domains)->lockForUpdate()->get()->keyBy('host');
        if ($claims->contains(fn ($row) => (int) $row->site_id !== $site?->id)) {
            throw new InvalidArgumentException('A domain is already reserved. Choose another or specify its existing site.');
        }

        $enable = ! $this->option('disable') && ($this->option('enable') || ($site?->enabled ?? true));
        $requiresVerification = $site?->primary_host !== $host || $claims->count() !== count($domains)
            || $claims->contains(fn ($row) => ! $row->verified_at) || ($enable && ! $site?->enabled);
        $this->line(($site ? "Update site {$site->id}" : 'Create site')." at {$host}. ".($enable ? 'Enabled.' : 'Disabled.'));
        $this->line('Additional aliases: '.(implode(', ', $aliases) ?: 'none').'. Existing hosts stay reserved.');
        $changeEditors = ! $site || $editors || $this->option('clear-editors');
        $this->line($changeEditors ? 'Replacement editor count: '.count($editors) : 'Keep current editors.');
        if (! $this->option('apply')) {
            $this->info('Preview only. Check DNS, TLS and callbacks before using --verified --apply.');

            return self::SUCCESS;
        }
        if ($requiresVerification && ! $this->option('verified')) {
            throw new InvalidArgumentException('New or changed domains and re-enabling a site require --verified.');
        }

        if (! $site) {
            $site = Site::provision($host, $editors, $aliases);
        } else {
            foreach ($domains as $name) {
                if (! isset($claims[$name])) {
                    DB::table('site_domains')->insert(['host' => $name, 'site_id' => $site->id, 'verified_at' => now()]);
                } elseif (! $claims[$name]->verified_at) {
                    DB::table('site_domains')->where('host', $name)->update(['verified_at' => now()]);
                }
            }
            $site->primary_host = $host;
            if ($changeEditors) {
                $site->editors = $editors;
            }
        }
        $site->enabled = $enable;
        $site->save();
        $this->info("Saved site {$site->id}.");

        return self::SUCCESS;
    }
}
