<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreateApiTokenRequest;
use App\Http\Resources\TokenResource;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AuthTokenController extends Controller
{
    /**
     * Sign in and get a personal access token.
     *
     * @unauthenticated
     */
    public function store(CreateApiTokenRequest $request): JsonResponse
    {
        $user = $request->authenticatedUser();
        $device = $request->validated('device_name');
        $token = $user->createToken($device)->plainTextToken;
        ActivityLog::record($user, "{$user->name} signed in to the API on {$device}.");

        return response()->json(['data' => [
            'token' => $token,
            'user' => new UserResource($user),
        ]], 201);
    }

    /**
     * List the signed-in user's tokens.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return TokenResource::collection($request->user()->tokens()->oldest('id')->get());
    }

    /**
     * Revoke the token used for this request.
     */
    public function destroyCurrent(Request $request): Response
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $token->delete();
        ActivityLog::record($user, "{$user->name} signed out of the API on {$token->name}.");

        return response()->noContent();
    }

    /**
     * Revoke one of the signed-in user's tokens.
     */
    public function destroy(Request $request, int $token): Response
    {
        $user = $request->user();
        $revoked = $user->tokens()->findOrFail($token);
        $revoked->delete();
        ActivityLog::record($user, "{$user->name} revoked the API token for {$revoked->name}.");

        return response()->noContent();
    }
}
