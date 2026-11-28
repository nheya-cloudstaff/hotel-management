<?php

use App\Enums\Role;
use App\Models\ChannelSetting;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use App\Services\Suitescape\HttpSuitescapeClient;
use App\Services\Suitescape\SuitescapeException;
use App\Support\PublicUrl;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;

function pretendProduction(): void
{
    app()->instance('env', 'production');
    app()['env'] = 'production';
}

test('only https urls with public addresses count as public', function (string $url, bool $public) {
    expect(PublicUrl::isPublic($url))->toBe($public);
})->with([
    'public ip over https' => ['https://8.8.8.8/v1', true],
    'plain http' => ['http://8.8.8.8/v1', false],
    'loopback' => ['https://127.0.0.1/v1', false],
    'private network' => ['https://10.0.0.5/v1', false],
    'cloud metadata' => ['https://169.254.169.254/latest', false],
    'carrier-grade nat' => ['https://100.64.0.1/v1', false],
    'benchmarking network' => ['https://198.18.0.1/v1', false],
    'ipv6 loopback' => ['https://[::1]/v1', false],
    'unresolvable host' => ['https://does-not-exist.invalid/v1', false],
]);

test('in production the channel base url must be https and public', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Manager]))->withoutMiddleware(ValidateCsrfToken::class);
    pretendProduction();

    $this->put('/channel-manager/settings', ['base_url' => 'https://169.254.169.254/latest', 'api_key' => 'k', 'webhook_secret' => '', 'enabled' => false])
        ->assertSessionHasErrors(['base_url' => 'The base URL must use HTTPS and point to a public address.']);

    expect(ChannelSetting::current()->base_url)->not->toBe('https://169.254.169.254/latest');
});

test('a failed push never stores the response body', function () {
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    Http::fake(['suitescape.test/*' => Http::response('internal secret page', 500)]);

    expect(fn () => app(HttpSuitescapeClient::class)->pushRate('SSP-1', 'SYNC-1-1', []))
        ->toThrow(SuitescapeException::class, 'Suitescape PH responded 500.');
});

test('a push does not follow redirects', function () {
    ChannelSetting::current()->update(['base_url' => 'https://suitescape.test', 'api_key' => 'k', 'enabled' => true]);
    Http::fake(['suitescape.test/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest'])]);

    expect(fn () => app(HttpSuitescapeClient::class)->pushRate('SSP-1', 'SYNC-1-1', []))
        ->toThrow(SuitescapeException::class, 'Suitescape PH responded 302.');
});

test('the sample data seeder refuses to run in production', function () {
    pretendProduction();

    expect(fn () => app(DatabaseSeeder::class)->run())->toThrow(RuntimeException::class);
});

test('production passwords need at least 12 characters', function () {
    pretendProduction();
    Http::fake(); // the breached-password check must not reach the network

    $validator = validator(['password' => 'elevenchars'], ['password' => Password::defaults()]);

    expect($validator->fails())->toBeTrue();
});

test('the property table can only ever hold one row', function () {
    Property::current();

    expect(fn () => Property::query()->insert([...Property::DEFAULTS, 'business_date' => '2026-11-28']))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and(Property::count())->toBe(1);
});

test('booking for an existing guest name reuses the guest', function () {
    $existing = Guest::findOrCreateByName('Ana Reyes');

    expect(Guest::findOrCreateByName('Ana Reyes')->id)->toBe($existing->id)
        ->and(Guest::count())->toBe(1);
});
