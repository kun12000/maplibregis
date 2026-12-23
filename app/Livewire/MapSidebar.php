<?php

namespace App\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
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
     * Mendapatkan daftar Layer dari GeoServer dengan Cache
     */
public function getLayersProperty()
{
    $user = auth()->user();
    
    // 1. Perbaikan: Gunakan auth()->id() yang otomatis mengembalikan null jika tidak login, 
    // atau berikan string 'guest' sebagai fallback di cache key.
    $userId = auth()->id() ?? 'guest';
    $cacheKey = 'geoserver_layers_frontend_' . $this->targetWorkspace . '_' . $userId;

    return Cache::remember($cacheKey, now()->addHours(2), function () use ($user) {
        try {
            // 2. Perbaikan: Jika tidak ada user login, tentukan kebijakan layer publik
            if (!$user) {
                // Ambil layer yang ditandai publik di database
                $dbLayers = Layer::where('is_public', true)->get()->keyBy('name');
            } else {
                // Jika login: Admin ambil semua, User biasa ambil yang diizinkan
                if ($user->hasAnyRole(['super_admin', 'admin'])) {
                    $dbLayers = Layer::all()->keyBy('name');
                } else {
                    $dbLayers = $user->layers()->get()->keyBy('name');
                }
            }

            // ... sisa kode Http::get dan parsing XML tetap sama ...
            
            $gsUser = config('geoserver.user');
            $gsPass = config('geoserver.pass');
            $response = Http::withBasicAuth($gsUser, $gsPass)
                ->timeout(10)
                ->get($this->geoserverUrl, [
                    'service' => 'WMS',
                    'version' => '1.1.1',
                    'request' => 'GetCapabilities',
                ]);

            if ($response->failed()) return [];
            $xml = simplexml_load_string($response->body());
            $allLayers = [];

            if (isset($xml->Capability->Layer->Layer)) {
                foreach ($xml->Capability->Layer->Layer as $layer) {
                    $fullName = (string)$layer->Name;
                    if (str_contains($fullName, $this->targetWorkspace . ':')) {
                        $technicalName = str_replace($this->targetWorkspace . ':', '', $fullName);
                        
                        if ($dbLayers->has($technicalName)) {
                            $dbLayer = $dbLayers->get($technicalName);
                            $allLayers[] = [
                                'id' => $fullName,
                                'name' => $technicalName,
                                'title' => $dbLayer->title ?? ucwords(str_replace(['_', '-'], ' ', $technicalName)),
                                'workspace' => $this->targetWorkspace,
                                'project' => $dbLayer->project,
                                'checked' => false,
                                'opacity' => 100,
                            ];
                        }
                    }
                }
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
