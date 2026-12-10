<?php

namespace App\Http\Controllers;

use App\Interoperability\Models\SdkClient;
use App\Interoperability\Models\SdkTokenAudit;
use App\Models\AiScribeAudit;
use App\Models\ApplicationStatu;
use App\Models\LlmTokenAudit;
use App\Models\ServiceCategory;
use App\Services\HospitalConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class HospitalConfigController extends Controller
{
    public function index()
    {
        $config = ApplicationStatu::first();

        if (!$config) {
            $config = ApplicationStatu::create([
                'site_name' => env('APP_NAME', 'Hospital'),
                'version' => '1.0.0',
                'active' => true,
                'debug_mode' => false,
            ]);
        }

        // Get service categories for dropdowns
        $serviceCategories = ServiceCategory::orderBy('category_name')->get();

        // Fetch dynamic models for LLM config
        $llmConfig = is_string($config->llm_config) ? json_decode($config->llm_config, true) : (is_array($config->llm_config) ? $config->llm_config : []);
        $providers = $llmConfig['providers'] ?? [];

        $providerModels = [];
        $gateway = app(\App\Services\LlmGatewayService::class);
        foreach (['gemini', 'anthropic', 'openai', 'ollama', 'huggingface'] as $prov) {
            if (!empty($providers[$prov]['api_key']) || $prov === 'ollama') {
                try {
                    $providerModels[$prov] = Cache::remember("llm_models_{$prov}", 3600, function () use ($gateway, $prov) {
                        return $gateway->listModels($prov);
                    });
                } catch (\Exception $e) {
                    $providerModels[$prov] = [];
                }
            } else {
                $providerModels[$prov] = [];
            }
        }

        // Query Partner EMR SDK Clients and Monitoring Data
        $sdkClients = SdkClient::orderBy('id', 'desc')->get();
        $recentTokenAudits = SdkTokenAudit::orderBy('id', 'desc')->limit(15)->get();
        $recentScribeAudits = AiScribeAudit::with(['patient.user', 'user'])->orderBy('id', 'desc')->limit(15)->get();

        $totalClients = SdkClient::count();
        $activeClients = SdkClient::where('is_active', true)->count();
        $activeTokens = SdkTokenAudit::whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();
        $totalTokensIssued = SdkTokenAudit::count();
        $totalScribeSigned = AiScribeAudit::count();

        // LLM Token Consumption Metrics & Audits
        $totalTokensConsumed = (int) LlmTokenAudit::sum('total_tokens');
        $localScribeTokens = (int) LlmTokenAudit::where('source', 'local_scribe')->sum('total_tokens');
        $apiScribeTokens = (int) LlmTokenAudit::where('source', 'api_scribe')->sum('total_tokens');
        $clientTokensMap = LlmTokenAudit::whereNotNull('client_id')
            ->groupBy('client_id')
            ->selectRaw('client_id, sum(total_tokens) as tokens')
            ->pluck('tokens', 'client_id')
            ->toArray();
        $recentLlmAudits = LlmTokenAudit::with(['client', 'user', 'patient.user'])
            ->orderBy('id', 'desc')
            ->limit(15)
            ->get();

        return view('admin.hospital-config.index', compact(
            'config',
            'serviceCategories',
            'providerModels',
            'sdkClients',
            'recentTokenAudits',
            'recentScribeAudits',
            'totalClients',
            'activeClients',
            'activeTokens',
            'totalTokensIssued',
            'totalScribeSigned',
            'totalTokensConsumed',
            'localScribeTokens',
            'apiScribeTokens',
            'clientTokensMap',
            'recentLlmAudits'
        ));
    }

    public function update(Request $request, HospitalConfigService $configService)
    {
        $category = $request->input('config_category');
        if ($category && HospitalConfigService::isValidCategory($category)) {
            return $this->updateCategory($request, $category, $configService);
        }

        $configService->updateAll($request, auth()->user());

        return redirect()->route('hospital-config.index')
            ->with('success', 'Hospital configuration updated successfully!');
    }

    public function updateCategory(Request $request, string $category, HospitalConfigService $configService)
    {
        $configService->updateCategory($category, $request, auth()->user());
        $label = HospitalConfigService::CATEGORIES[$category] ?? ucfirst($category);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'category' => $category,
                'message' => "{$label} updated successfully!",
            ]);
        }

        return redirect()->to(route('hospital-config.index') . '#cat-' . $category)
            ->with('success', "{$label} updated successfully!");
    }

    /**
     * AJAX probe to test connectivity to WeCare247 instance.
     */
    public function testWeCare(Request $request)
    {
        $config = ApplicationStatu::first();
        $targetUrl = rtrim($request->input('wecare_url') ?: ($config->wecare_url ?? 'http://localhost:3000'), '/');

        if (empty($targetUrl)) {
            return response()->json([
                'status' => false,
                'message' => 'Please provide a WeCare247 platform URL.',
            ], 422);
        }

        $start = microtime(true);

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(5)->get("{$targetUrl}/api/ping");
            $latency = round((microtime(true) - $start) * 1000, 2);

            if ($response->successful()) {
                return response()->json([
                    'status' => true,
                    'message' => 'Successfully connected to WeCare247 platform.',
                    'latency_ms' => $latency,
                    'data' => $response->json(),
                ]);
            }

            return response()->json([
                'status' => false,
                'message' => "WeCare returned HTTP status {$response->status()}",
                'latency_ms' => $latency,
            ], 400);
        } catch (\Throwable $e) {
            $latency = round((microtime(true) - $start) * 1000, 2);

            return response()->json([
                'status' => false,
                'message' => 'Connection probe failed: ' . $e->getMessage(),
                'latency_ms' => $latency,
            ], 500);
        }
    }

    /**
     * Register a new Partner EMR SDK Client.
     */
    public function storeSdkClient(Request $request)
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
            'client_secret' => $rawSecret, // SdkClient model mutator hashes with bcrypt
            'name' => $validated['name'],
            'organization' => $validated['organization'] ?? 'Partner Healthcare Network',
            'allowed_scopes' => $scopes,
            'rate_limit_rpm' => (int) ($validated['rate_limit_rpm'] ?? 120),
            'is_active' => true,
        ]);

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "Partner SDK Client '{$client->name}' registered successfully.")
            ->with('new_client_secret', $rawSecret)
            ->with('new_client_id', $client->client_id);
    }

    /**
     * Toggle an SDK client's active status.
     */
    public function toggleSdkClient(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);
        $client->is_active = !$client->is_active;
        $client->save();

        $statusStr = $client->is_active ? 'activated' : 'deactivated';

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Client '{$client->client_id}' {$statusStr} successfully.");
    }

    /**
     * Rotate an SDK client's secret key.
     */
    public function rotateSdkClientSecret(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);

        $rawSecret = 'sec_' . Str::random(40);
        $client->client_secret = $rawSecret;
        $client->save();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "Secret key for SDK Client '{$client->client_id}' rotated successfully. Please copy the new key now.")
            ->with('new_client_secret', $rawSecret)
            ->with('new_client_id', $client->client_id);
    }

    /**
     * Delete an SDK client.
     */
    public function deleteSdkClient(Request $request, $id)
    {
        $client = SdkClient::findOrFail($id);
        $clientId = $client->client_id;
        $client->delete();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Client '{$clientId}' deleted successfully.");
    }

    /**
     * Revoke an active SDK token session by its JTI.
     */
    public function revokeSdkToken(Request $request, string $jti)
    {
        $tokenAudit = SdkTokenAudit::where('token_jti', $jti)->firstOrFail();
        $tokenAudit->revoked_at = now();
        $tokenAudit->save();

        return redirect()->to(route('hospital-config.index') . '#sdk-settings')
            ->with('success', "SDK Token session '{$jti}' revoked immediately.");
    }
}
