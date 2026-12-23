<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Layer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UnpublishedLayerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Layer $layer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('x'),
        ]);

        $this->layer = Layer::create([
            'name' => 'gunung_api',
            'title' => 'Gunung Api',
            'workspace' => 'webgis',
            'datastore' => 'geodb_postgis',
            'is_published' => false,
            'is_public' => true,
        ]);

        Schema::create('gunung_api', function (Blueprint $table) {
            $table->id('gid');
            $table->string('nama');
            $table->text('geom')->nullable();
        });

        DB::table('gunung_api')->insert([
            'gid' => 1,
            'nama' => 'Merapi',
            'geom' => 'POINT(110.0 -7.0)',
        ]);
    }

    public function test_tile_returns_empty_for_unpublished_layer(): void
    {
        $response = $this->get('/tiles/gunung_api/10/819/499.pbf');
        $response->assertStatus(200);
        $this->assertSame('', $response->getContent());
    }

    public function test_cached_tile_returns_empty_for_unpublished_layer(): void
    {
        Cache::put('mvt:v1:gunung_api:10:819:499:nocql', 'FAKECACHEDTILE', now()->addHour());

        $response = $this->get('/tiles/gunung_api/10/819/499.pbf');
        $response->assertStatus(200);
        $this->assertSame('', $response->getContent());
    }

    public function test_feature_endpoint_returns_empty_for_unpublished_layer(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('map.api.get-feature', [
            'layer' => 'webgis:gunung_api',
            'featureId' => 'gunung_api.1',
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('type', 'FeatureCollection');
        $this->assertCount(0, $response->json('features'));
    }

    public function test_identify_returns_empty_for_unpublished_layer(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('map.api.identify', [
            'layer' => 'webgis:gunung_api',
            'lng' => 110.0,
            'lat' => -7.0,
        ]));

        $response->assertStatus(200);
        $this->assertCount(0, $response->json('features'));
    }

    public function test_table_returns_403_for_unpublished_layer(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('map.api.table', [
            'layer' => 'webgis:gunung_api',
        ]));

        $response->assertStatus(403);
    }

    public function test_export_returns_403_for_unpublished_layer(): void
    {
        $response = $this->actingAs($this->user)->get(route('map.api.export', [
            'layer' => 'webgis:gunung_api',
        ]));

        $response->assertStatus(403);
    }
}