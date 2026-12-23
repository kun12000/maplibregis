<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Layer;
use App\Livewire\MapSidebar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

class MapSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'admin']);
        Role::create(['name' => 'viewer']);

        Schema::create('geometry_columns', function (Blueprint $table) {
            $table->string('f_table_schema')->nullable();
            $table->string('f_table_name')->nullable();
            $table->string('f_geometry_column')->nullable();
            $table->integer('srid')->nullable();
        });
    }

    private function makeLayer(string $name, bool $isPublic = true): Layer
    {
        return Layer::create([
            'name' => $name,
            'title' => strtoupper($name),
            'workspace' => 'webgis',
            'datastore' => 'pg_store',
            'is_published' => true,
            'is_public' => $isPublic,
        ]);
    }

    private function markGeometry(string $name): void
    {
        DB::table('geometry_columns')->insert([
            'f_table_schema' => 'public',
            'f_table_name' => $name,
            'f_geometry_column' => 'geom',
            'srid' => 4326,
        ]);
        Schema::create($name, function (Blueprint $table) {
            $table->id();
            $table->text('geom')->nullable();
        });
    }

    public function test_guest_sees_only_public_layers_with_geometry(): void
    {
        $this->makeLayer('publik_a', true);
        $this->makeLayer('private_b', false);
        $this->markGeometry('publik_a');
        $this->markGeometry('private_b');

        auth()->logout();
        $c = app(MapSidebar::class);
        $c->mount();
        $names = collect($c->layers)->pluck('name')->all();

        $this->assertSame(['publik_a'], $names);
    }

    public function test_admin_sees_all_layers_with_geometry(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@a.test', 'password' => bcrypt('x')]);
        $admin->assignRole('admin');

        $this->makeLayer('publik_a', true);
        $this->makeLayer('private_b', false);
        $this->markGeometry('publik_a');
        $this->markGeometry('private_b');

        $this->actingAs($admin);
        $c = app(MapSidebar::class);
        $c->mount();
        $names = collect($c->layers)->pluck('name')->all();

        $this->assertSame(['private_b', 'publik_a'], $names);
    }

    public function test_user_sees_only_assigned_layers_with_geometry(): void
    {
        $user = User::create(['name' => 'U', 'email' => 'u@u.test', 'password' => bcrypt('x')]);
        $user->assignRole('viewer');

        $a = $this->makeLayer('publik_a', true);
        $b = $this->makeLayer('private_b', false);
        $this->makeLayer('private_c', false);
        $this->markGeometry('publik_a');
        $this->markGeometry('private_b');
        $this->markGeometry('private_c');

        $user->layers()->attach($b->id, ['allowed_columns' => json_encode(['id'])]);

        $this->actingAs($user);
        $c = app(MapSidebar::class);
        $c->mount();
        $names = collect($c->layers)->pluck('name')->all();

        $this->assertSame(['private_b'], $names);
        $this->assertNotContains('publik_a', $names);
        $this->assertNotContains('private_c', $names);
    }

    public function test_layer_without_geometry_column_is_hidden(): void
    {
        $this->makeLayer('publik_a', true);
        $this->makeLayer('publik_b', true);
        $this->markGeometry('publik_a');

        auth()->logout();
        $c = app(MapSidebar::class);
        $c->mount();
        $names = collect($c->layers)->pluck('name')->all();

        $this->assertSame(['publik_a'], $names);
    }

    public function test_unpublished_layer_is_hidden(): void
    {
        $this->makeLayer('publik_a', true);
        $unpub = $this->makeLayer('publik_b', true);
        $unpub->update(['is_published' => false]);
        $this->markGeometry('publik_a');
        $this->markGeometry('publik_b');

        auth()->logout();
        $c = app(MapSidebar::class);
        $c->mount();
        $names = collect($c->layers)->pluck('name')->all();

        $this->assertSame(['publik_a'], $names);
    }

    public function test_layer_shape_is_preserved(): void
    {
        $l = $this->makeLayer('publik_a', true);
        $l->update(['project' => 'Proj', 'title' => 'Judul']);
        $this->markGeometry('publik_a');

        auth()->logout();
        $c = app(MapSidebar::class);
        $c->mount();
        $layer = $c->layers[0];

        $this->assertSame('webgis:publik_a', $layer['id']);
        $this->assertSame('publik_a', $layer['name']);
        $this->assertSame('Judul', $layer['title']);
        $this->assertSame('webgis', $layer['workspace']);
        $this->assertSame('Proj', $layer['project']);
        $this->assertFalse($layer['checked']);
        $this->assertSame(100, $layer['opacity']);
    }
}
