<?php

namespace App\Support;

use App\Models\RemoteSession;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Signs the session tokens the Rust gateway and the Windows engine verify.
 *
 * Wire format matches rust/crates/tracker-remote-common exactly:
 *
 *     base64url(json payload) . hex(hmac_sha256(base64url part))
 *
 * with payload {"v":1,"sid":"<uuid>","device":"<id>","role":"viewer|engine",
 * "exp":<unix seconds>,"jti":"<uuid>"}. The gateway re-checks the signature,
 * the expiry, the role and the single-use jti before it lets a peer attach to
 * a session, so a token is only ever a short-lived capability - the long-lived
 * secret is REMOTE_GATEWAY_SECRET, never a token.
 *
 * Keep every field name and the token version in sync with SessionToken in
 * tracker-remote-common; a mismatch is rejected at the gateway, not here.
 */
final class RemoteSessionToken
{
    /** Mirrors TOKEN_VERSION in tracker-remote-common. */
    public const VERSION = 1;

    /** Mirrors DEFAULT_SESSION_TTL_SECONDS: short-lived on purpose. */
    public const DEFAULT_TTL_SECONDS = 120;

    /**
     * Engine tokens outlive the inbox poll and cover the hard 15-minute
     * session cap in tracker-remote-engine. Viewer tokens stay short because
     * the gateway treats each jti as single-use and the page reconnects with
     * a fresh one.
     */
    public const ENGINE_TTL_SECONDS = 900;

    public const ROLE_VIEWER = 'viewer';

    public const ROLE_ENGINE = 'engine';

    private function __construct() {}

    /**
     * Token for the browser side of a session (single use in the gateway).
     */
    public static function viewer(RemoteSession $session, ?int $ttlSeconds = null): string
    {
        return self::sign($session, self::ROLE_VIEWER, $ttlSeconds);
    }

    /**
     * Token for the agent engine. The engine may reconnect with it, but only
     * one engine connection per session is accepted by the gateway.
     */
    public static function engine(RemoteSession $session, ?int $ttlSeconds = null): string
    {
        return self::sign($session, self::ROLE_ENGINE, $ttlSeconds);
    }

    private static function sign(RemoteSession $session, string $role, ?int $ttlSeconds): string
    {
        $secret = self::secret();

        $payload = json_encode([
            'v' => self::VERSION,
            'sid' => self::sid($session),
            'device' => self::device($session),
            'role' => $role,
            'exp' => time() + ($ttlSeconds ?? self::DEFAULT_TTL_SECONDS),
            'jti' => self::uuid(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            throw new RuntimeException('remote session token payload is not serializable');
        }

        $encoded = self::base64UrlEncode($payload);
        $signature = hash_hmac('sha256', $encoded, $secret);

        return $encoded.'.'.$signature;
    }

    /**
     * Verify a token the way the gateway does: signature, version, expiry and
     * role. Used by tests and by any server-side check before a token leaves
     * this app; replay (jti) is enforced by the gateway, not here.
     *
     * @return array{sid: string, device: string, role: string, exp: int, jti: string}
     *
     * @throws RuntimeException when the token is not acceptable
     */
    public static function verify(string $token, ?string $expectedRole = null): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new RuntimeException('token is malformed');
        }

        [$encoded, $signature] = $parts;
        $expected = hash_hmac('sha256', $encoded, self::secret());
        if (! hash_equals($expected, $signature)) {
            throw new RuntimeException('token signature is invalid');
        }

        $payload = json_decode(self::base64UrlDecode($encoded), true);
        if (! is_array($payload)) {
            throw new RuntimeException('token is malformed');
        }

        if (($payload['v'] ?? null) !== self::VERSION) {
            throw new RuntimeException('unsupported token version');
        }
        if (! isset($payload['sid'], $payload['device'], $payload['role'], $payload['exp'], $payload['jti'])) {
            throw new RuntimeException('token is malformed');
        }
        if (($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('token has expired');
        }
        if ($expectedRole !== null && $payload['role'] !== $expectedRole) {
            throw new RuntimeException('wrong token role: expected '.$expectedRole.', got '.$payload['role']);
        }

        return [
            'sid' => (string) $payload['sid'],
            'device' => (string) $payload['device'],
            'role' => (string) $payload['role'],
            'exp' => (int) $payload['exp'],
            'jti' => (string) $payload['jti'],
        ];
    }

    /**
     * Session UUID shared by both roles' tokens. Created by the uuid
     * migration; null only for rows written before it ran.
     */
    private static function sid(RemoteSession $session): string
    {
        if (blank($session->uuid)) {
            throw new RuntimeException(
                'remote session '.$session->getKey().' has no uuid; run the add_uuid_to_remote_sessions migration'
            );
        }

        return (string) $session->uuid;
    }

    /**
     * Device identity the engine is started with (--device). Prefers the
     * agent registration number (MITO-0001) because that is what the agent
     * passes on the command line; falls back to the asset code so a session
     * created without an agent token still signs.
     */
    private static function device(RemoteSession $session): string
    {
        $device = $session->agentApiToken?->device_id ?: $session->asset?->asset_id;

        if (blank($device)) {
            throw new RuntimeException(
                'remote session '.$session->getKey().' has no device identity (no agent device_id, no asset code)'
            );
        }

        return (string) $device;
    }

    private static function secret(): string
    {
        $secret = (string) config('services.remote.gateway_secret');

        if ($secret === '') {
            throw new RuntimeException(
                'REMOTE_GATEWAY_SECRET is not configured; remote session tokens cannot be signed'
            );
        }

        return $secret;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new InvalidArgumentException('value is not valid base64url');
        }

        return $decoded;
    }

    private static function uuid(): string
    {
        return (string) Str::uuid();
    }
}
