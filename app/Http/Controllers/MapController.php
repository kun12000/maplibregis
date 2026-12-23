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
     * Proxy WFS-T: Update data atribut (Hanya Admin)
     */
    public function updateWfs(UpdateWfsRequest $request)
    {
        try {
            $validated = $request->validated();

            $baseUrl   = rtrim(config('geoserver.url'), '/');
            $workspace = config('geoserver.workspace');
            $user      = config('geoserver.user');
            $pass      = config('geoserver.pass');

            $geoserverWfsUrl = $baseUrl . '/' . $workspace . '/ows';
            $val = htmlspecialchars($validated['value']);

            $wfstBody = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<wfs:Transaction service="WFS" version="1.1.0" 
    xmlns:wfs="http://www.opengis.net/wfs" 
    xmlns:ogc="http://www.opengis.net/ogc">
    <wfs:Update typeName="{$validated['layerId']}">
        <wfs:Property>
            <wfs:Name>{$validated['column']}</wfs:Name>
            <wfs:Value>{$val}</wfs:Value>
        </wfs:Property>
        <ogc:Filter>
            <ogc:FeatureId fid="{$validated['featureId']}"/>
        </ogc:Filter>
    </wfs:Update>
</wfs:Transaction>
XML;

            $response = Http::withBasicAuth($user, $pass)
                ->withBody($wfstBody, 'text/xml')
                ->post($geoserverWfsUrl);

            if ($response->successful() && !str_contains($response->body(), 'ExceptionReport')) {
                MvtController::bustTileCache($this->layerService->getTableName($validated['layerId']));
                return response()->json(['status' => 'success']);
            }

            return response()->json(['status' => 'error', 'message' => 'GeoServer WFS-T Error'], 500);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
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
        $layer = $this->layerService->getLayerByName($tableName);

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
     * Proxy: WMS GetMap dari GeoServer (tile gambar layer di peta)
     * Mencegah eksposur URL GeoServer langsung ke browser.
     */
    public function proxyWmsTile(Request $request)
    {
        $baseUrl   = rtrim(config('geoserver.url'), '/');
        $workspace = config('geoserver.workspace');
        $gsUser    = config('geoserver.user');
        $gsPass    = config('geoserver.pass');

        $params = $request->query();
        unset($params['_t']);

        try {
            $response = Http::withBasicAuth($gsUser, $gsPass)
                ->timeout(15)
                ->get($baseUrl . '/' . $workspace . '/wms', $params);

            if ($response->failed()) {
                return response()->json(['error' => 'GeoServer WMS error'], 502);
            }

            $contentType = $response->header('Content-Type') ?: 'image/png';

            if (!str_starts_with($contentType, 'image/')) {
                return response()->json([
                    'error'  => 'GeoServer WMS error',
                    'detail' => str($response->body())->limit(500),
                ], 502);
            }

            return response($response->body(), 200)
                ->header('Content-Type', $contentType)
                ->header('Cache-Control', 'public, max-age=3600');
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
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
     * Proxy: WFS GetFeature dari GeoServer (Geometri fitur untuk zoom/popup)
     * Mencegah eksposur URL GeoServer dan mem-bypass column-level ACL.
     */
    public function proxyGetFeature(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $featureId = $request->query('featureId', '');

        $baseUrl   = rtrim(config('geoserver.url'), '/');
        $workspace = config('geoserver.workspace');
        $gsUser    = config('geoserver.user');
        $gsPass    = config('geoserver.pass');

        $params = [
            'service'      => 'WFS',
            'version'      => '1.0.0',
            'request'      => 'GetFeature',
            'typeName'     => $layerId,
            'featureID'    => $featureId,
            'outputFormat' => 'application/json',
        ];

        try {
            $response = Http::withBasicAuth($gsUser, $gsPass)
                ->timeout(10)
                ->get($baseUrl . '/' . $workspace . '/ows', $params);

            if ($response->failed()) {
                return response()->json(['features' => []], 200);
            }

            return response()->json($response->json());
        } catch (\Exception $e) {
            return response()->json(['features' => []], 200);
        }
    }

    /**
     * API: Mengambil bounding box (extent) layer dari PostGIS
     * Digunakan untuk fitur "Zoom to Layer" di frontend.
     */
    public function getLayerBounds(Request $request)
    {
        $layerId   = $request->query('layer', '');
        $tableName = $this->layerService->getTableName($layerId);
        $layer     = $this->layerService->getLayerByName($tableName);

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