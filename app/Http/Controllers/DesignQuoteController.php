<?php

namespace App\Http\Controllers;

use App\Models\DesignQuote;
use App\Support\DesignQuotePdf;
use App\Support\DesignQuotes;
use App\Support\ManualQuotePayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lunar\Models\Country;
use Lunar\Models\ProductVariant;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnexpectedValueException;

class DesignQuoteController extends Controller
{
    public function show(DesignQuote $quotation): Response
    {
        abort_if($quotation->status === 'draft', 404);
        $quotation->load('order');

        return response()->view('design-quotes.show', [
            'quote' => $quotation,
            'defaults' => $this->contactDefaults($quotation),
            'thumbnails' => $this->thumbnails($quotation),
            'shares' => DB::table('manual_quote_shares')->where('design_quote_id', $quotation->id)->orderBy('id')->get(),
            'payments' => app(ManualQuotePayments::class),
        ])->withHeaders($this->privateHeaders());
    }

    public function paymentStatus(Request $request, DesignQuote $quotation): Response
    {
        abort_unless($quotation->origin === 'manual' || $quotation->payment_method !== null, 404);
        $quotation->load('order');

        return response()->view('design-quotes.payment-status', [
            'quote' => $quotation,
            'shares' => DB::table('manual_quote_shares')->where('design_quote_id', $quotation->id)->orderBy('id')->get(),
            'payments' => app(ManualQuotePayments::class),
            'thumbnails' => $this->thumbnails($quotation),
            'showParticipants' => $request->boolean('participants') && $quotation->payment_method === 'shared',
        ])->withHeaders($this->privateHeaders());
    }

    public function pdf(DesignQuote $quotation, DesignQuotePdf $pdf): Response
    {
        abort_unless(in_array($quotation->status, ['quoted', 'collecting', 'accepted', 'payment_review'], true), 404);

        return response($pdf->render($quotation), 200, [
            ...$this->privateHeaders(),
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="presupuesto-'.$quotation->id.'.pdf"',
        ]);
    }

    public function accept(Request $request, DesignQuote $quotation, ManualQuotePayments $payments): RedirectResponse
    {
        $request->merge(['country_id' => Country::query()->where('iso2', 'ES')->value('id')]);
        try {
            $data = $request->validate([
                'revision' => ['required', 'integer'],
                'accept_terms' => ['accepted'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'line_one' => ['required', 'string', 'max:255'],
                'line_two' => ['nullable', 'string', 'max:255'],
                'city' => ['required', 'string', 'max:255'],
                'postcode' => ['required', 'string', 'max:50'],
                'country_id' => ['required', 'integer', Rule::exists(Country::class, 'id')->where('iso2', 'ES')],
                'company_name' => ['nullable', 'string', 'max:255'],
                'tax_identifier' => ['nullable', 'string', 'max:50'],
                'contact_phone' => ['nullable', 'string', 'max:50'],
                'payment_method' => [Rule::requiredIf($quotation->origin === 'manual'), Rule::in(['bank-transfer', 'stripe', 'shared'])],
                'participants' => ['nullable', 'string', 'max:26000'],
                'payment_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            ], [
                'required' => 'El campo :attribute es obligatorio.',
                'string' => 'El campo :attribute no es válido.',
                'max' => 'El campo :attribute es demasiado largo.',
                'country_id.*' => 'No se puede tramitar la dirección en España. Contacta con la tienda.',
                'revision.*' => 'Recarga el presupuesto antes de aceptarlo.',
                'accept_terms.accepted' => 'Confirma que aceptas el presupuesto antes de continuar.',
            ], [
                'first_name' => 'nombre', 'last_name' => 'apellidos', 'line_one' => 'dirección',
                'city' => 'población', 'postcode' => 'código postal', 'contact_phone' => 'teléfono',
                'payment_method' => 'forma de pago', 'participants' => 'participantes', 'payment_days' => 'plazo',
            ]);
            $revision = (int) $data['revision'];
            $method = $data['payment_method'] ?? 'bank-transfer';
            $participants = preg_split('/\R/u', trim($data['participants'] ?? '')) ?: [];
            $days = isset($data['payment_days']) ? (int) $data['payment_days'] : null;
            unset($data['revision'], $data['accept_terms'], $data['payment_method'], $data['participants'], $data['payment_days']);
            $payments->accept($quotation, $data, $revision, $method, $participants, $days);
            $quotation->refresh();
            if ($quotation->payment_method === 'stripe' && $quotation->status === 'collecting') {
                $shareId = DB::table('manual_quote_shares')->where('design_quote_id', $quotation->id)->value('id');
                try {
                    return redirect()->away($payments->startPayment($quotation, (int) $shareId))
                        ->withHeaders($this->privateHeaders());
                } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
                    report($exception);

                    return redirect($quotation->customerUrl())->withErrors([
                        'payment' => 'No se ha podido iniciar el pago. Puedes volver a intentarlo desde esta página.',
                    ])->withHeaders($this->privateHeaders());
                }
            }

            return redirect($quotation->customerUrl())->withHeaders($this->privateHeaders());
        } catch (ValidationException $exception) {
            return redirect($quotation->customerUrl())
                ->withErrors($exception->errors())
                ->withInput($request->except('_token'))
                ->withHeaders($this->privateHeaders());
        }
    }

    public function payShare(Request $request, DesignQuote $quotation, int $share, ManualQuotePayments $payments): RedirectResponse
    {
        $showParticipants = $request->boolean('participants') && $quotation->payment_method === 'shared';
        try {
            $data = $request->validate([
                'receipt_email' => [$quotation->payment_method === 'shared' ? 'required' : 'nullable', 'email', 'max:255'],
                'replace_payment' => ['nullable', 'boolean'],
            ], [
                'receipt_email.required' => 'Indica tu correo para recibir el resguardo.',
                'receipt_email.email' => 'Introduce un correo electrónico válido.',
            ]);

            return redirect()->away($payments->startPayment($quotation, $share, $showParticipants, $data['receipt_email'] ?? null, (bool) ($data['replace_payment'] ?? false)))
                ->withHeaders($this->privateHeaders());
        } catch (ValidationException $exception) {
            return redirect($payments->statusUrl($quotation, $showParticipants))->withErrors($exception->errors())
                ->withInput([
                    'share_id' => $share,
                    'receipt_email' => is_string($request->input('receipt_email')) ? $request->input('receipt_email') : '',
                ])->withHeaders($this->privateHeaders());
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            report($exception);

            return redirect($payments->statusUrl($quotation, $showParticipants))->withErrors([
                'payment' => 'No se ha podido iniciar el pago. Vuelve a intentarlo o contacta con la tienda.',
            ])->withHeaders($this->privateHeaders());
        }
    }

    public function reject(Request $request, DesignQuote $quotation, DesignQuotes $quotes): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $quotes->reject($quotation, (int) $data['revision']);

        return redirect()->route('design-quotes.show', ['quotation' => $quotation->token])
            ->withHeaders($this->privateHeaders());
    }

    public function image(DesignQuote $quotation, int $index, DesignQuotes $quotes): StreamedResponse
    {
        $path = $quotes->imagePath($quotation, $index);

        return Storage::disk('local')->download($path, 'diseno-'.($index + 1).'.'.pathinfo($path, PATHINFO_EXTENSION), $this->privateHeaders());
    }

    /**
     * @return array<string, mixed>
     */
    private function contactDefaults(DesignQuote $quote): array
    {
        $words = explode(' ', Str::squish($quote->name));
        $lastNameWords = count($words) > 2 ? 2 : count($words) - 1;

        return [
            'first_name' => implode(' ', array_slice($words, 0, count($words) - $lastNameWords)),
            'last_name' => implode(' ', array_slice($words, count($words) - $lastNameWords)),
            'contact_phone' => $quote->phone,
        ];
    }

    /**
     * @return Collection<int, string|null>
     */
    private function thumbnails(DesignQuote $quote): Collection
    {
        return ProductVariant::query()->with(['images', 'product.thumbnail'])
            ->whereIn('id', collect($quote->garments)->pluck('variant_id'))->get()
            ->filter(fn (ProductVariant $variant): bool => $variant->product !== null)
            ->mapWithKeys(fn (ProductVariant $variant): array => [
                $variant->id => $variant->getThumbnail()?->getAvailableUrl(['medium']),
            ]);
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
