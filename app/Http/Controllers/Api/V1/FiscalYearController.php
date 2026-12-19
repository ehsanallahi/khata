<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Periods\CloseFiscalYear;
use App\Http\Controllers\Controller;
use App\Http\Resources\FiscalYearResource;
use App\Models\FiscalYear;
use Illuminate\Support\Facades\Gate;

final class FiscalYearController extends Controller
{
    public function close(FiscalYear $fiscalYear, CloseFiscalYear $close): FiscalYearResource
    {
        Gate::authorize('close', $fiscalYear);

        return new FiscalYearResource($close->execute($fiscalYear));
    }
}
