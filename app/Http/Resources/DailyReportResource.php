<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps ['business_date' => Y-m-d, ...DailyReports::forDate()/fromSnapshot() figures].
 */
class DailyReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource,
            'payments_taken' => Money::json((int) $this->resource['payments_taken']),
        ];
    }
}
