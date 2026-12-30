<?php

namespace App\Mcp;

use App\Collections\Catalog;
use App\Collections\Fields;
use App\Collections\TripRecords;
use App\Http\Requests\LayoutRequest;
use App\Http\Requests\SaveDraftRequest;
use App\Layouts\LayoutLibrary;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\CmsRecord;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\User;
use BWH\Auth\OAuth\Introspection\IntrospectedToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CmsChanges
{
    public function __construct(private User $actor, private IntrospectedToken $token) {}

    private function key(string $action, string $id): string
    {
        return 'cms-preview:'.hash('sha256', json_encode([
            Site::currentId(), Site::urlRoot(), $this->actor->id, $this->token->subject,
            $this->token->issuer, $this->token->clientId, $action, $id,
        ], JSON_THROW_ON_ERROR));
    }

    public function preview(string $action, array $args): array
    {
        $review = $this->review($action, $args, CmsContent::find($args));
        $id = Str::random(48);
        $expires = now()->addMinutes(10);
        $key = $this->key($action, $id);
        $plan = ['args' => $args, 'snapshot' => $this->fingerprint($review), 'key' => $key, 'expires' => $expires->timestamp];
        if (! Cache::put($key, Crypt::encryptString(json_encode($plan, JSON_THROW_ON_ERROR)), $expires)) {
            throw ValidationException::withMessages(['preview' => 'Preview storage is unavailable.']);
        }

        return ['preview_id' => $id, 'expires_at' => $expires->toIso8601String(), 'action' => $action] + $review;
    }

    private function fingerprint(array $review): string
    {
        return hash('sha256', json_encode($review, JSON_THROW_ON_ERROR));
    }

    /** Recomputed under lock on apply. The preview binds live and draft content, schema and impact. */
    private function review(string $action, array $args, Post|CmsRecord|LayoutPart $record): array
    {
        Gate::forUser($this->actor)->authorize('edit-site');
        if (($record instanceof CmsItem && ($record->post_id !== null || $record->collection->system_key === 'trips'))
            || ($record instanceof CmsCollection && $record->system_key === 'trips')) {
            throw ValidationException::withMessages(['kind' => 'Manage trips through their posts.']);
        }
        $review = CmsContent::describe($record);
        if ($review['revision'] !== $args['revision']) {
            $this->stale();
        }
        if ($action === 'save') {
            $review['proposed'] = $this->draft($record, $args['draft'], $args['revision']);
        } elseif ($record instanceof Post && ! $record->isPage() && $review['details']['collection_values'] !== null) {
            $review['schema_revision'] = TripRecords::trips()->published_revision;
        } elseif ($record instanceof LayoutPart) {
            $review['usage'] = LayoutLibrary::review($record);
        }

        return $review;
    }

    private function draft(Post|CmsRecord|LayoutPart $record, array $draft, int $revision): array
    {
        $keys = match (true) {
            $record instanceof Post => 'blocks,html',
            $record instanceof LayoutPart => 'name,nodes',
            $record instanceof CmsCollection => 'name,fields',
            default => 'slug,values',
        };
        Validator::make(compact('draft'), ['draft' => ['required', 'array:'.$keys]])->validate();
        if ($record instanceof Post) {
            $request = SaveDraftRequest::create('/', 'POST', $draft + ['revision' => $revision]);
            $request->setContainer(app())->setRedirector(app('redirect'));
            $request->validateResolved();
            $html = $request->html();
            if ($request->blocks() !== [] && trim($html) === '') {
                throw ValidationException::withMessages(['html' => 'Include rendered HTML for these blocks.']);
            }

            return ['blocks' => $request->blocks(), 'html' => $html];
        }
        if ($record instanceof LayoutPart) {
            return Validator::make($draft, LayoutRequest::draftRules())->validate();
        }
        if ($record instanceof CmsCollection) {
            $definition = Fields::definition($record, $draft);
            Fields::compatible($record, $definition['fields'], false);

            // New IDs are assigned by Catalog on save. Only existing IDs can be supplied by clients.
            return $draft;
        }

        return app(Catalog::class)->itemDraft($record->collection, $draft, false);
    }

    public function apply(string $action, array $args): array
    {
        if ($args['confirm'] !== true) {
            throw ValidationException::withMessages(['confirm' => 'Confirm this change explicitly.']);
        }
        $key = $this->key($action, $args['preview_id']);
        $encrypted = Cache::lock($key.':claim', 10)->get(fn () => Cache::pull($key));
        if (! is_string($encrypted)) {
            throw ValidationException::withMessages(['preview' => 'Preview expired, already used or unavailable. Preview again.']);
        }
        $plan = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);

        return DB::transaction(function () use ($plan, $key, $action): array {
            $site = Site::available()->lockForUpdate()->findOrFail(Site::currentId());
            $actor = User::query()->sharedLock()->findOrFail($this->actor->id);
            if ($plan['key'] !== $key || $plan['expires'] <= now()->timestamp ||
                $actor->oauth_subject !== $this->token->subject || ! $actor->isEditor() ||
                ! $site->allows($actor->oauth_subject) || $site->origin() !== Site::urlRoot()) {
                $this->stale();
            }
            SiteSettings::lock();
            $args = $plan['args'];
            $record = CmsContent::find($args, lock: true);
            $review = $this->review($action, $args, $record);
            if (! hash_equals($plan['snapshot'], $this->fingerprint($review))) {
                $this->stale();
            }

            if ($action === 'save') {
                $this->save($record, $args['revision'], $review['proposed']);
            } elseif ($record instanceof Post) {
                $record->publish($this->actor, $args['revision']);
            } elseif ($record instanceof LayoutPart) {
                LayoutLibrary::publish($record, $args['revision'], $review['usage']['impact']);
            } else {
                app(Catalog::class)->publish($record, $args['revision'], $this->actor);
            }
            $record->refresh();
            $revision = $record instanceof Post ? $record->draft_revision : $record->revision;
            $receipt = hash('sha256', $key);
            DB::table('cms_mcp_changes')->insert([
                'site_id' => $site->id, 'user_id' => $this->actor->id, 'client_id' => $this->token->clientId,
                'action' => $action, 'kind' => $args['kind'], 'record_id' => $record->id,
                'from_revision' => $args['revision'], 'to_revision' => $revision,
                'receipt' => $receipt, 'created_at' => now(),
            ]);

            return ['site' => $site->origin(), 'action' => $action, 'kind' => $args['kind'],
                'id' => $record->id, 'revision' => $revision, 'receipt' => $receipt];
        }, 3);
    }

    private function save(Post|CmsRecord|LayoutPart $record, int $revision, array $draft): void
    {
        if ($record instanceof Post) {
            if ($record->saveDraft($draft['blocks'], $draft['html'], $revision) === null) {
                $this->stale();
            }
        } elseif ($record instanceof LayoutPart) {
            LayoutLibrary::save($record, $revision, $this->actor, $draft['name'], $draft['nodes']);
        } elseif ($record instanceof CmsCollection) {
            app(Catalog::class)->saveCollection($record, $draft, $revision, $this->actor);
        } else {
            app(Catalog::class)->saveItem($record->collection, $record, $draft, $revision, $this->actor);
        }
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['revision' => 'The reviewed content changed. Read the current revision and preview again.']);
    }
}
