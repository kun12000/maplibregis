<?php

namespace App\Services;

use App\Models\Layer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MapLayerService
{
    protected $cqlService;

    public function __construct(CqlFilterService $cqlService)
    {
        $this->cqlService = $cqlService;
    }

    public function getTableName(string $layerId): string
    {
        $workspace = config('map.workspace', 'webgis');
        return str_replace($workspace . ':', '', $layerId);
    }

    public function getLayerByName(string $tableName)
    {
        return Layer::where('name', $tableName)->first();
    }

    public function getPublishedLayerByName(string $tableName)
    {
        return Layer::where('name', $tableName)->where('is_published', true)->first();
    }

    /**
     * Aturan akses layer yang dipakai bersama oleh tile, get-feature, dan halaman admin.
     * Admin/super_admin: semua layer. Selain itu: is_public, layer_user, atau allowed_viewers.
     */
    public function userCanAccessLayer($layer, $user): bool
    {
        if (!$layer) {
            return false;
        }
        if ($user && $user->hasAnyRole(['super_admin', 'admin'])) {
            return true;
        }
        if ($layer->is_public) {
            return true;
        }
        if (!$user) {
            return false;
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

    public function getAllowedColumns(string $tableName, $user): ?array
    {
        $layer = $this->getPublishedLayerByName($tableName);
        if (!$layer) return null;

        if (!$user) {
            return $layer->is_public ? ['gid', 'id', 'lat', 'lng'] : null;
        }

        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return ['*'];
        }

        $pivot = DB::table('layer_user')
            ->where('user_id', $user->id)
            ->where('layer_id', $layer->id)
            ->first();

        $isAllowedViewer = false;
        $viewers = $layer->allowed_viewers ?? [];
        if (is_string($viewers)) {
            $decoded = json_decode($viewers, true);
            $viewers = is_array($decoded) ? $decoded : [];
        }
        if (is_array($viewers)) {
            $isAllowedViewer = in_array($user->id, $viewers) || in_array((string) $user->id, $viewers, true);
        }

        if (!$layer->is_public && !$pivot && !$isAllowedViewer) {
            return null;
        }

        if (!$pivot || !$pivot->allowed_columns) {
            return ['gid', 'id', 'lat', 'lng'];
        }

        $allowed = json_decode($pivot->allowed_columns, true);
        $technicalFields = ['gid', 'id', 'lat', 'lng', 'min_lat', 'min_lng', 'max_lat', 'max_lng', 'geom', 'geometry'];

        return array_unique(array_merge($allowed, $technicalFields));
    }

    public function buildQuery(string $layerId, ?string $cqlFilter, ?string $search, $user, array &$outMeta = [])
    {
        $tableName = $this->getTableName($layerId);
        $allowedCols = $this->getAllowedColumns($tableName, $user);

        if (!$allowedCols) {
            return null; // Unauthorized
        }

        $dbColumns = Schema::getColumnListing($tableName);

        if (in_array('*', $allowedCols)) {
            $selectCols = array_filter($dbColumns, fn($col) =>
                !in_array(strtolower($col), ['geom', 'geometry', 'shape'])
            );
        } else {
            $selectCols = array_intersect($dbColumns, $allowedCols);
        }

        $query = DB::table($tableName)->select($selectCols);

        if (!empty($cqlFilter)) {
            $filterableColumns = in_array('*', $allowedCols, true)
                ? $dbColumns
                : array_values(array_intersect($dbColumns, $allowedCols));
            $this->cqlService->applyToQuery($query, $cqlFilter, $filterableColumns);
        }

        if (!empty($search)) {
            $query->where(function ($q) use ($selectCols, $search) {
                foreach ($selectCols as $col) {
                    $q->orWhereRaw("CAST(\"$col\" AS TEXT) ILIKE ?", ['%' . $search . '%']);
                }
            });
        }

        $idCol = in_array('gid', $dbColumns) ? 'gid' : (in_array('id', $dbColumns) ? 'id' : null);

        $outMeta = [
            'tableName' => $tableName,
            'dbColumns' => $dbColumns,
            'allowedCols' => $allowedCols,
            'selectCols' => $selectCols,
            'idCol' => $idCol
        ];

        return $query;
    }
}
