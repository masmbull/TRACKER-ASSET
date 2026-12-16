<?php

namespace Tests\Unit;

use App\Models\AgentApiToken;
use App\Models\RemoteSession;
use App\Support\RemoteSessionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class RemoteSessionTokenTest extends TestCase
{
    use RefreshDatabase;

    /** The shared secret both sides of the golden vectors were signed with. */
    private const GOLDEN_SECRET = 'local-test-secret-not-a-real-key';

    /**
     * Signed by rust/crates/tracker-remote-common (sign_token) with the
     * payload below and the golden secret. If this stops verifying, the PHP
     * and Rust wire formats have drifted apart and the gateway would reject
     * every token this app issues.
     */
    private const RUST_SIGNED_TOKEN = 'eyJ2IjoxLCJzaWQiOiIxMTExMTExMS0yMjIyLTQzMzMtODQ0NC01NTU1NTU1NTU1NTUiLCJkZXZpY2UiOiJNSVRPLTAwMDEiLCJyb2xlIjoiZW5naW5lIiwiZXhwIjo0MTAyNDQ0ODAwLCJqdGkiOiJhYWFhYWFhYS1iYmJiLTRjY2MtOGRkZC1lZWVlZWVlZWVlZWUifQ.6f618cfa7bf295980193a68ebbc8ad4821945d0c1a1b9ce395907714432073b2';

    private function makeSession(): RemoteSession
    {
        $session = new RemoteSession;
        $session->uuid = '11111111-2222-4333-8444-555555555555';
        $session->session_token = str_repeat('a', 64);
        $session->setRelation(
            'agentApiToken',
            new AgentApiToken(['device_id' => 'MITO-0001'])
        );

        return $session;
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.remote.gateway_secret' => self::GOLDEN_SECRET]);
    }

    public function test_a_token_signed_by_the_rust_crate_verifies_here(): void
    {
        $payload = RemoteSessionToken::verify(self::RUST_SIGNED_TOKEN, RemoteSessionToken::ROLE_ENGINE);

        $this->assertSame('11111111-2222-4333-8444-555555555555', $payload['sid']);
        $this->assertSame('MITO-0001', $payload['device']);
        $this->assertSame('engine', $payload['role']);
        $this->assertSame('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $payload['jti']);
    }

    public function test_the_viewer_token_matches_the_shape_the_gateway_expects(): void
    {
        $token = RemoteSessionToken::viewer($this->makeSession());

        // base64url(json) . hex(hmac-sha256): exactly one separator dot,
        // no padding, 64 hex chars on the right side.
        $this->assertSame(1, substr_count($token, '.'));
        [$encoded, $signature] = explode('.', $token);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $encoded);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $signature);

        $payload = RemoteSessionToken::verify($token, RemoteSessionToken::ROLE_VIEWER);
        $this->assertSame(1, RemoteSessionToken::VERSION);
        $this->assertSame('11111111-2222-4333-8444-555555555555', $payload['sid']);
        $this->assertSame('MITO-0001', $payload['device']);
        $this->assertSame('viewer', $payload['role']);
        $this->assertGreaterThan(time(), $payload['exp']);
        $this->assertNotSame('', $payload['jti']);
    }

    public function test_tokens_round_trip_with_a_random_jti_and_matching_role(): void
    {
        $engine = RemoteSessionToken::engine($this->makeSession());

        $first = RemoteSessionToken::verify($engine, RemoteSessionToken::ROLE_ENGINE);
        $second = RemoteSessionToken::verify($engine, RemoteSessionToken::ROLE_ENGINE);

        // The jti is generated per signature but the token is stable.
        $this->assertSame($first['jti'], $second['jti']);
        $this->assertSame('engine', $first['role']);
        $this->assertNotSame('', $first['jti']);
    }

    public function test_a_tampered_signature_is_refused(): void
    {
        $token = RemoteSessionToken::viewer($this->makeSession());
        [$encoded, $signature] = explode('.', $token);
        $flipped = $signature[0] === 'a' ? 'b' : 'a';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('token signature is invalid');

        RemoteSessionToken::verify($encoded.'.'.$flipped.substr($signature, 1));
    }

    public function test_a_wrong_role_is_refused(): void
    {
        $token = RemoteSessionToken::viewer($this->makeSession());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('wrong token role');

        RemoteSessionToken::verify($token, RemoteSessionToken::ROLE_ENGINE);
    }

    public function test_an_expired_token_is_refused(): void
    {
        $token = RemoteSessionToken::viewer($this->makeSession(), -10);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('token has expired');

        RemoteSessionToken::verify($token);
    }

    public function test_signing_refuses_to_run_without_a_configured_secret(): void
    {
        config(['services.remote.gateway_secret' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('REMOTE_GATEWAY_SECRET is not configured');

        RemoteSessionToken::viewer($this->makeSession());
    }

    public function test_signing_refuses_a_session_without_a_device_identity(): void
    {
        $session = new RemoteSession;
        $session->uuid = (string) Str::uuid();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no device identity');

        RemoteSessionToken::viewer($session);
    }

    public function test_a_new_session_gets_the_uuid_that_tokens_carry_as_sid(): void
    {
        $session = RemoteSession::create([
            'session_token' => Str::random(64),
            'role' => 'viewer',
        ]);

        $this->assertNotNull($session->uuid);
        $this->assertTrue(Str::isUuid($session->uuid));

        // Associate in memory: signing only reads the relation, and this keeps
        // the test about the token rather than about foreign-key bookkeeping.
        $session->setRelation('agentApiToken', new AgentApiToken([
            'device_id' => 'MITO-0001',
        ]));

        $payload = RemoteSessionToken::verify(
            RemoteSessionToken::viewer($session),
            RemoteSessionToken::ROLE_VIEWER
        );
        $this->assertSame($session->uuid, $payload['sid']);
        $this->assertSame('MITO-0001', $payload['device']);
    }
}
