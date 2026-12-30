<?php

namespace Tests\Feature;

use App\Collections\Catalog;
use App\Collections\ChoiceLabels;
use App\Collections\Fields;
use App\Collections\Presentation;
use App\Collections\Reader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionOptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_and_legacy_literal_values_round_trip_through_the_editor(): void
    {
        $prior = ['0', 'Rain | Snow'];
        $lines = "0 | No snow\nRain | Snow | Wintry mix";
        $field = ChoiceLabels::parse($lines, $prior);
        $this->assertSame($prior, $field['options']);
        $this->assertSame($lines, ChoiceLabels::lines($field));
        $this->assertSame('No snow, Wintry mix', ChoiceLabels::display($field, $prior));
        $this->assertSame([], ChoiceLabels::parse("0\nRain | Snow", $prior)['labels']);
    }

    public function test_choice_labels_can_change_without_changing_values_defaults_filters_or_exports(): void
    {
        $this->withoutVite();
        config(['site.editors' => ['writer'], 'bherila-auth.oauth_client.provider' => 'bherila']);
        $this->actingAs($editor = User::factory()->create(['oauth_subject' => 'writer']));
        $catalog = app(Catalog::class);
        $schema = $catalog->saveCollection(null, ['name' => 'Huts', 'fields' => [
            Fields::title(), ['type' => 'choice', 'label' => 'Region', 'options' => ['West', 'East'], 'default' => 'West'],
            ['type' => 'multi_choice', 'label' => 'Season', 'options' => ['Cold', 'Warm', 'Rain | Snow']],
        ]], 0, $editor);
        $catalog->publish($schema, 1, $editor);
        [, $region,$season] = array_column($schema->live['fields'], 'id');
        $values = ['title' => 'Refuge', $region => 'West', $season => ['Cold', 'Warm', 'Rain | Snow']];
        $item = $catalog->saveItem($schema, null, ['values' => $values], 0, $editor);
        $catalog->publish($item, 1, $editor);
        $design = ['prefix' => 'huts', 'lines' => [['field' => $region, 'card' => true], ['field' => $season, 'card' => true]],
            'filter' => $region, 'operator' => '=', 'match' => 'West', 'sort' => 'title', 'direction' => 'asc', 'limit' => 5];
        $layout = app(Presentation::class);
        $layout->save($schema, $design, 0, $editor);
        $layout->publish($schema, 1, $editor);
        $draft = $schema->draft;
        unset($draft['fields'][1]['options'],$draft['fields'][2]['options']);
        $draft['fields'][1]['choices'] = "West | Western range\nEast";
        $draft['fields'][2]['choices'] = "Warm\nCold | Winter\nRain | Snow";
        $base = '/admin/collections/'.$schema->id;
        $this->put($base.'/fields', ['revision' => 2, 'complete' => 1] + $draft)->assertSessionHasNoErrors();
        $this->get('/huts/refuge')->assertOk()->assertSee('West')->assertDontSee('Western range');
        $this->get($base.'/fields')->assertSee('West | Western range');
        $catalog->publish($schema, 3, $editor);
        $this->assertSame($values, $item->refresh()->live['values']);
        $this->assertSame('West', $schema->live['fields'][1]['default']);
        $this->get('/huts/refuge')->assertSee('Western range')->assertSee('Winter, Warm, Rain | Snow');
        $this->get($base.'/items?choice=West')->assertSee('Western range')->assertSee('Refuge');
        $this->get($base.'/items/new')->assertSee('value="West" selected>Western range', false);
        $this->get($base.'/items/'.$item->id)->assertSee('Winter');
        $this->assertSame([$item->id], app(Reader::class)->items($schema, $design)->modelKeys());
        $file = json_decode($this->get($base.'/export/json')->streamedContent(), true);
        $this->assertSame($values, $file['items'][0]['values']);
        $this->assertStringContainsString(',West,', $this->get($base.'/export/csv')->streamedContent());
        $duplicate = $draft;
        $duplicate['fields'][1]['choices'] = "West | East\nEast";
        $this->put($base.'/fields', ['revision' => 4, 'complete' => 1] + $duplicate)->assertSessionHasErrors('fields');
        $draft['fields'][2]['choices'] = "Warm\nRain | Snow";
        $this->put($base.'/fields', ['revision' => 4, 'complete' => 1] + $draft)->assertSessionHasErrors('fields');
        $catalog->archive($item, 2, $editor);
        unset($draft['fields'][1]['default']);
        $draft['fields'][1]['choices'] = 'East';
        $this->put($base.'/fields', ['revision' => 4, 'complete' => 1] + $draft)->assertSessionHasErrors('fields');
        $this->assertSame(4, $schema->refresh()->revision);
    }
}
