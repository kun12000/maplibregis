<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LayerResource\Pages;
use App\Models\Layer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Filament\Notifications\Notification;

class LayerResource extends Resource
{
    protected static ?string $model = Layer::class;

    protected static ?string $navigationIcon = 'heroicon-o-circle-stack';
    protected static ?string $navigationGroup = 'GIS Management';
    protected static ?string $modelLabel = 'Layer';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Layer')
                    ->description('Pastikan tabel sudah tersedia di database PostgreSQL/PostGIS Anda.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Nama Tabel (di PostGIS)')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->placeholder('contoh: well_indonesia'),

                        Forms\Components\TextInput::make('title')
                            ->label('Judul Layer (Tampil di Web)')
                            ->required()
                            ->placeholder('contoh: Titik Sumur Indonesia'),

                        Forms\Components\TextInput::make('project')
                            ->label('Nama Project')
                            ->placeholder('contoh: Serpang')
                            ->helperText('Kelompokkan beberapa layer ke dalam satu nama project / folder.')
                            ->nullable(),

                        Forms\Components\Textarea::make('abstract')
                            ->label('Deskripsi / Abstrak')
                            ->columnSpanFull(),
                    ])->columns(2),

                Forms\Components\Section::make('Konfigurasi GeoServer')
                    ->schema([
                        Forms\Components\TextInput::make('workspace')
                            ->label('Workspace')
                            ->default(config('geoserver.workspace', 'webgis'))
                            ->required(),

                        Forms\Components\TextInput::make('datastore')
                            ->label('DataStore PostGIS')
                            ->default('geodb_postgis')
                            ->required(),
                    ])->columns(2),

                Forms\Components\Section::make('Visibilitas')
                    ->schema([
                        Forms\Components\Toggle::make('is_public')
                            ->label('Layer Publik (dapat dilihat tanpa login)')
                            ->helperText('Jika aktif, layer ini muncul di peta untuk pengunjung yang belum login.')
                            ->default(false),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Judul Layer')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('project')
                    ->label('Project')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Tabel')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\IconColumn::make('is_published')
                    ->label('Status')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle'),

                Tables\Columns\IconColumn::make('is_public')
                    ->label('Publik')
                    ->boolean()
                    ->trueIcon('heroicon-o-globe-alt')
                    ->falseIcon('heroicon-o-lock-closed')
                    ->trueColor('success')
                    ->falseColor('gray'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),

                Tables\Actions\Action::make('publish')
                    ->label('Publish')
                    ->icon('heroicon-o-cloud-arrow-up')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn () => auth()->user()->hasRole('super_admin'))
                    ->hidden(fn (Layer $record) => $record->is_published)
                    ->action(fn (Layer $record) => static::setPublished($record, true)),

                Tables\Actions\Action::make('unpublish')
                    ->label('Unpublish')
                    ->icon('heroicon-o-cloud-arrow-down')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn () => auth()->user()->hasRole('super_admin'))
                    ->hidden(fn (Layer $record) => ! $record->is_published)
                    ->action(fn (Layer $record) => static::setPublished($record, false)),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListLayers::route('/'),
            'create' => Pages\CreateLayer::route('/create'),
            'edit'   => Pages\EditLayer::route('/{record}/edit'),
        ];
    }

    // â”€â”€â”€ Private Helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    private static function setPublished(Layer $record, bool $published): void
    {
        $record->update(['is_published' => $published]);
        static::clearLayerCaches($record);

        Notification::make()
            ->title($published ? 'Layer dipublish' : 'Layer di-unpublish')
            ->success()
            ->send();
    }

    private static function clearLayerCaches(Layer $record): void
    {
        $workspace = $record->workspace ?? config('geoserver.workspace', 'webgis');
        $bases = [
            'geoserver_layers_frontend_' . $workspace,
            'geoserver_layers_frontend_v2_' . $workspace,
            'geoserver_layers_filament_v2_' . $workspace,
            'geoserver_layers_filament_' . $workspace,
        ];

        foreach ($bases as $base) {
            Cache::forget($base . '_guest');
            \App\Models\User::select('id')->each(function ($user) use ($base) {
                Cache::forget($base . '_' . $user->id);
            });
            Cache::forget($base);
        }

        Cache::forget('map_monitor_layers');
        \App\Http\Controllers\MvtController::bustTileCache($record->name);
    }
}