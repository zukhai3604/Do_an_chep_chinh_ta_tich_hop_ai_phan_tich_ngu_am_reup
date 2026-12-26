<?php

namespace App\Services\Push;

use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmPushService
{
    private ?string $accessToken = null;

    private ?int $tokenExpiresAt = null;

    public function isEnabled(): bool
    {
        if (! config('firebase.enabled')) {
            return false;
        }

        $credentialsPath = config('firebase.credentials');
        $projectId = config('firebase.project_id');

        return filled($projectId)
            && filled($credentialsPath)
            && is_readable($credentialsPath);
    }


    public function sendToUser(string $userId, array $payload): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $user = User::query()->find($userId);
        if ($user === null || $user->push_notifications_enabled === false) {
            return;
        }

        $tokens = UserDeviceToken::query()
            ->where('user_id', $userId)
            ->pluck('token');

        if ($tokens->isEmpty()) {
            Log::info('FCM skipped: no device token', ['user_id' => $userId]);

            return;
        }

        $this->sendToTokens($tokens->all(), $payload);
    }


    public function sendToToken(string $token, array $payload): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $accessToken = $this->getAccessToken();
        if ($accessToken === null) {
            return;
        }

        $projectId = config('firebase.project_id');
        $data = array_filter([
            'target_url' => $payload['target_url'] ?? '',
            'type' => $payload['type'] ?? 'info',
        ], fn ($value) => $value !== null && $value !== '');

        $response = Http::withToken($accessToken)
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $payload['title'],
                        'body' => $payload['body'],
                    ],
                    'data' => $data,
                    'android' => [
                        'priority' => 'HIGH',
                    ],
                ],
            ]);

        if ($response->failed()) {
            Log::warning('FCM push failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            if (in_array($response->status(), [404, 410], true)) {
                UserDeviceToken::query()->where('token', $token)->delete();
            }
        }
    }


    public function sendToUsers(array $userIds, array $payload): void
    {
        if (! $this->isEnabled() || empty($userIds)) {
            return;
        }


        $activeUserIds = User::query()
            ->whereIn('id', array_unique($userIds))
            ->where('status', 'active')
            ->where('push_notifications_enabled', true)
            ->pluck('id')
            ->all();

        if (empty($activeUserIds)) {
            return;
        }


        $tokens = UserDeviceToken::query()
            ->whereIn('user_id', $activeUserIds)
            ->pluck('token')
            ->all();

        if (empty($tokens)) {
            return;
        }

        $this->sendToTokens($tokens, $payload);
    }


    public function sendToTokens(array $tokens, array $payload): void
    {
        if (! $this->isEnabled() || empty($tokens)) {
            return;
        }

        $accessToken = $this->getAccessToken();
        if ($accessToken === null) {
            return;
        }

        $projectId = config('firebase.project_id');
        $data = array_filter([
            'target_url' => $payload['target_url'] ?? '',
            'type' => $payload['type'] ?? 'info',
        ], fn ($value) => $value !== null && $value !== '');

        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";


        $tokenChunks = array_chunk(array_unique($tokens), 500);

        foreach ($tokenChunks as $chunk) {
            $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($chunk, $accessToken, $url, $payload, $data) {
                foreach ($chunk as $index => $token) {
                    $pool->as('token_' . $index)->withToken($accessToken)
                        ->post($url, [
                            'message' => [
                                'token' => $token,
                                'notification' => [
                                    'title' => $payload['title'],
                                    'body' => $payload['body'],
                                ],
                                'data' => $data,
                                'android' => [
                                    'priority' => 'HIGH',
                                ],
                            ],
                        ]);
                }
            });


            $staleTokens = [];
            foreach ($responses as $key => $response) {
                if ($response instanceof \Illuminate\Http\Client\Response) {
                    $index = (int) str_replace('token_', '', $key);
                    $token = $chunk[$index] ?? null;

                    if ($response->failed()) {
                        Log::warning('FCM parallel push failed', [
                            'status' => $response->status(),
                            'body' => $response->body(),
                            'token' => $token,
                        ]);

                        if ($token && in_array($response->status(), [404, 410], true)) {
                            $staleTokens[] = $token;
                        }
                    }
                }
            }

            if (!empty($staleTokens)) {
                UserDeviceToken::query()->whereIn('token', $staleTokens)->delete();
            }
        }
    }

    private function getAccessToken(): ?string
    {
        if ($this->accessToken !== null && $this->tokenExpiresAt !== null && time() < $this->tokenExpiresAt - 60) {
            return $this->accessToken;
        }

        $credentialsPath = config('firebase.credentials');
        if (! is_readable($credentialsPath)) {
            return null;
        }

        $credentials = json_decode((string) file_get_contents($credentialsPath), true);
        if (! is_array($credentials)) {
            return null;
        }

        $jwt = $this->buildJwt($credentials);
        if ($jwt === null) {
            return null;
        }

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        if ($response->failed()) {
            Log::warning('FCM OAuth token request failed', ['body' => $response->body()]);

            return null;
        }

        $this->accessToken = $response->json('access_token');
        $expiresIn = (int) $response->json('expires_in', 3600);
        $this->tokenExpiresAt = time() + $expiresIn;

        return $this->accessToken;
    }


    private function buildJwt(array $credentials): ?string
    {
        $clientEmail = $credentials['client_email'] ?? null;
        $privateKey = $credentials['private_key'] ?? null;

        if (! is_string($clientEmail) || ! is_string($privateKey)) {
            return null;
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claimSet = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $unsigned = "{$header}.{$claimSet}";
        $signature = '';
        $signed = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $signed) {
            return null;
        }

        return $unsigned . '.' . $this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
