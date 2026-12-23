<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Layer;
use Illuminate\Support\Facades\Http;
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
        Http::fake([
            '*/wms*' => Http::response(['features' => [['id' => 1]]], 200)
        ]);

        $response = $this->actingAs($this->user)->get(route('map.api.identify', [
            'layer' => 'webgis:jalan_utama',
            'bbox' => '100,-10,120,0',
            'width' => 256,
            'height' => 256,
            'x' => 10,
            'y' => 10,
        ]));

        $response->assertStatus(200);
        $response->assertJsonFragment(['features' => [['id' => 1]]]);
    }

    public function test_proxy_get_feature_endpoint(): void
    {
        Http::fake([
            '*/ows*' => Http::response(['features' => [['id' => 1]]], 200)
        ]);

        $response = $this->actingAs($this->user)->get(route('map.api.get-feature', [
            'layer' => 'webgis:jalan_utama',
            'featureId' => 'jalan_utama.1',
        ]));

        $response->assertStatus(200);
        $response->assertJsonFragment(['features' => [['id' => 1]]]);
    }
}
