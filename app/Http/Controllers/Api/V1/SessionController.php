<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Signing a phone in and out. Each phone gets its own token.
 */
class SessionController extends Controller
{
    /** How long a phone stays signed in before the password is asked again. */
    private const DAYS_SIGNED_IN = 30;

    public function store(LoginRequest $request): JsonResponse
    {
        $user = $request->account();
        $token = $user->createToken($request->string('device_name')->toString() ?: 'Phone', ['app'], now()->addDays(self::DAYS_SIGNED_IN));

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            // The app picks its screens from this.
            'account' => [
                'name' => $user->name,
                'role' => $user->role->value,
                'roleLabel' => $user->role->label(),
                'area' => $user->areaName(),
                'canEdit' => $user->canEditInApp(),
            ],
        ]], 201);
    }

    public function destroy(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
