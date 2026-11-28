<?php

namespace App\Models;

use App\Models\Concerns\IsSingleRow;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/**
 * The single Suitescape PH channel connection.
 */
class ChannelSetting extends Model
{
    use IsSingleRow;

    protected $fillable = [
        'base_url',
        'api_key',
        'webhook_secret',
        'enabled',
    ];

    protected $hidden = [
        'api_key',
        'webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'enabled' => 'boolean',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function newRowAttributes(): array
    {
        return ['enabled' => false];
    }

    public function isActive(): bool
    {
        return $this->enabled && filled($this->base_url) && $this->hasApiKey();
    }

    public function hasApiKey(): bool
    {
        return $this->hasSecret('api_key');
    }

    public function hasWebhookSecret(): bool
    {
        return $this->hasSecret('webhook_secret');
    }

    /**
     * Drop stored secrets that can no longer be decrypted, so they can be replaced (Eloquent's change
     * detection would otherwise try to decrypt the old value and fail).
     */
    public function forgetUndecryptableSecrets(): void
    {
        foreach (['api_key', 'webhook_secret'] as $attribute) {
            if ($this->getRawOriginal($attribute) !== null && ! $this->hasSecret($attribute)) {
                self::whereKey($this->id)->update([$attribute => null]);
                $this->setRawAttributes([...$this->getAttributes(), $attribute => null], sync: true);
            }
        }
    }

    /**
     * An undecryptable value (e.g. after an APP_KEY rotation) counts as not set, so pages and saves keep working
     * and the manager can enter it again.
     */
    private function hasSecret(string $attribute): bool
    {
        try {
            return filled($this->{$attribute});
        } catch (DecryptException $e) {
            report($e);

            return false;
        }
    }
}
