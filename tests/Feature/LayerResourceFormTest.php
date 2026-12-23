<?php

namespace Tests\Feature;

use App\Filament\Resources\LayerResource;
use App\Models\Layer;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Component;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LayerResourceFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_layer_model_fills_workspace_and_datastore_when_blank(): void
    {
        config(['map.workspace' => 'webgis_test']);

        $layer = Layer::create([
            'name' => 'test_table',
            'title' => 'Test Table',
            'is_published' => false,
            'is_public' => false,
        ]);

        $this->assertSame('webgis_test', $layer->workspace);
        $this->assertSame('geodb_postgis', $layer->datastore);
    }

    public function test_layer_model_does_not_override_existing_workspace_datastore(): void
    {
        $layer = Layer::create([
            'name' => 'test_table2',
            'title' => 'Test Table 2',
            'workspace' => 'custom_ws',
            'datastore' => 'custom_ds',
            'is_published' => false,
            'is_public' => false,
        ]);

        $this->assertSame('custom_ws', $layer->workspace);
        $this->assertSame('custom_ds', $layer->datastore);
    }

    public function test_layer_form_has_expected_fields(): void
    {
        $livewire = new class extends Component implements HasForms {
            use InteractsWithForms;
        };

        $form = LayerResource::form(Form::make($livewire));
        $components = collect($form->getFlatComponents(withHidden: true));

        $name = $components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'name');
        $this->assertInstanceOf(Select::class, $name);
        $this->assertTrue($name->isSearchable());

        $title = $components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'title');
        $this->assertInstanceOf(TextInput::class, $title);

        $this->assertNull($components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'workspace'));
        $this->assertNull($components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'datastore'));

        $this->assertInstanceOf(Toggle::class, $components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'is_public'));
        $this->assertInstanceOf(Toggle::class, $components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'is_published'));
        $this->assertInstanceOf(Textarea::class, $components->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'abstract'));
    }

    public function test_publish_toggle_visible_only_for_super_admin(): void
    {
        Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::create(['name' => 'viewer', 'guard_name' => 'web']);

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole('super_admin');

        $viewer = User::create([
            'name' => 'Viewer',
            'email' => 'viewer@test.local',
            'password' => bcrypt('password'),
        ]);
        $viewer->assignRole('viewer');

        $livewire = new class extends Component implements HasForms {
            use InteractsWithForms;
        };

        $this->actingAs($admin);
        $form = LayerResource::form(Form::make($livewire));
        $published = collect($form->getFlatComponents(withHidden: true))->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'is_published');
        $this->assertTrue($published->isVisible());

        $this->actingAs($viewer);
        $form = LayerResource::form(Form::make($livewire));
        $published = collect($form->getFlatComponents(withHidden: true))->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === 'is_published');
        $this->assertFalse($published->isVisible());
    }
}