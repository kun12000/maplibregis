<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\Layer;
use App\Services\MapLayerService;
use App\Services\CqlFilterService;
use App\Services\ExportService;
use App\Http\Requests\UpdateWfsRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MapController extends Controller
{
    protected $layerService;
    protected $cqlService;
    protected $exportService;

    public function __construct(MapLayerService $layerService, CqlFilterService $cqlService, ExportService $exportService)
    {
        $this->layerService = $layerService;
        $this->cqlService = $cqlService;
        $this->exportService = $exportService;
    }

    public function index()
    {
        return view('frontend.map');
    }

    /**
     * API: Mengambil data tabel (Attribute Table)
     */
    public function getTableData(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $search    = $request->query('search', '');
        $page      = $request->query('page', 1);
        $cqlFilter = $request->query('cql_filter', '');
        $user      = auth()->user();

        $meta = [];
        $query = $this->layerService->buildQuery($layerId, $cqlFilter, $search, $user, $meta);

        if (!$query) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $query->addSelect(DB::raw("ST_X(ST_Centroid(geom)) as lng, ST_Y(ST_Centroid(geom)) as lat"));

        if ($meta['idCol']) {
            $query->orderBy($meta['idCol'], 'asc');
        }

        $data = $query->paginate(50, ['*'], 'page', $page);

        return response()->json([
            'items'    => $data->items(),
            'total'    => $data->total(),
            'lastPage' => $data->lastPage(),
        ]);
    }

    /**
     * API: Mengambil detail 1 baris (Popup/Identifikasi)
     */
    public function getFeatureById(Request $request)
    {
        $layerId = $request->query('layer', '');
        $id      = $request->query('id', '');
        $user    = auth()->user();

        $tableName = $this->layerService->getTableName($layerId);
        $allowedCols = $this->layerService->getAllowedColumns($tableName, $user);

        if (!$allowedCols) {
            return response()->json(null, 403);
        }

        $dbColumns  = Schema::getColumnListing($tableName);
        $selectCols = in_array('*', $allowedCols)
            ? array_filter($dbColumns, fn($c) => !in_array(strtolower($c), ['geom', 'geometry']))
            : array_intersect($dbColumns, $allowedCols);

        $idCol = in_array('gid', $dbColumns) ? 'gid' : (in_array('id', $dbColumns) ? 'id' : 'id');

        $data = DB::table($tableName)
            ->select($selectCols)
            ->addSelect(DB::raw("ST_X(ST_Centroid(geom)) as lng, ST_Y(ST_Centroid(geom)) as lat"))
            ->where($idCol, $id)
            ->first();

        return response()->json($data);
    }

    /**
     * Update data atribut langsung lewat query builder (Hanya Admin)
     */
    public function updateWfs(UpdateWfsRequest $request)
    {
        $validated = $request->validated();

        $tableName = $this->layerService->getTableName($validated['layerId']);
        $layer = $this->layerService->getPublishedLayerByName($tableName);
        if (!$layer) {
            return response()->json(['status' => 'error', 'message' => 'Layer tidak terdaftar.'], 404);
        }

        $dbColumns = Schema::getColumnListing($tableName);
        $column = $validated['column'];
        if (!in_array($column, $dbColumns, true)) {
            return response()->json(['status' => 'error', 'message' => 'Kolom tidak valid untuk tabel ini.'], 422);
        }

        $forbidden = ['gid', 'id', 'geom', 'geometry', 'shape', 'the_geom'];
        foreach ($dbColumns as $dbCol) {
            if (in_array(strtolower($dbCol), ['geom', 'geometry', 'shape', 'the_geom']) && strcasecmp($dbCol, $column) === 0) {
                $forbidden[] = $column;
            }
        }
        if (in_array(strtolower($column), array_map('strtolower', $forbidden), true)) {
            return response()->json(['status' => 'error', 'message' => 'Kolom ini tidak boleh diubah.'], 422);
        }

        $featureId = (string) $validated['featureId'];
        if (str_contains($featureId, '.')) {
            $parts = explode('.', $featureId);
            $featureId = end($parts);
        }

        $idCol = in_array('gid', $dbColumns) ? 'gid' : (in_array('id', $dbColumns) ? 'id' : null);
        if (!$idCol) {
            return response()->json(['status' => 'error', 'message' => 'Tabel tidak memiliki kolom ID.'], 422);
        }

        $cast = $this->castValueForColumn($tableName, $column, $validated['value']);
        if (!$cast['ok']) {
            return response()->json(['status' => 'error', 'message' => $cast['message']], 422);
        }

        try {
            $affected = DB::table($tableName)
                ->where($idCol, $featureId)
                ->update([$column => $cast['value']]);

            if ($affected === 0) {
                return response()->json(['status' => 'error', 'message' => 'Tidak ada baris yang berubah.'], 404);
            }

            MvtController::bustTileCache($tableName);

            return response()->json(['status' => 'success']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['status' => 'error', 'message' => 'Nilai tidak cocok dengan tipe kolom.'], 422);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    private function castValueForColumn(string $tableName, string $column, $value): array
    {
        $type = strtolower((string) Schema::getColumnType($tableName, $column));
        $raw = is_scalar($value) ? (string) $value : '';

        if (in_array($type, ['integer', 'bigint', 'smallint', 'int', 'int2', 'int4', 'int8', 'serial', 'bigserial'], true)) {
            if (filter_var($raw, FILTER_VALIDATE_INT) === false) {
                return ['ok' => false, 'message' => "Nilai '{$raw}' bukan bilangan bulat untuk kolom {$column}."];
            }
            return ['ok' => true, 'value' => (int) $raw];
        }

        if (in_array($type, ['float', 'double', 'real', 'decimal', 'numeric', 'float4', 'float8'], true)) {
            if (!is_numeric($raw)) {
                return ['ok' => false, 'message' => "Nilai '{$raw}' bukan angka untuk kolom {$column}."];
            }
            return ['ok' => true, 'value' => (float) $raw];
        }

        if (in_array($type, ['boolean', 'bool'], true)) {
            $bool = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($bool === null) {
                return ['ok' => false, 'message' => "Nilai '{$raw}' bukan boolean untuk kolom {$column}."];
            }
            return ['ok' => true, 'value' => $bool];
        }

        if (in_array($type, ['date', 'datetime', 'timestamp', 'timestamp without time zone', 'timestamp with time zone'], true)) {
            try {
                return ['ok' => true, 'value' => \Carbon\Carbon::parse($raw)->format('Y-m-d H:i:s')];
            } catch (\Exception $e) {
                return ['ok' => false, 'message' => "Nilai '{$raw}' bukan tanggal yang valid untuk kolom {$column}."];
            }
        }

        if (in_array($type, ['array', 'json', 'jsonb'], true)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return ['ok' => false, 'message' => "Nilai bukan JSON yang valid untuk kolom {$column}."];
            }
            return ['ok' => true, 'value' => json_encode($decoded)];
        }

        return ['ok' => true, 'value' => $raw];
    }

    /**
     * Export CSV (Sesuai Izin Atribut)
     */
    public function exportData(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $search    = $request->query('search', '');
        $cqlFilter = $request->query('cql_filter', '');
        $user      = auth()->user();

        $meta = [];
        $query = $this->layerService->buildQuery($layerId, $cqlFilter, $search, $user, $meta);

        if (!$query) {
            abort(403);
        }

        $fileName = $meta['tableName'] . '_export_' . date('Ymd_His') . '.csv';

        return $this->exportService->exportToCsv($query, $meta['selectCols'], $fileName);
    }

    public function exportGeoJson(Request $request)
    {
        set_time_limit(0);
        
        $layerId   = $request->query('layer', '');
        $search    = $request->query('search', '');
        $cqlFilter = $request->query('cql_filter', '');
        $user      = auth()->user();

        $meta = [];
        $query = $this->layerService->buildQuery($layerId, $cqlFilter, $search, $user, $meta);

        if (!$query) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $geomCol = collect($meta['dbColumns'])->first(fn($c) => in_array(strtolower($c), ['geom', 'geometry', 'shape']));
        if (!$geomCol) {
            return response()->json(['error' => 'Table does not contain spatial geometry data'], 400);
        }

        $fileName = $meta['tableName'] . '_' . date('Ymd_His') . '.geojson';

        return $this->exportService->exportToGeoJson($query, $meta['selectCols'], $meta['dbColumns'], $fileName);
    }

    /**
     * API: Menormalisasi CQL Filter agar nama kolom sesuai dengan database (case-insensitive)
     * Digunakan oleh frontend sebelum mengirim CQL ke GeoServer WMS.
     */
    public function normalizeCql(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $cqlFilter = $request->query('cql_filter', '');

        $tableName = $this->layerService->getTableName($layerId);
        $layer = $this->layerService->getPublishedLayerByName($tableName);

        if (!$layer) {
            return response()->json(['cql_filter' => $cqlFilter]);
        }

        $dbColumns = Schema::getColumnListing($tableName);

        if (empty($dbColumns)) {
            return response()->json(['cql_filter' => $cqlFilter]);
        }

        $normalized = $this->cqlService->normalize($cqlFilter, $dbColumns);

        return response()->json(['cql_filter' => $normalized]);
    }


    /**
     * Proxy: GetFeatureInfo dari GeoServer (Identifikasi fitur klik peta)
     * Mencegah eksposur URL GeoServer langsung ke browser.
     */
    public function proxyIdentify(Request $request)
    {
        $layerId = $request->query('layer', '');
        $lng = $request->query('lng');
        $lat = $request->query('lat');
        $user = auth()->user();

        $tableName = $this->layerService->getTableName($layerId);
        $allowedCols = $this->layerService->getAllowedColumns($tableName, $user);
        if (!$allowedCols) {
            return response()->json(['features' => []], 200);
        }

        $dbColumns = Schema::getColumnListing($tableName);
        $selectCols = in_array('*', $allowedCols)
            ? array_filter($dbColumns, fn($c) => !in_array(strtolower($c), ['geom', 'geometry', 'shape']))
            : array_intersect($dbColumns, $allowedCols);
        $idCol = in_array('gid', $dbColumns) ? 'gid' : (in_array('id', $dbColumns) ? 'id' : null);

        $geomInfo = DB::selectOne("SELECT f_geometry_column FROM geometry_columns WHERE f_table_schema='public' AND f_table_name = ?", [$tableName]);
        if (!$geomInfo) return response()->json(['features' => []], 200);
        $geomCol = $geomInfo->f_geometry_column;

        try {
            $query = DB::table($tableName)->select($selectCols);
            if ($idCol && !in_array($idCol, $selectCols)) $query->addSelect($idCol);
            $query->whereRaw("ST_DWithin(ST_Transform(\"{$geomCol}\", 3857), ST_Transform(ST_SetSRID(ST_Point(?, ?), 4326), 3857), 15)", [(float)$lng, (float)$lat]);
            $row = $query->limit(1)->first();
            if (!$row) return response()->json(['features' => []], 200);
            $props = (array) $row;
            $fid = $idCol && isset($props[$idCol]) ? $props[$idCol] : null;
            return response()->json([
                'features' => [[
                    'type' => 'Feature',
                    'id' => $fid,
                    'properties' => $props,
                ]]
            ]);
        } catch (\Exception $e) {
            return response()->json(['features' => []], 200);
        }
    }

    /**
     * Ambil fitur tunggal (GeoJSON) langsung dari PostGIS untuk highlight/popup.
     */
    public function proxyGetFeature(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $featureId = (string) $request->query('featureId', '');
        $user      = auth()->user();

        $tableName = $this->layerService->getTableName($layerId);
        $layer     = $this->layerService->getPublishedLayerByName($tableName);

        if (!$layer || !$this->userCanAccessLayer($layer, $user)) {
            return response()->json(['type' => 'FeatureCollection', 'features' => []], 200);
        }

        $dbColumns = Schema::getColumnListing($tableName);
        $idCol = in_array('gid', $dbColumns) ? 'gid' : (in_array('id', $dbColumns) ? 'id' : null);
        if (!$idCol) {
            return response()->json(['type' => 'FeatureCollection', 'features' => []], 200);
        }

        $rawId = $featureId;
        if (str_contains($rawId, '.')) {
            $parts = explode('.', $rawId);
            $rawId = end($parts);
        }
        if ($rawId === '') {
            return response()->json(['type' => 'FeatureCollection', 'features' => []], 200);
        }

        $geomInfo = null;
        try {
            $geomInfo = DB::selectOne(
                "SELECT f_geometry_column, srid FROM geometry_columns WHERE f_table_schema = 'public' AND f_table_name = ?",
                [$tableName]
            );
        } catch (\Exception $e) {
            $geomInfo = null;
        }
        $geomCol = $geomInfo ? $geomInfo->f_geometry_column : (in_array('geom', $dbColumns) ? 'geom' : (in_array('geometry', $dbColumns) ? 'geometry' : null));
        if (!$geomCol) {
            return response()->json(['type' => 'FeatureCollection', 'features' => []], 200);
        }
        $srid = $geomInfo ? (int) $geomInfo->srid : null;

        $allowedCols = $this->layerService->getAllowedColumns($tableName, $user);
        $selectCols = in_array('*', $allowedCols)
            ? array_values(array_filter($dbColumns, fn($c) => !in_array(strtolower($c), ['geom', 'geometry', 'shape'])))
            : array_values(array_intersect($dbColumns, $allowedCols));
        $selectCols = array_values(array_filter($selectCols, fn($c) => in_array($c, $dbColumns)));

        $geomExpr = ($srid && $srid !== 4326)
            ? "ST_AsGeoJSON(ST_Transform(\"{$geomCol}\", 4326)) as __geojson"
            : "ST_AsGeoJSON(\"{$geomCol}\") as __geojson";

        $query = DB::table($tableName)->select($selectCols)->addSelect(DB::raw($geomExpr));
        if (!in_array($idCol, $selectCols)) {
            $query->addSelect($idCol);
        }
        $row = $query->where($idCol, $rawId)->first();

        if (!$row) {
            return response()->json(['type' => 'FeatureCollection', 'features' => []], 200);
        }

        $props = (array) $row;
        $geojson = $props['__geojson'] ?? null;
        unset($props['__geojson']);

        $fid = $props[$idCol] ?? $rawId;

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'id' => $tableName . '.' . $fid,
                'geometry' => $geojson ? json_decode($geojson, true) : null,
                'properties' => $props,
            ]],
        ]);
    }

    private function userCanAccessLayer($layer, $user): bool
    {
        if (!$layer || !$user) {
            return false;
        }
        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }
        if ($layer->is_public) {
            return true;
        }

        $inPivot = DB::table('layer_user')
            ->where('user_id', $user->id)
            ->where('layer_id', $layer->id)
            ->exists();
        if ($inPivot) {
            return true;
        }

        $viewers = $layer->allowed_viewers ?? [];
        if (is_string($viewers)) {
            $decoded = json_decode($viewers, true);
            $viewers = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($viewers)) {
            $viewers = [];
        }

        return in_array($user->id, $viewers) || in_array((string) $user->id, $viewers, true);
    }

    /**
     * API: Mengambil bounding box (extent) layer dari PostGIS
     * Digunakan untuk fitur "Zoom to Layer" di frontend.
     */
    public function getLayerBounds(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $tableName = $this->layerService->getTableName($layerId);
        $layer     = $this->layerService->getPublishedLayerByName($tableName);

        if (!$layer) {
            return response()->json(['error' => 'Layer not found'], 404);
        }

        try {
            // ST_Transform memastikan hasilnya dalam EPSG:4326 (lon/lat)
            // meskipun data asli menggunakan CRS terproyeksi
            $result = DB::table($tableName)
                ->selectRaw('ST_Extent(ST_Transform(geom, 4326)) as extent')
                ->first();

            if ($result && $result->extent) {
                // Parse format: BOX(minx miny, maxx maxy)
                preg_match('/BOX\(([^ ]+) ([^,]+),([^ ]+) ([^)]+)\)/', $result->extent, $m);
                if (count($m) === 5) {
                    return response()->json([
                        'bbox' => [
                            'minx' => (float)$m[1],
                            'miny' => (float)$m[2],
                            'maxx' => (float)$m[3],
                            'maxy' => (float)$m[4],
                        ]
                    ]);
                }
            }

            return response()->json(['error' => 'Extent not available'], 404);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to compute extent'], 500);
        }
    }
}