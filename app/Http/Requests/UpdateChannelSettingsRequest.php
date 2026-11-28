<?php

namespace App\Http\Requests;

use App\Models\ChannelSetting;
use App\Support\PublicUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateChannelSettingsRequest extends FormRequest
{
    /**
     * A blank API key or webhook secret keeps the stored one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'base_url' => ['nullable', 'url:http,https', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:255'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
            'enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $baseUrl = $this->input('base_url');

                if (app()->isProduction() && filled($baseUrl) && ! $validator->errors()->has('base_url') && ! PublicUrl::isPublic($baseUrl)) {
                    $validator->errors()->add('base_url', 'The base URL must use HTTPS and point to a public address.');
                }

                if (! $this->boolean('enabled')) {
                    return;
                }

                if (blank($this->input('base_url'))) {
                    $validator->errors()->add('base_url', 'A base URL is required to enable the channel.');
                }

                if (blank($this->input('api_key')) && ! ChannelSetting::current()->hasApiKey()) {
                    $validator->errors()->add('api_key', 'An API key is required to enable the channel.');
                }
            },
        ];
    }
}
