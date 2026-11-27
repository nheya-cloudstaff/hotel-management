<?php

namespace App\Http\Requests;

use App\Models\RoomType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomTypeListingRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var RoomType $roomType */
        $roomType = $this->route('roomType');

        return [
            'listing_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique(RoomType::class, 'listing_id')->ignore($roomType->id)],
        ];
    }

    public function messages(): array
    {
        return [
            'listing_id.regex' => 'Listing IDs may only contain letters, numbers, dashes and underscores.',
            'listing_id.unique' => 'Another room type is already mapped to this listing.',
        ];
    }
}
