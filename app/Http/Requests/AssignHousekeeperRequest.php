<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignHousekeeperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->role === Role::Manager;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'housekeeper_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')->where('role', Role::Housekeeper->value)->whereNull('deactivated_at')],
        ];
    }

    public function messages(): array
    {
        return ['housekeeper_id.exists' => 'Rooms can only be assigned to active housekeepers.'];
    }
}
