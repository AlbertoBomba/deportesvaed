<?php

namespace App\Support;

use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Contracts\Support\Arrayable;
use Lunar\Admin\Support\Forms\AttributeData;

class StorefrontAttributeData extends AttributeData
{
    protected function normalizeTranslatedTextValueForStorage(mixed $value): mixed
    {
        if ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if (! is_array($value)) {
            return $value;
        }

        return collect($value)
            ->map(function (mixed $item): mixed {
                $item = $this->unwrapFieldValue($item);

                if (is_array($item)) {
                    return RichContentRenderer::make()->getEditor()->setContent($item)->getHTML();
                }

                return $item ?? '';
            })
            ->all();
    }
}
