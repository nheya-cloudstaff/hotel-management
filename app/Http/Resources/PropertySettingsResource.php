<?php

namespace App\Http\Resources;

use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The editable property settings plus the (read-only) business date.
 *
 * @mixin Property
 */
class PropertySettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(array_keys(Property::DEFAULTS)),
            'business_date' => $this->business_date->toDateString(),
        ];
    }
}
