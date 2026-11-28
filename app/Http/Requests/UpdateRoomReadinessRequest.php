<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\RoomReadiness;
use App\Models\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomReadinessRequest extends FormRequest
{
    /**
     * Managers may update any room; housekeepers only rooms assigned to them.
     */
    public function authorize(): bool
    {
        /** @var Room $room */
        $room = $this->route('room');
        $user = $this->user();

        return $user->role === Role::Manager
            || ($user->role === Role::Housekeeper && $room->housekeeper_id === $user->id);
    }

    /**
     * Whether the move is allowed from the current readiness is checked under a row lock in UpdateRoomReadiness.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'readiness' => ['required', Rule::enum(RoomReadiness::class)],
        ];
    }
}
