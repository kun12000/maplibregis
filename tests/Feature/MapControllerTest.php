<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Layer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;

class MapControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create a test user manually since HasFactory is not used in User model
        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('password'),
        ]);

        $pdo = DB::connection()->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('st_asgeojson', fn($val) => is_string($val) ? $val : json_encode($val));
            $pdo->sqliteCreateFunction('st_transform', fn($val, $srid = null) => $val);
        }
    }

    public function test_login_page_loads_successfully(): void
    {
        $response = $this->get('/admin/login');
        $response->assertStatus(200);
        $response->assertSee('Sign in to Geodin-GIS');
    }

    public function test_unauthenticated_requests_are_blocked(): void
    {
        // Unauthenticated access to map api should return 401
        $response = $this->getJson('/api/active-layers');
        $response->assertStatus(401);
        $response->assertJsonFragment(['message' => 'Silakan login untuk mengakses fitur ini.']);
    }

    public function test_active_layers_returns_published_layers_for_authenticated_users(): void
    {
        // Create layers
        Layer::create([
            'name' => 'jalan_utama',
            'title' => 'Jalan Utama',
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => true,
            'is_public' => true,
        ]);

        Layer::create([
            'name' => 'jalan_rahasia',
            'title' => 'Jalan Rahasia',
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => false,
            'is_public' => true,
        ]);

        $response = $this->actingAs($this->user)->get('/api/active-layers');

        $response->assertStatus(200);
        $response->assertJsonFragment(['name' => 'jalan_utama']);
        $response->assertJsonMissing(['name' => 'jalan_rahasia']);
    }

    public function test_normalize_cql_endpoint(): void
    {
        // Create Layer
        Layer::create([
            'name' => 'jalan_utama',
            'title' => 'Jalan Utama',
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => true,
            'is_public' => true,
        ]);

        $response = $this->actingAs($this->user)->get(route('map.api.normalize-cql', [
            'layer' => 'webgis:jalan_utama',
            'cql_filter' => "nama_jalan = 'Sudirman'"
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['cql_filter']);
    }

    public function test_proxy_identify_endpoint(): void
    {
        $response = $this->actingAs($this->user)->get(route('map.api.identify', [
            'layer' => 'webgis:jalan_utama',
            'lng' => 110.0,
            'lat' => -5.0,
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['features']);
    }

    public function test_proxy_get_feature_endpoint(): void
    {
        $layer = Layer::create([
            'name' => 'jalan_utama',
            'title' => 'Jalan Utama',
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => true,
            'is_public' => false,
        ]);

        $layer->users()->attach($this->user->id, [
            'allowed_columns' => json_encode(['nama_jalan'])
        ]);

        Schema::create('jalan_utama', function (Blueprint $table) {
            $table->id('gid');
            $table->string('nama_jalan');
            $table->string('rahasia')->nullable();
            $table->text('geom')->nullable();
        });

        DB::table('jalan_utama')->insert([
            'gid' => 1,
            'nama_jalan' => 'Sudirman',
            'rahasia' => 'X',
            'geom' => json_encode(['type' => 'LineString', 'coordinates' => [[110.0, -5.0], [110.1, -5.1]]]),
        ]);

        $response = $this->actingAs($this->user)->get(route('map.api.get-feature', [
            'layer' => 'webgis:jalan_utama',
            'featureId' => 'jalan_utama.1',
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('type', 'FeatureCollection');
        $response->assertJsonPath('features.0.id', 'jalan_utama.1');
        $response->assertJsonPath('features.0.properties.nama_jalan', 'Sudirman');
        $response->assertJsonPath('features.0.geometry.type', 'LineString');
        $this->assertArrayNotHasKey('rahasia', $response->json('features.0.properties'));
    }

    public function test_proxy_get_feature_denies_without_access(): void
    {
        Layer::create([
            'name' => 'jalan_rahasia',
            'title' => 'Jalan Rahasia',
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => true,
            'is_public' => false,
        ]);

        Schema::create('jalan_rahasia', function (Blueprint $table) {
            $table->id('gid');
            $table->string('nama_jalan');
            $table->text('geom')->nullable();
        });

        DB::table('jalan_rahasia')->insert([
            'gid' => 1,
            'nama_jalan' => 'Rahasia',
            'geom' => json_encode(['type' => 'Point', 'coordinates' => [110.0, -5.0]]),
        ]);

        $response = $this->actingAs($this->user)->get(route('map.api.get-feature', [
            'layer' => 'webgis:jalan_rahasia',
            'featureId' => 'jalan_rahasia.1',
        ]));

        $response->assertStatus(200);
        $response->assertJsonPath('type', 'FeatureCollection');
        $this->assertCount(0, $response->json('features'));
    }
}
