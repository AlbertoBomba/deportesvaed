<?php

namespace App\Http\Controllers;

use App\Models\CaseStudy;
use Illuminate\View\View;

class CaseStudyController extends Controller
{
    public function index(): View
    {
        return view('pages.case-studies.index', [
            'posts' => CaseStudy::query()->published()->select(['id', 'slug', 'title', 'summary', 'cover_image', 'published_at'])
                ->latest('published_at')->latest('id')->paginate(12),
        ]);
    }

    public function show(CaseStudy $caseStudy): View
    {
        abort_unless($caseStudy->is_published && $caseStudy->published_at?->lte(now()), 404);

        return view('pages.case-studies.show', ['post' => $caseStudy]);
    }
}
