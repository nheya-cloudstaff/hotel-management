<?php

use App\Models\Guest;
use App\Models\Reservation;
use Illuminate\Support\Facades\Schema;

test('making guest names unique merges existing duplicates into the oldest guest', function () {
    $migration = require database_path('migrations/2026_11_27_170100_make_guest_names_unique.php');
    $migration->down();

    $keep = Guest::factory()->create(['name' => 'Juan Cruz']);
    $duplicate = Guest::factory()->create(['name' => 'juan cruz']);
    $accented = Guest::factory()->create(['name' => 'Juan Crúz']);
    $other = Guest::factory()->create(['name' => 'Ana Lopez']);
    $moved = Reservation::factory()->for($duplicate)->create();
    $alsoMoved = Reservation::factory()->for($accented)->create();

    $migration->up();

    expect(Guest::pluck('id')->sort()->values()->all())->toBe([$keep->id, $other->id])
        ->and($moved->fresh()->guest_id)->toBe($keep->id)
        ->and($alsoMoved->fresh()->guest_id)->toBe($keep->id)
        ->and(collect(Schema::getIndexes('guests'))->firstWhere('name', 'guests_name_unique')['unique'] ?? false)->toBeTrue();
});
