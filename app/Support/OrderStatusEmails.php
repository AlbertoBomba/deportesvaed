<?php

namespace App\Support;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Order;

class OrderStatusEmails
{
    public static function schema(bool $bulk): array
    {
        return [
            Select::make('status')->label('Nuevo estado')->required()
                ->options(collect(config('lunar.orders.statuses'))->mapWithKeys(fn (array $status, string $key): array => [$key => $status['label']])->all()),
            $bulk
                ? Toggle::make('notify_customer')->label('Enviar aviso al correo de contacto de cada pedido')->default(false)
                : CheckboxList::make('recipient_addresses')->label('Enviar aviso a')
                    ->options(fn (?Order $record): array => $record ? self::addresses($record)->mapWithKeys(fn (string $email): array => [$email => $email])->all() : []),
            TextInput::make('additional_email')->label('Correo adicional')->email()->maxLength(255),
            Textarea::make('additional_content')->label('Mensaje para el destinatario')->maxLength(5000),
        ];
    }

    public static function update(Collection $orders, array $data, bool $bulk): void
    {
        abort_unless(Auth::guard('staff')->user()?->can('sales:manage-orders'), 403);
        $validated = Validator::make($data, [
            'status' => ['required', Rule::in(array_keys(config('lunar.orders.statuses')))],
            'recipient_addresses' => ['nullable', 'array'],
            'recipient_addresses.*' => ['email', 'max:255'],
            'notify_customer' => ['nullable', 'boolean'],
            'additional_email' => ['nullable', 'email', 'max:255'],
            'additional_content' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        DB::transaction(function () use ($orders, $validated, $bulk): void {
            foreach ($orders as $item) {
                $order = Order::query()->lockForUpdate()->findOrFail($item->id);
                $addresses = self::addresses($order);
                $recipients = $bulk
                    ? (($validated['notify_customer'] ?? false) ? $addresses->take(1) : collect())
                    : collect($validated['recipient_addresses'] ?? []);

                if (! $bulk && $recipients->diff($addresses)->isNotEmpty()) {
                    throw ValidationException::withMessages(['recipient_addresses' => 'Selecciona un correo de contacto del pedido.']);
                }
                if ($bulk && ($validated['notify_customer'] ?? false) && $addresses->isEmpty()) {
                    throw ValidationException::withMessages(['notify_customer' => "El pedido {$order->reference} no tiene un correo de contacto válido."]);
                }
                if (! empty($validated['additional_email'])) {
                    $recipients->push($validated['additional_email']);
                }

                if ($order->status !== $validated['status']) {
                    $sharedPayers = DB::table('design_quotes')
                        ->join('manual_quote_shares', 'manual_quote_shares.design_quote_id', '=', 'design_quotes.id')
                        ->where('design_quotes.order_id', $order->id)->where('design_quotes.payment_method', 'shared')
                        ->whereNotNull('manual_quote_shares.paid_at')->whereNotNull('manual_quote_shares.payer_email')
                        ->pluck('manual_quote_shares.payer_email');
                    $recipients = $recipients->merge($sharedPayers);
                }
                $order->update(['status' => $validated['status']]);
                foreach ($recipients->unique() as $recipient) {
                    app(OrderConfirmationEmails::class)->recordOrderStatus(
                        $order,
                        $recipient,
                        config('lunar.orders.statuses.'.$validated['status'].'.label'),
                        $validated['additional_content'] ?? null,
                    );
                }
            }
        });

        Notification::make()->success()->title('Estado actualizado; los avisos seleccionados están pendientes de envío')->send();
    }

    private static function addresses(Order $order): \Illuminate\Support\Collection
    {
        return collect([$order->billingAddress?->contact_email, $order->shippingAddress?->contact_email])
            ->filter(fn ($email): bool => is_string($email) && (bool) filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()->values();
    }
}
