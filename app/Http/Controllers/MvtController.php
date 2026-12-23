<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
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
        $layerRow = $this->layerService->getLayerByName($tableName);
        if (!$layerRow) {
            return $this->emptyTile();
        }

        $geomInfo = DB::selectOne(
            "SELECT f_geometry_column FROM geometry_columns WHERE f_table_schema = 'public' AND f_table_name = ?",
            [$tableName]
        );
        if (!$geomInfo) {
            return $this->emptyTile();
        }
        $geomCol = $geomInfo->f_geometry_column;

        $idCol = Schema::hasColumn($tableName, 'gid') ? 'gid' : (Schema::hasColumn($tableName, 'id') ? 'id' : null);
        if (!$idCol) {
            return $this->emptyTile();
        }

        $cql = $request->query('cql_filter', '');
        $filterQuery = DB::table($tableName);
        if (!empty($cql)) {
            $this->cqlService->applyToQuery($filterQuery, $cql, Schema::getColumnListing($tableName));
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
            return $this->emptyTile();
        }

        return response($mvt, 200)
            ->header('Content-Type', 'application/vnd.mapbox-vector-tile')
            ->header('Cache-Control', 'public, max-age=300');
    }

    protected function emptyTile()
    {
        return response('', 200)
            ->header('Content-Type', 'application/vnd.mapbox-vector-tile')
            ->header('Cache-Control', 'public, max-age=60');
    }
}
