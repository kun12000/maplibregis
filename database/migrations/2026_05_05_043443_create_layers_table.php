<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('layers', function (Blueprint $table) {
            $table->id();
            // Nama tabel asli di PostGIS (misal: jalan_utama)
            $table->string('name')->unique(); 
            // Nama yang akan tampil di web / sidebar (misal: Jaringan Jalan Utama)
            $table->string('title'); 
            // Workspace peta (default: webgis)
            $table->string('workspace')->default('webgis'); 
            // Nama datastore PostGIS
            $table->string('datastore'); 
            // Status publish layer
            $table->boolean('is_published')->default(false); 
            $table->text('abstract')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('layers');
    }
};