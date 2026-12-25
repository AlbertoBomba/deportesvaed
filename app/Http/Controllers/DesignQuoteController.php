<?php

namespace App\Http\Controllers;

use App\Models\DesignQuote;
use App\Support\DesignQuotes;
use App\Support\ManualQuotePayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Lunar\Models\Country;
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
            'countries' => Country::query()->orderBy('name')->get(),
            'shares' => $quotation->origin === 'manual'
                ? DB::table('manual_quote_shares')->where('design_quote_id', $quotation->id)->orderBy('id')->get()
                : collect(),
            'payments' => app(ManualQuotePayments::class),
        ])->withHeaders($this->privateHeaders());
    }

    public function paymentStatus(Request $request, DesignQuote $quotation): Response
    {
        abort_unless($quotation->origin === 'manual', 404);
        $quotation->load('order');

        return response()->view('design-quotes.payment-status', [
            'quote' => $quotation,
            'shares' => DB::table('manual_quote_shares')->where('design_quote_id', $quotation->id)->orderBy('id')->get(),
            'payments' => app(ManualQuotePayments::class),
            'showParticipants' => $request->boolean('participants') && $quotation->payment_method === 'shared',
        ])->withHeaders($this->privateHeaders());
    }

    public function accept(Request $request, DesignQuote $quotation, DesignQuotes $quotes): RedirectResponse
    {
        $rules = [
            'revision' => ['required', 'integer'],
            'accept_terms' => ['accepted'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'line_one' => ['required', 'string', 'max:255'],
            'line_two' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'postcode' => ['required', 'string', 'max:50'],
            'country_id' => ['required', 'integer', Rule::exists(Country::class, 'id')],
            'company_name' => ['nullable', 'string', 'max:255'],
            'tax_identifier' => ['nullable', 'string', 'max:50'],
        ];
        if ($quotation->origin === 'manual') {
            $rules += [
                'payment_method' => ['required', Rule::in(['bank-transfer', 'stripe', 'shared'])],
                'participants' => ['nullable', 'string', 'max:26000'],
                'payment_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            ];
        }
        $data = $request->validate($rules, [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute no es válido.',
            'max' => 'El campo :attribute es demasiado largo.',
            'country_id.*' => 'Selecciona un país disponible.',
            'revision.*' => 'Recarga el presupuesto antes de aceptarlo.',
            'accept_terms.accepted' => 'Confirma que aceptas el presupuesto antes de continuar.',
        ], [
            'first_name' => 'nombre', 'last_name' => 'apellidos', 'line_one' => 'dirección',
            'city' => 'población', 'postcode' => 'código postal',
        ]);
        $revision = (int) $data['revision'];
        unset($data['revision'], $data['accept_terms']);
        if ($quotation->origin === 'manual') {
            $method = $data['payment_method'];
            $participants = preg_split('/\R/u', trim($data['participants'] ?? '')) ?: [];
            $days = isset($data['payment_days']) ? (int) $data['payment_days'] : null;
            unset($data['payment_method'], $data['participants'], $data['payment_days']);
            $payments = app(ManualQuotePayments::class);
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
        }
        $quotes->accept($quotation, $data, $revision);

        return redirect()->route('design-quotes.show', ['quotation' => $quotation->token])
            ->withHeaders($this->privateHeaders());
    }

    public function payShare(Request $request, DesignQuote $quotation, int $share, ManualQuotePayments $payments): RedirectResponse
    {
        $showParticipants = $request->boolean('participants') && $quotation->payment_method === 'shared';
        try {
            return redirect()->away($payments->startPayment($quotation, $share, $showParticipants))
                ->withHeaders($this->privateHeaders());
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

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow'];
    }
}
