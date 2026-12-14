<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class FirebaseTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /**
     * Verify a Firebase ID token (JWT) and return its verified payload claims.
     *
     * @return array{email: string, email_verified: bool, sub: string, name?: string}
     */
    public function verify(string $idToken): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new \RuntimeException('Invalid Firebase ID token format.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        $signature = $this->base64UrlDecode($sigB64);

        if (! is_array($header) || ! is_array($payload)) {
            throw new \RuntimeException('Malformed Firebase token claims.');
        }

        $projectId = trim((string) (
            Setting::query()->where('key', 'firebase_project_id')->value('value')
            ?: env('FIREBASE_PROJECT_ID', 'test-754aa')
        ));
        $apiKey = trim((string) (
            Setting::query()->where('key', 'firebase_api_key')->value('value')
            ?: env('FIREBASE_API_KEY', 'AIzaSyCKRyx46EBZHOBUDJwzCvxUUBQFbOUU2fs')
        ));

        // 1. Validate standard Firebase JWT claims
        $now = time();
        if (($payload['exp'] ?? 0) <= $now) {
            throw new \RuntimeException('Firebase session expired. Please sign in again.');
        }
        if (($payload['iat'] ?? 0) > $now + 300) {
            throw new \RuntimeException('Firebase token issued in the future.');
        }
        if ($projectId !== '') {
            if (($payload['aud'] ?? '') !== $projectId) {
                throw new \RuntimeException('Firebase token audience does not match configured Project ID.');
            }
            if (($payload['iss'] ?? '') !== "https://securetoken.google.com/{$projectId}") {
                throw new \RuntimeException('Firebase token issuer mismatch.');
            }
        }

        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if ($email === '') {
            throw new \RuntimeException('Firebase account did not provide an email address.');
        }

        // 2. Cryptographic RS256 verification against Google x509 public certs
        $kid = (string) ($header['kid'] ?? '');
        $verified = false;

        if ($kid !== '' && ($header['alg'] ?? '') === 'RS256' && function_exists('openssl_verify')) {
            $certs = $this->getGoogleCerts();
            if (isset($certs[$kid])) {
                $pubKey = openssl_pkey_get_public($certs[$kid]);
                if ($pubKey !== false) {
                    $signedInput = "{$headerB64}.{$payloadB64}";
                    $ok = openssl_verify($signedInput, $signature, $pubKey, OPENSSL_ALGO_SHA256);
                    if ($ok === 1) {
                        $verified = true;
                    }
                }
            }
        }

        // 3. Fallback / secondary validation via Firebase Identity Toolkit accounts:lookup
        if (! $verified && $apiKey !== '') {
            $resp = Http::timeout(10)->post(
                "https://identitytoolkit.googleapis.com/v1/accounts:lookup?key={$apiKey}",
                ['idToken' => $idToken]
            );
            if ($resp->successful()) {
                $users = $resp->json('users');
                $first = is_array($users) ? ($users[0] ?? null) : null;
                if (is_array($first) && strtolower((string) ($first['email'] ?? '')) === $email) {
                    $verified = true;
                }
            }
        }

        if (! $verified) {
            throw new \RuntimeException('Unable to cryptographically verify Firebase ID token.');
        }

        return [
            'email' => $email,
            'email_verified' => (bool) ($payload['email_verified'] ?? false),
            'sub' => (string) ($payload['sub'] ?? ''),
            'name' => (string) ($payload['name'] ?? ''),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function getGoogleCerts(): array
    {
        return Cache::remember('firebase_google_x509_certs', 3600, function () {
            $resp = Http::timeout(10)->get(self::CERTS_URL);
            if ($resp->failed() || ! is_array($resp->json())) {
                return [];
            }

            return $resp->json();
        });
    }

    private function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($input, '-_', '+/')) ?: '';
    }
}
