<?php

use App\Http\Controllers\CaseStudyController;
use App\Http\Controllers\DesignQuoteController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StripeWebhookController;
use App\Livewire\CategoryLandingPage;
use App\Livewire\CheckoutPage;
use App\Livewire\CheckoutSuccessPage;
use App\Livewire\CollectionPage;
use App\Livewire\ContactPage;
use App\Livewire\Home;
use App\Livewire\ProductPage;
use App\Livewire\SearchPage;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', fn () => response(
    "User-agent: *\nAllow: /\n\nDisallow: /checkout\nDisallow: /checkout/\nDisallow: /presupuestos/\nDisallow: /search\n\nSitemap: ".route('sitemap')."\n",
    200,
    ['Content-Type' => 'text/plain; charset=UTF-8'],
));
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/', Home::class)->name('home');
Route::view('/quien-es-vaed', 'pages.about')->name('about.view');
Route::get('/casos-de-exito', [CaseStudyController::class, 'index'])->name('case-studies.index');
Route::get('/casos-de-exito/{caseStudy:slug}', [CaseStudyController::class, 'show'])->name('case-studies.show');
Route::get('/contacto', ContactPage::class)->name('contact.view');
Route::get('/categorias/{category}', CategoryLandingPage::class)->name('category.view');
Route::get('/collections/{slug}', CollectionPage::class)->name('collection.view');
Route::get('/products/{slug}', ProductPage::class)->name('product.view');
Route::get('/search', SearchPage::class)->name('search.view');
Route::get('/checkout', CheckoutPage::class)->name('checkout.view');
Route::get('/checkout/success', CheckoutSuccessPage::class)->name('checkout-success.view');
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
Route::view('/aviso-legal', 'pages.legal.legal-notice')->name('legal-notice.view');
Route::view('/politica-de-privacidad', 'pages.legal.privacy-policy')->name('privacy-policy.view');
Route::view('/politica-de-cookies', 'pages.legal.cookie-policy')->name('cookie-policy.view');
Route::view('/condiciones-de-compra', 'pages.legal.purchase-terms')->name('purchase-terms.view');
Route::view('/envios-y-entregas', 'pages.legal.shipping-policy')->name('shipping-policy.view');
Route::view('/devoluciones-y-desistimiento', 'pages.personalized-returns')->name('returns.view');
Route::view('/devoluciones-productos-personalizados', 'pages.personalized-returns')->name('personalized-returns.view');

// Unmatched URLs run through the web middleware so the 404 page keeps the visitor's cart.
Route::fallback(fn () => abort(404));

Route::prefix('presupuestos')->name('design-quotes.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/{quotation:token}', [DesignQuoteController::class, 'show'])->name('show');
    Route::get('/{quotation:token}/pdf', [DesignQuoteController::class, 'pdf'])->name('pdf');
    Route::get('/{quotation}/estado-pagos', [DesignQuoteController::class, 'paymentStatus'])
        ->middleware('signed')->name('payment-status');
    Route::post('/{quotation}/pagos/{share}', [DesignQuoteController::class, 'payShare'])
        ->whereNumber('share')->middleware('signed')->name('pay-share');
    Route::post('/{quotation:token}/aceptar', [DesignQuoteController::class, 'accept'])->name('accept');
    Route::post('/{quotation:token}/rechazar', [DesignQuoteController::class, 'reject'])->name('reject');
    Route::get('/{quotation:token}/imagenes/{index}', [DesignQuoteController::class, 'image'])->whereNumber('index')->name('image');
});
