<?php

namespace App\Http\Controllers;

use App\Models\CaseStudy;
use App\Support\StorefrontCatalog;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => route('home'), 'priority' => '1.0', 'changefreq' => 'daily'],
            ['loc' => route('about.view'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => route('contact.view'), 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['loc' => route('case-studies.index'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'futbol'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'padel'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'atletismo'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'baloncesto'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'balonmano'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'running'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'voleibol'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('category.view', 'personalizacion'), 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['loc' => route('legal-notice.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('privacy-policy.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('cookie-policy.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('purchase-terms.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('shipping-policy.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
            ['loc' => route('returns.view'), 'priority' => '0.3', 'changefreq' => 'yearly'],
        ];

        foreach (CaseStudy::query()->published()->select(['id', 'slug', 'updated_at'])->lazyById() as $post) {
            $urls[] = [
                'loc' => route('case-studies.show', $post->slug),
                'lastmod' => $post->updated_at?->toAtomString(),
                'priority' => '0.7',
                'changefreq' => 'monthly',
            ];
        }

        foreach (StorefrontCatalog::collections()->get() as $collection) {
            $urls[] = [
                'loc' => route('collection.view', $collection->defaultUrl->slug),
                'lastmod' => $collection->updated_at?->toAtomString(),
                'priority' => '0.8',
                'changefreq' => 'weekly',
            ];
        }

        foreach (StorefrontCatalog::products()->get() as $product) {
            $urls[] = [
                'loc' => route('product.view', $product->defaultUrl->slug),
                'lastmod' => $product->updated_at?->toAtomString(),
                'priority' => '0.9',
                'changefreq' => 'weekly',
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($urls as $url) {
            $xml .= '<url>';
            $xml .= '<loc>'.htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>';
            if (! empty($url['lastmod'])) {
                $xml .= '<lastmod>'.htmlspecialchars($url['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>';
            }
            $xml .= '<changefreq>'.$url['changefreq'].'</changefreq>';
            $xml .= '<priority>'.$url['priority'].'</priority>';
            $xml .= '</url>';
        }

        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
