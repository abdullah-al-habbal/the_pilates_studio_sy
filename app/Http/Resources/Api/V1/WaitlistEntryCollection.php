<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\ResourceCollection;

class WaitlistEntryCollection extends ResourceCollection
{
    public $collects = WaitlistEntryResource::class;
}
