<?php

namespace Tests\Feature;

use App\Http\Controllers\MvtController;
use App\Models\Layer;
use App\Models\User;
use App\Services\CqlFilterService;
use App\Services\MapLayerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TileAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $viewer;
    private User $stranger;
    private Layer $privateLayer;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin']);
        Role::create(['name' => 'viewer']);

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-tile@example.test',
            'password' => bcrypt('x'),
        ]);
        $this->admin->assignRole('admin');

        $this->viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer-tile@example.test',
            'password' => bcrypt('x'),
        ]);
        $this->viewer->assignRole('viewer');

        $this->stranger = User::create([
            'name' => 'Stranger',
            'email' => 'stranger-tile@example.test',
            'password' => bcrypt('x'),
        ]);
        $this->stranger->assignRole('viewer');

        $this->privateLayer = Layer::create([
            'name' => 'priv_layer',
            'title' => 'Priv Layer',
            'workspace' => 'webgis',
            'datastore' => 'geodb_postgis',
            'is_published' => true,
            'is_public' => false,
        ]);

        $this->privateLayer->users()->attach($this->viewer->id, ['allowed_columns' => json_encode(['*'])]);

        Schema::create('priv_layer', function (Blueprint $table) {
            $table->id('gid');
            $table->string('nama')->nullable();
            $table->text('geom')->nullable();
        });

        DB::table('priv_layer')->insert([
            'gid' => 1,
            'nama' => 'A',
            'geom' => 'POINT(110 -7)',
        ]);
    }

    public function test_public_published_tile_returns_200_without_login(): void
    {
        Layer::create([
            'name' => 'pub_layer',
            'title' => 'Pub Layer',
            'workspace' => 'webgis',
            'datastore' => 'geodb_postgis',
            'is_published' => true,
            'is_public' => true,
        ]);

        Schema::create('pub_layer', function (Blueprint $table) {
            $table->id('gid');
            $table->text('geom')->nullable();
        });
        DB::table('pub_layer')->insert(['gid' => 1, 'geom' => 'POINT(110 -7)']);

        $res = $this->get('/tiles/pub_layer/10/819/499.pbf');
        $res->assertStatus(200);
        $this->assertStringContainsString('public', strtolower((string) $res->headers->get('Cache-Control')));
    }

    public function test_private_tile_denied_for_guest_and_unauthorized_user_before_cache(): void
    {
        Cache::put('mvt:v1:priv_layer:10:819:499:nocql', 'FAKECACHEDTILE', now()->addHour());

        $guest = $this->get('/tiles/priv_layer/10/819/499.pbf');
        $guest->assertStatus(200);
        $this->assertSame('', $guest->getContent());
        $this->assertStringContainsString('private', strtolower((string) $guest->headers->get('Cache-Control')));

        $stranger = $this->actingAs($this->stranger)->get('/tiles/priv_layer/10/819/499.pbf');
        $stranger->assertStatus(200);
        $this->assertSame('', $stranger->getContent());
        $this->assertStringContainsString('private', strtolower((string) $stranger->headers->get('Cache-Control')));
    }

    public function test_private_tile_allowed_for_admin_and_pivot_user(): void
    {
        $req = Request::create('/tiles/priv_layer/10/819/499.pbf', 'GET');
        $ctrl = app(MvtController::class);

        $this->actingAs($this->admin);
        $resAdmin = $ctrl->tile($req, 'priv_layer', 10, 819, 499);
        $this->assertSame(200, $resAdmin->getStatusCode());
        $this->assertStringContainsString('private', strtolower((string) $resAdmin->headers->get('Cache-Control')));

        $this->actingAs($this->viewer);
        $resViewer = $ctrl->tile(Request::create('/tiles/priv_layer/10/819/499.pbf', 'GET'), 'priv_layer', 10, 819, 499);
        $this->assertSame(200, $resViewer->getStatusCode());
        $this->assertStringContainsString('private', strtolower((string) $resViewer->headers->get('Cache-Control')));
    }

    public function test_map_monitoring_view_data_hides_private_layer_for_unauthorized_user(): void
    {
        $page = new class extends \App\Filament\Pages\MapMonitoring {
            public function expose(): array { return $this->getViewData(); }
        };

        $this->actingAs($this->stranger);
        $dataStranger = $page->expose();
        $this->assertCount(0, collect($dataStranger['serverLayers'])->where('name', 'priv_layer'));

        $this->actingAs($this->viewer);
        $dataViewer = $page->expose();
        $this->assertCount(1, collect($dataViewer['serverLayers'])->where('name', 'priv_layer'));
    }
}