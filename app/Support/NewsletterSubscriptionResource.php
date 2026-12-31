<?php

namespace App\Support;

use App\Models\NewsletterSubscription;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Lunar\Admin\Support\Resources\BaseResource;

class NewsletterSubscriptionResource extends BaseResource
{
    protected static ?string $model = NewsletterSubscription::class;

    protected static ?string $permission = 'sales:manage-orders';

    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return Auth::guard('staff')->user()?->can('sales:manage-orders') ? Response::allow() : Response::deny();
    }

    public static function getLabel(): string
    {
        return 'Suscripción';
    }

    public static function getPluralLabel(): string
    {
        return 'Newsletter';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Contenido';
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-envelope';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable(),
            TextColumn::make('email')->label('Correo')->searchable(),
            TextColumn::make('consented_at')->label('Consentimiento')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('consent_source')->label('Origen'),
            TextColumn::make('withdrawn_at')->label('Baja')->dateTime('d/m/Y H:i')->placeholder('Suscripción activa'),
        ])->recordActions([
            Action::make('unsubscribe')->label('Dar de baja')->requiresConfirmation()
                ->visible(fn (NewsletterSubscription $record): bool => $record->withdrawn_at === null)
                ->action(fn (NewsletterSubscription $record) => $record->update(['withdrawn_at' => now()])),
        ])->defaultSort('consented_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ManageNewsletterSubscriptions::route('/')];
    }
}
