<?php

namespace App\Support;

use Filament\Resources\Pages\ListRecords;

class ManageNewsletterSubscriptions extends ListRecords
{
    protected static string $resource = NewsletterSubscriptionResource::class;
}
