<?php

namespace App\Observers;

use App\Models\Layer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class LayerObserver
{
    /**
     * Hapus seluruh cache frontend yang terkait layer ini.
     *
     * MapSidebar menyimpan cache dengan key:
     *   geoserver_layers_frontend_{workspace}_{userId}
     *   geoserver_layers_frontend_{workspace}_guest
     *
     * LayerObserver lama hanya menghapus key tanpa suffix userId,
     * sehingga cache per-user tidak pernah dibersihkan. Method ini
     * menghapus semua kemungkinan key agar tidak ada stale cache.
     */
    private function clearAllLayerCaches(Layer $layer): void
    {
        $workspace = $layer->workspace ?? config('geoserver.workspace', 'webgis');
        $bases     = [
            'geoserver_layers_frontend_' . $workspace,
            'geoserver_layers_frontend_v2_' . $workspace,
        ];

        foreach ($bases as $base) {
            // Hapus cache guest
            Cache::forget($base . '_guest');

            // Hapus cache semua user terdaftar
            User::select('id')->each(function (User $user) use ($base) {
                Cache::forget($base . '_' . $user->id);
            });

            // Hapus key lama (tanpa suffix) agar backward-compatible
            Cache::forget($base);
        }

        // Hapus cache monitoring
        Cache::forget('map_monitor_layers');
    }

    public function created(Layer $layer): void
    {
        $this->clearAllLayerCaches($layer);
    }

    public function updated(Layer $layer): void
    {
        $this->clearAllLayerCaches($layer);
    }

    public function deleted(Layer $layer): void
    {
        $this->clearAllLayerCaches($layer);
    }
}