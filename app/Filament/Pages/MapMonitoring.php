<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\Layer;
use App\Models\Basemap;
use Filament\Notifications\Notification;
use Filament\Actions\Action;

class MapMonitoring extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-map';
    protected static string $view = 'filament.pages.map-monitoring';
    protected static ?string $navigationGroup = 'GIS Management';

    public function getLayerOptions()
    {
        $targetWorkspace = config('geoserver.workspace');

        return Cache::remember('map_monitor_layers_' . $targetWorkspace, now()->addHours(2), function () use ($targetWorkspace) {
            try {
                return Layer::where('is_published', true)
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($ly) => [
                        'id' => $ly->workspace . ':' . $ly->name,
                        'name' => $ly->name,
                        'title' => $ly->title ?? $ly->name,
                    ])
                    ->values()
                    ->all();
            } catch (\Exception $e) {
                return [];
            }
        });
    }

    public function updateAttribute($layerId, $id, $column, $value)
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['super_admin', 'admin'])) {
            Notification::make()
                ->title('Akses Ditolak')
                ->body('Anda tidak memiliki izin untuk mengubah data atribut.')
                ->danger()
                ->send();

            return;
        }

        $tableName = $this->getValidTableName($layerId);
        if (!$tableName) {
            Notification::make()->title('Tabel tidak valid')->danger()->send();
            return;
        }

        $allowedCols = DB::getSchemaBuilder()->getColumnListing($tableName);
        if (!in_array($column, $allowedCols)) {
            Notification::make()
                ->title('Kolom Tidak Valid')
                ->body("Kolom '{$column}' tidak ditemukan dalam tabel.")
                ->danger()
                ->send();
            return;
        }

        $pk = DB::getSchemaBuilder()->hasColumn($tableName, 'gid') ? 'gid' : 'id';

        try {
            DB::table($tableName)->where($pk, $id)->update([$column => $value]);

            Notification::make()
                ->title('Berhasil')
                ->body("Kolom {$column} berhasil diperbarui.")
                ->success()
                ->send();
        } catch (\Exception $e) {
            Notification::make()
                ->title('Gagal Menyimpan')
                ->body('Terjadi kesalahan saat memperbarui database.')
                ->danger()
                ->send();
        }
    }

    public function getPointData($layerId, $lat, $lng)
    {
        $tableName = $this->getValidTableName($layerId);
        if (!$tableName) return null;

        try {
            $data = DB::table($tableName)
                ->select(DB::raw("*, ST_X(ST_Centroid(geom)) as lng, ST_Y(ST_Centroid(geom)) as lat, ST_XMin(geom) as min_lng, ST_YMin(geom) as min_lat, ST_XMax(geom) as max_lng, ST_YMax(geom) as max_lat"))
                ->whereRaw("ST_DWithin(geom, ST_SetSRID(ST_Point(?, ?), 4326), 0.01)", [$lng, $lat])
                ->orderByRaw("geom <-> ST_SetSRID(ST_Point(?, ?), 4326)", [$lng, $lat])
                ->first();

            return $data ? $this->filterAttributes($layerId, (array) $data) : null;
        } catch (\Exception $e) { return null; }
    }

    public function getPointDataById($layerId, $id)
    {
        $tableName = $this->getValidTableName($layerId);
        if (!$tableName) return null;

        $pk = DB::getSchemaBuilder()->hasColumn($tableName, 'gid') ? 'gid' : 'id';
        try {
            $data = DB::table($tableName)
                ->select(DB::raw("*, ST_X(ST_Centroid(geom)) as lng, ST_Y(ST_Centroid(geom)) as lat, ST_XMin(geom) as min_lng, ST_YMin(geom) as min_lat, ST_XMax(geom) as max_lng, ST_YMax(geom) as max_lat"))
                ->where($pk, $id)
                ->first();

            return $data ? $this->filterAttributes($layerId, (array) $data) : null;
        } catch (\Exception $e) { return null; }
    }

    public function getTableData($layerId, $page = 1, $search = '')
    {
        $tableName = $this->getValidTableName($layerId);
        if (!$tableName) return ['items' => [], 'total' => 0, 'lastPage' => 1];

        $perPage = 15;

        try {
            $allColumns = DB::getSchemaBuilder()->getColumnListing($tableName);
            $columnsToSelect = array_filter($allColumns, fn($col) => !in_array(strtolower($col), ['geom', 'geometry', 'shape']));

            $query = DB::table($tableName)->select($columnsToSelect ?: ['*']);
            $query->addSelect(DB::raw("ST_X(ST_Centroid(geom)) as lng, ST_Y(ST_Centroid(geom)) as lat, ST_XMin(geom) as min_lng, ST_YMin(geom) as min_lat, ST_XMax(geom) as max_lng, ST_YMax(geom) as max_lat"));

            if (!empty($search)) {
                $query->where(function($q) use ($columnsToSelect, $search) {
                    foreach ($columnsToSelect as $column) {
                        $q->orWhere(DB::raw("CAST(\"$column\" AS TEXT)"), 'ilike', '%' . $search . '%');
                    }
                });
            }

            $total = $query->count();
            $items = $query->limit($perPage)->offset(($page - 1) * $perPage)->get()
                           ->map(fn ($item) => $this->filterAttributes($layerId, (array) $item))
                           ->toArray();

            return ['items' => $items, 'total' => $total, 'lastPage' => (int) ceil($total / $perPage)];
        } catch (\Exception $e) { return ['items' => [], 'total' => 0, 'lastPage' => 1]; }
    }

    private function filterAttributes($layerId, $data)
    {
        $user = auth()->user();
        if ($user->hasAnyRole(['super_admin', 'admin'])) return $data;

        $targetWorkspace = config('geoserver.workspace');
        $layerName = str_replace($targetWorkspace . ':', '', $layerId);

        $layerAssignment = $user->layers()->where('name', $layerName)->first();

        if (!$layerAssignment) return [];

        $allowed = $layerAssignment->pivot->allowed_columns;
        if (is_string($allowed)) {
            $allowed = json_decode($allowed, true);
        }

        $mandatoryColumns = ['id', 'gid', 'lat', 'lng', 'min_lat', 'min_lng', 'max_lat', 'max_lng'];
        $finalAllowed = array_merge($allowed ?? [], $mandatoryColumns);

        return array_intersect_key($data, array_flip($finalAllowed));
    }

    public function getViewData(): array
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            $layers = Layer::where('is_published', true)->orderBy('name')->get();
        } else {
            $layers = $user->layers()->where('is_published', true)->orderBy('name')->get();
        }

        return [
            'basemaps' => Basemap::where('is_active', true)->get(),
            'serverLayers' => $layers->map(fn ($ly) => [
                'id'    => $ly->workspace . ':' . $ly->name,
                'name'  => $ly->name,
                'title' => $ly->title,
            ]),
            'isAdmin' => $user->hasAnyRole(['super_admin', 'admin']),
        ];
    }

    private function getValidTableName($layerId)
    {
        if (!$layerId) return null;
        $targetWorkspace = config('geoserver.workspace');
        $tableName = str_replace($targetWorkspace . ':', '', $layerId);
        $isValid = Layer::where('name', $tableName)->where('is_published', true)->exists();
        return $isValid ? $tableName : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refreshCache')
                ->label('Refresh Cache')
                ->color('gray')
                ->icon('heroicon-m-arrow-path')
                ->action(function () {
                    $targetWorkspace = config('geoserver.workspace');
                    Cache::forget('map_monitor_layers_' . $targetWorkspace);
                    Cache::forget('map_monitor_layers');
                    \App\Models\User::select('id')->each(function ($user) use ($targetWorkspace) {
                        Cache::forget('geoserver_layers_frontend_' . $targetWorkspace . '_' . $user->id);
                        Cache::forget('geoserver_layers_frontend_v2_' . $targetWorkspace . '_' . $user->id);
                    });
                    Cache::forget('geoserver_layers_frontend_' . $targetWorkspace . '_guest');
                    Cache::forget('geoserver_layers_frontend_v2_' . $targetWorkspace . '_guest');
                    Notification::make()->title('Cache Diperbarui')->success()->send();
                })
        ];
    }
}
