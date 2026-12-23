<?php

namespace App\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Basemap;
use App\Models\Layer;

class MapSidebar extends Component
{
    public $targetWorkspace;
    public $geoserverUrl;

    /**
     * Inisialisasi komponen
     */
    public function mount()
    {
        // Selalu prioritaskan config() agar aman saat config:cache dijalankan
        $this->targetWorkspace = config('geoserver.workspace', 'webgis');
        
        // Membangun base URL GeoServer secara bersih
        $baseUrl = rtrim(config('geoserver.url', 'http://localhost:8080/geoserver'), '/');
        $this->geoserverUrl = $baseUrl . '/ows';
    }

    /**
     * Mendapatkan daftar Basemap dari Database
     */
    public function getBasemapsProperty()
    {
        return Basemap::where('is_active', true)
            ->orderBy('order', 'asc')
            ->get();
    }

    /**
     * Status backend peta (PostGIS) - GeoServer tidak lagi dipakai untuk render.
     */
    public function getGeoserverOnlineProperty(): bool
    {
        try {
            return \Illuminate\Support\Facades\DB::connection()->getPdo() ? true : false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Mendapatkan daftar Layer dari tabel layers (hanya yang tabelnya terdaftar
     * di geometry_columns), dengan Cache.
     */
    public function getLayersProperty()
    {
        $user = auth()->user();

        $userId = auth()->id() ?? 'guest';
        $cacheKey = 'geoserver_layers_frontend_v2_' . $this->targetWorkspace . '_' . $userId;

        return Cache::remember($cacheKey, now()->addHours(2), function () use ($user) {
            try {
                if (!$user) {
                    $dbLayers = Layer::where('is_public', true)->where('is_published', true)->orderBy('name')->get()->keyBy('name');
                } else {
                    if ($user->hasAnyRole(['super_admin', 'admin'])) {
                        $dbLayers = Layer::where('is_published', true)->orderBy('name')->get()->keyBy('name');
                    } else {
                        $dbLayers = $user->layers()->where('is_published', true)->orderBy('name')->get()->keyBy('name');
                    }
                }

                $geomMeta = [];
                if ($dbLayers->isNotEmpty()) {
                    try {
                        $geomRows = DB::table('geometry_columns')
                            ->where('f_table_schema', 'public')
                            ->whereIn('f_table_name', $dbLayers->keys()->all())
                            ->get(['f_table_name', 'type']);
                        foreach ($geomRows as $row) {
                            $geomMeta[$row->f_table_name] = strtoupper((string) ($row->type ?? ''));
                        }
                    } catch (\Exception $e) {
                        foreach ($dbLayers->keys() as $tableName) {
                            if (Schema::hasTable($tableName)) {
                                $geomMeta[$tableName] = 'GEOMETRY';
                            }
                        }
                    }
                }

                $allLayers = [];
                foreach ($dbLayers as $technicalName => $dbLayer) {
                    if (!array_key_exists($technicalName, $geomMeta)) {
                        continue;
                    }
                    $allLayers[] = [
                        'id' => $this->targetWorkspace . ':' . $technicalName,
                        'name' => $technicalName,
                        'title' => $dbLayer->title ?? ucwords(str_replace(['_', '-'], ' ', $technicalName)),
                        'workspace' => $this->targetWorkspace,
                        'project' => $dbLayer->project,
                        'geom_type' => $geomMeta[$technicalName] ?: 'GEOMETRY',
                        'checked' => false,
                        'opacity' => 100,
                    ];
                }

                return $allLayers;
            } catch (\Exception $e) {
                return [];
            }
        });
    }

    /**
     * Merender view dengan data yang sudah di-cache
     */
    public function render()
    {
        return view('livewire.map-sidebar', [
            'serverLayers' => $this->layers,
            'basemapGallery' => $this->basemaps,
            'geoserverOnline' => $this->geoserverOnline,
        ]);
    }
}
