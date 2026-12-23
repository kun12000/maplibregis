<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Layer extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'title',
        'project',
        'workspace',
        'datastore',
        'is_published',
        'is_public',
        'abstract',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'is_public'    => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $layer): void {
            if (blank($layer->workspace)) {
                $layer->workspace = config('map.workspace', 'webgis');
            }
            if (blank($layer->datastore)) {
                $layer->datastore = 'geodb_postgis';
            }
        });
    }

    public function users()
    {
        return $this->belongsToMany(User::class)
                    ->withPivot('allowed_columns')
                    ->withTimestamps();
    }
}