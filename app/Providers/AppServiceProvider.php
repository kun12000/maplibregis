<?php

namespace App\Providers;

use App\Listeners\UpdateLastLogin;
use App\Models\Layer;
use App\Models\User;
use App\Models\Basemap;
use App\Observers\LayerObserver;
use App\Policies\BasemapPolicy;
use App\Policies\LayerPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use App\Policies\RolePolicy;

class AppServiceProvider extends AuthServiceProvider
{
    protected $policies = [
        Basemap::class => BasemapPolicy::class,
        Layer::class   => LayerPolicy::class,
        User::class    => UserPolicy::class,
        Role::class    => RolePolicy::class,
    ];

    public function register(): void {}

    public function boot(): void
    {
        $this->registerPolicies();
        Layer::observe(LayerObserver::class);

        // Track waktu dan IP login terakhir secara otomatis
        Event::listen(Login::class, UpdateLastLogin::class);

        // Beri nama file livewire.js dengan hash kontennya supaya browser
        // tidak memakai cache lama (Cache-Control file ini 1 tahun).
        Livewire::setScriptRoute(function ($handle) {
            $file = config('app.debug') ? 'livewire.js' : 'livewire.min.js';
            $path = base_path("vendor/livewire/livewire/dist/{$file}");
            $version = is_file($path) ? substr(hash_file('xxh128', $path), 0, 8) : 'dev';

            return Route::get("/livewire/livewire-{$version}.js", $handle);
        });
    }
}