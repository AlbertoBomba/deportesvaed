<?php

namespace App\Support;

use App\Models\DesignQuote;
use Barryvdh\DomPDF\Facade\Pdf;

class DesignQuotePdf
{
    public function render(DesignQuote $quote): string
    {
        return Pdf::loadView('pdf.design-quote', ['quote' => $quote])
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false)
            ->setOption('isJavascriptEnabled', false)
            ->output();
    }
}
