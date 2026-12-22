<?php

namespace App\Http\Controllers;

use App\Models\DesignQuote;
use App\Support\DesignQuotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Lunar\Models\Country;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DesignQuoteController extends Controller
{
    public function show(DesignQuote $quotation): Response
    {
        abort_if($quotation->status === 'draft', 404);
        $quotation->load('order');

        return response()->view('design-quotes.show', [
            'quote' => $quotation,
            'countries' => Country::query()->orderBy('name')->get(),
        ])->withHeaders($this->privateHeaders());
    }

    public function paymentStatus(DesignQuote $quotation): Response
    {
        abort_unless($quotation->origin === 'manual', 404);

        return response()->view('design-quotes.payment-status', [
            'quote' => $quotation,
        ])->withHeaders($this->privateHeaders());
    }

    public function accept(Request $request, DesignQuote $quotation, DesignQuotes $quotes): RedirectResponse
    {
        $data = $request->validate([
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
        ], [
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
        $quotes->accept($quotation, $data, $revision);

        return redirect()->route('design-quotes.show', ['quotation' => $quotation->token])
            ->withHeaders($this->privateHeaders());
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
