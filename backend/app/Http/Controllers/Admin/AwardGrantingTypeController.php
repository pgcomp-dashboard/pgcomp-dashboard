<?php

namespace App\Http\Controllers\Admin;

use App\Models\AwardGrantingType;

class AwardGrantingTypeController extends AwardOptionController
{
    protected function model(): string
    {
        return AwardGrantingType::class;
    }
}
