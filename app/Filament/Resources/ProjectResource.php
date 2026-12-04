<?php

namespace App\Filament\Resources;

use App\Domain\Site\Models\Project;
use App\Filament\Localized;
use App\Filament\Resources\ProjectResource\Pages;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = 'Konten';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Proyek';

    protected static ?string $pluralModelLabel = 'Proyek';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->schema([
                Localized::tabs(fn ($l, $primary) => [
                    Localized::title('title', $l, $primary),
                    Localized::excerpt($l),
                    RichEditor::make("body.{$l}")->label('Cerita proyek'),
                ]),
            ]),
            Section::make()->columnSpan(1)->schema([
                Localized::publicLink('/proyek'),
                TextInput::make('client')->label('Klien / RS'),
                TextInput::make('location')->label('Lokasi'),
                TextInput::make('year')->label('Tahun')->numeric()->minValue(1990)->maxValue(2100)->default((int) date('Y')),
                Toggle::make('is_published')->label('Tampilkan')->default(true),
                SpatieMediaLibraryFileUpload::make('images')->label('Foto')->collection('images')->multiple()->reorderable()->image()->maxSize(6144),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')->defaultSort('sort')
            ->columns([
                SpatieMediaLibraryImageColumn::make('images')->label('')->collection('images')->conversion('thumb')->limit(1),
                Localized::column('title', 'Judul'),
                TextColumn::make('client')->label('Klien')->searchable(),
                TextColumn::make('year')->label('Tahun')->sortable(),
                ToggleColumn::make('is_published')->label('Tampil'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProjects::route('/'),
            'create' => Pages\CreateProject::route('/create'),
            'edit' => Pages\EditProject::route('/{record}/edit'),
        ];
    }
}
