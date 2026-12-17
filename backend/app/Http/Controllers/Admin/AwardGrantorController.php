<?php

namespace App\Http\Controllers\Admin;

use App\Models\AwardGrantor;

class AwardGrantorController extends AwardOptionController
{
    protected function model(): string
    {
        return AwardGrantor::class;
    }
}
