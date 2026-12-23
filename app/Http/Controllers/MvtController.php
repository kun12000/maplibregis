<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\MapLayerService;
use App\Services\CqlFilterService;

class MvtController extends Controller
{
    protected $layerService;
    protected $cqlService;

    public function __construct(MapLayerService $layerService, CqlFilterService $cqlService)
    {
        $this->layerService = $layerService;
        $this->cqlService = $cqlService;
    }

    public function tile(Request $request, string $layer, int $z, int $x, int $y)
    {
        $z = max(0, min(22, $z));
        $max = pow(2, $z) - 1;
        if ($x < 0 || $y < 0 || $x > $max || $y > $max) {
            return $this->emptyTile();
        }

        $tableName = $this->layerService->getTableName($layer);
        $layerRow = $this->layerService->getPublishedLayerByName($tableName);
        if (!$layerRow) {
            return $this->emptyTile();
        }

        $user = auth()->user();
        if (!$this->layerService->userCanAccessLayer($layerRow, $user)) {
            return $this->emptyTile(false);
        }

        if ($request->hasSession()) {
            $request->session()->save();
        }

        $isPublic = (bool) $layerRow->is_public;
        $cql = $request->query('cql_filter', '');
        $cacheKey = $this->tileCacheKey($tableName, $z, $x, $y, $cql);
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return $this->tileResponse($cached, 'HIT', $isPublic);
        }

        try {
            $geomInfo = DB::selectOne(
                "SELECT f_geometry_column FROM geometry_columns WHERE f_table_schema = 'public' AND f_table_name = ?",
                [$tableName]
            );
        } catch (\Exception $e) {
            $geomInfo = null;
        }
        $geomCol = $geomInfo ? $geomInfo->f_geometry_column : (Schema::hasColumn($tableName, 'geom') ? 'geom' : (Schema::hasColumn($tableName, 'geometry') ? 'geometry' : null));
        if (!$geomCol) {
            return $this->emptyTile($isPublic);
        }

        $idCol = Schema::hasColumn($tableName, 'gid') ? 'gid' : (Schema::hasColumn($tableName, 'id') ? 'id' : null);
        if (!$idCol) {
            return $this->emptyTile($isPublic);
        }

        $filterQuery = DB::table($tableName);
        if (!empty($cql)) {
            $dbColumns = Schema::getColumnListing($tableName);
            $allowedCols = $this->layerService->getAllowedColumns($tableName, $user);
            $filterableColumns = in_array('*', ($allowedCols ?? []), true)
                ? $dbColumns
                : array_values(array_intersect($dbColumns, $allowedCols ?? []));
            $this->cqlService->applyToQuery($filterQuery, $cql, $filterableColumns);
        }
        $baseSql = $filterQuery->toSql();
        $bindings = $filterQuery->getBindings();
        $extraWhere = '';
        if (preg_match('/ where (.*)$/is', $baseSql, $m)) {
            $extraWhere = ' AND (' . $m[1] . ')';
        }

        $sql = "SELECT ST_AsMVT(q, ?, 4096, 'geom') AS mvt FROM (
            SELECT \"{$idCol}\" AS \"__fid\",
                   ST_AsMVTGeom(ST_Transform(\"{$geomCol}\", 3857), ST_TileEnvelope(?, ?, ?), 4096, 64, true) AS geom
            FROM \"{$tableName}\"
            WHERE \"{$geomCol}\" IS NOT NULL
              AND ST_Intersects(\"{$geomCol}\", ST_Transform(ST_TileEnvelope(?, ?, ?), 4326))
              {$extraWhere}
        ) q WHERE q.geom IS NOT NULL";

        $params = array_merge(
            [$tableName],
            [$z, $x, $y],
            [$z, $x, $y],
            $bindings
        );

        try {
            $result = DB::selectOne($sql, $params);
            $mvt = '';
            if ($result && $result->mvt !== null) {
                $mvt = is_resource($result->mvt) ? stream_get_contents($result->mvt) : (string) $result->mvt;
            }
        } catch (\Exception $e) {
            report($e);
            return $this->emptyTile($isPublic);
        }

        Cache::put($cacheKey, $mvt, now()->addHours(6));

        return $this->tileResponse($mvt, 'MISS', $isPublic);
    }

    protected function tileCacheKey(string $tableName, int $z, int $x, int $y, string $cql): string
    {
        $cqlHash = $cql !== '' ? md5($cql) : 'nocql';
        $version = Cache::get($this->tileVersionKey($tableName), 1);
        return "mvt:v{$version}:{$tableName}:{$z}:{$x}:{$y}:{$cqlHash}";
    }

    protected function tileVersionKey(string $tableName): string
    {
        return "mvt:ver:{$tableName}";
    }

    public static function bustTileCache(string $tableName): void
    {
        $key = "mvt:ver:{$tableName}";
        $version = (int) Cache::get($key, 1);
        Cache::forever($key, $version + 1);
    }

    protected function tileResponse(string $mvt, string $cacheState, bool $isPublic = true)
    {
        $cacheControl = $isPublic ? 'public, max-age=300' : 'private, max-age=300';

        return response($mvt, 200)
            ->header('Content-Type', 'application/vnd.mapbox-vector-tile')
            ->header('Cache-Control', $cacheControl)
            ->header('X-MVT-Cache', $cacheState);
    }

    protected function emptyTile(bool $isPublic = true)
    {
        $cacheControl = $isPublic ? 'public, max-age=60' : 'private, max-age=60';

        return response('', 200)
            ->header('Content-Type', 'application/vnd.mapbox-vector-tile')
            ->header('Cache-Control', $cacheControl);
    }
}