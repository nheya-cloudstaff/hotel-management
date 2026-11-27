<?php

namespace App\Http\Controllers\Fake;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A stand-in for the Suitescape PH API (docs/suitescape-api.md), enabled with SUITESCAPE_FAKE_SERVER=true.
 * Listing ids starting with FAIL- answer 503 so retries can be exercised.
 */
class FakeSuitescapeController extends Controller
{
    public function __invoke(Request $request, string $listingId, string $resource): JsonResponse
    {
        if (blank($request->bearerToken())) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        if (Str::startsWith($listingId, 'FAIL-')) {
            return response()->json(['error' => 'temporarily unavailable'], 503);
        }

        Log::info('Fake Suitescape PH received a push.', ['listing_id' => $listingId, 'resource' => $resource, 'reference' => $request->input('reference')]);

        return response()->json(['status' => 'ok', 'reference' => $request->input('reference')]);
    }
}
