<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HospitalConfigController;
use App\Interoperability\Models\SdkClient;
use App\Interoperability\Models\SdkTokenAudit;
use App\Services\HospitalConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MobileHospitalConfigController extends Controller
{
    public function __construct(private readonly HospitalConfigService $configService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->configService->getStructuredPayload($request->user()),
        ]);
    }

    public function updateCategory(Request $request, string $category): JsonResponse
    {
        if (!HospitalConfigService::isValidCategory($category)) {
            return response()->json([
                'success' => false,
                'message' => "Unknown configuration category: {$category}",
            ], 404);
        }

        $this->configService->updateCategory($category, $request, $request->user());
        $payload = $this->configService->getStructuredPayload($request->user());
        $label = HospitalConfigService::CATEGORIES[$category] ?? ucfirst($category);

        return response()->json([
            'success' => true,
            'category' => $category,
            'message' => "{$label} updated successfully!",
            'data' => $payload['values'][$category] ?? [],
        ]);
    }

    public function testWeCare(Request $request): JsonResponse
    {
        return app(HospitalConfigController::class)->testWeCare($request);
    }

    public function storeSdkClient(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'organization' => 'nullable|string|max:255',
            'client_id' => 'nullable|string|max:100|unique:sdk_clients,client_id',
            'client_secret' => 'nullable|string|min:16',
            'allowed_scopes' => 'nullable|array',
            'allowed_scopes.*' => 'string',
            'rate_limit_rpm' => 'nullable|integer|min:10|max:3600',
        ]);

        $clientId = !empty($validated['client_id'])
            ? Str::slug($validated['client_id'])
            : 'partner-' . Str::lower(Str::random(12));

        $rawSecret = !empty($validated['client_secret'])
            ? $validated['client_secret']
            : 'sec_' . Str::random(40);

        $scopes = !empty($validated['allowed_scopes']) ? array_values($validated['allowed_scopes']) : ['*'];

        $client = SdkClient::create([
            'client_id' => $clientId,
            'client_secret' => $rawSecret,
            'name' => $validated['name'],
            'organization' => $validated['organization'] ?? 'Partner Healthcare Network',
            'allowed_scopes' => $scopes,
            'rate_limit_rpm' => (int) ($validated['rate_limit_rpm'] ?? 120),
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Partner SDK Client '{$client->name}' registered successfully.",
            'client' => [
                'id' => $client->id,
                'client_id' => $client->client_id,
                'name' => $client->name,
                'organization' => $client->organization,
                'allowed_scopes' => $client->allowed_scopes,
                'rate_limit_rpm' => (int) $client->rate_limit_rpm,
                'is_active' => (bool) $client->is_active,
            ],
            'new_client_secret' => $rawSecret,
        ], 201);
    }

    public function toggleSdkClient(int $id): JsonResponse
    {
        $client = SdkClient::findOrFail($id);
        $client->is_active = !$client->is_active;
        $client->save();

        return response()->json([
            'success' => true,
            'message' => "SDK Client '{$client->client_id}' " . ($client->is_active ? 'activated' : 'deactivated') . '.',
            'is_active' => (bool) $client->is_active,
        ]);
    }

    public function rotateSdkClientSecret(int $id): JsonResponse
    {
        $client = SdkClient::findOrFail($id);
        $rawSecret = 'sec_' . Str::random(40);
        $client->client_secret = $rawSecret;
        $client->save();

        return response()->json([
            'success' => true,
            'message' => "Secret key for SDK Client '{$client->client_id}' rotated successfully.",
            'new_client_secret' => $rawSecret,
        ]);
    }

    public function deleteSdkClient(int $id): JsonResponse
    {
        $client = SdkClient::findOrFail($id);
        $clientId = $client->client_id;
        $client->delete();

        return response()->json([
            'success' => true,
            'message' => "SDK Client '{$clientId}' deleted successfully.",
        ]);
    }

    public function revokeSdkToken(string $jti): JsonResponse
    {
        $tokenAudit = SdkTokenAudit::where('token_jti', $jti)->firstOrFail();
        $tokenAudit->revoked_at = now();
        $tokenAudit->save();

        return response()->json([
            'success' => true,
            'message' => "SDK Token session '{$jti}' revoked immediately.",
        ]);
    }
}
