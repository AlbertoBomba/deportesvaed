<?php

namespace App\Support;

use App\Models\CaseStudy;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Lunar\Admin\Support\Resources\BaseResource;

class CaseStudyResource extends BaseResource
{
    protected static ?string $model = CaseStudy::class;

    protected static ?string $permission = 'catalog:manage-products';

    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return Auth::guard('staff')->user()?->can('catalog:manage-products') ? Response::allow() : Response::deny();
    }

    public static function getLabel(): string
    {
        return 'Caso de éxito';
    }

    public static function getPluralLabel(): string
    {
        return 'Casos de éxito';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Contenido';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-newspaper';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(255)->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    if (! $get('slug')) {
                        $set('slug', Str::slug($state ?? ''));
                    }
                }),
            TextInput::make('slug')->label('Dirección de la entrada')->required()->maxLength(255)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->unique(ignoreRecord: true),
            Textarea::make('summary')->label('Resumen')->required()->maxLength(1000)->columnSpanFull(),
            FileUpload::make('cover_image')->label('Imagen de portada')->disk('public')->visibility('public')
                ->directory('case-studies')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(10240),
            RichEditor::make('body')->label('Texto del trabajo')->required()->maxLength(100000)->columnSpanFull()
                ->toolbarButtons(['bold', 'italic', 'h2', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
            FileUpload::make('images')->label('Galería de imágenes')->disk('public')->visibility('public')
                ->directory('case-studies')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->multiple()->reorderable()->maxFiles(20)->maxSize(10240)->columnSpanFull(),
            Repeater::make('videos')->label('Vídeos')->defaultItems(0)->maxItems(10)->columnSpanFull()->schema([
                Select::make('type')->label('Origen')->options(['link' => 'YouTube / Vimeo', 'upload' => 'Subir vídeo'])
                    ->default('link')->required()->live(),
                TextInput::make('url')->label('Enlace público de YouTube o Vimeo')->url()->maxLength(2048)
                    ->visible(fn (Get $get): bool => $get('type') === 'link')->required(fn (Get $get): bool => $get('type') === 'link')
                    ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_string($value) || VideoEmbed::url($value) === null) {
                            $fail('Introduce un enlace HTTPS válido de YouTube o Vimeo.');
                        }
                    }]),
                FileUpload::make('path')->label('Archivo de vídeo')->disk('public')->visibility('public')
                    ->directory('case-studies/videos')->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(10240)
                    ->helperText('MP4 o WebM, hasta 10 MB. Para vídeos mayores utiliza YouTube o Vimeo.')
                    ->visible(fn (Get $get): bool => $get('type') === 'upload')->required(fn (Get $get): bool => $get('type') === 'upload'),
            ]),
            Toggle::make('is_published')->label('Publicado')->default(false),
            DateTimePicker::make('published_at')->label('Fecha de publicación')->default(now())->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Título')->searchable()->wrap(),
            TextColumn::make('is_published')->label('Publicado')->formatStateUsing(fn (bool $state): string => $state ? 'Sí' : 'No'),
            TextColumn::make('published_at')->label('Publicación')->dateTime('d/m/Y H:i')->sortable(),
        ])->recordActions([EditAction::make(), DeleteAction::make()])->defaultSort('published_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCaseStudies::route('/')];
    }
}
