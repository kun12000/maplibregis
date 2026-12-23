<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rows = [
            [
                'name' => 'Esri World Imagery',
                'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                'thumbnail' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/4/6/12',
                'is_active' => true,
                'order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Esri Topographic',
                'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}',
                'thumbnail' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/4/6/12',
                'is_active' => true,
                'order' => 11,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'OpenTopoMap',
                'url' => 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
                'thumbnail' => 'https://tile.opentopomap.org/4/12/6.png',
                'is_active' => true,
                'order' => 12,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Carto Light',
                'url' => 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png',
                'thumbnail' => 'https://a.basemaps.cartocdn.com/light_all/4/12/6.png',
                'is_active' => true,
                'order' => 13,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($rows as $row) {
            $exists = DB::table('basemaps')->where('name', $row['name'])->exists();
            if (!$exists) {
                DB::table('basemaps')->insert($row);
            }
        }
    }

    public function down(): void
    {
        DB::table('basemaps')->whereIn('name', [
            'Esri World Imagery',
            'Esri Topographic',
            'OpenTopoMap',
            'Carto Light',
        ])->delete();
    }
};
