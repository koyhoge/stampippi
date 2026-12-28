<?php

namespace Tests\Feature;

use App\Models\StampRally;
use App\Models\User;
use App\Services\DbWakeService;
use App\Services\GuestSnapshotStore;
use App\Services\LoginSessionDetector;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuestSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private GuestSnapshotStore $snapshots;

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapshots = app(GuestSnapshotStore::class);
    }

    private function makeUser(string $handle): User
    {
        return User::create([
            'handle' => $handle,
            'name' => 'Snapshot User',
            'email' => $handle.'@example.com',
            'password' => 'password',
        ]);
    }

    private function seedSnapshot(string $path, string $html): void
    {
        $this->snapshots->put($this->snapshots->keyFor(Request::create($path)), $html);
    }

    /**
     * Writes a server-side session carrying the auth key, the way the
     * session guard stores it after a real login, and returns its id.
     */
    private function fabricateLoginSession(User $user): string
    {
        $sessionId = Str::random(40);

        app('session')->driver()->getHandler()->write($sessionId, serialize([
            '_token' => Str::random(40),
            'login_web_'.sha1(SessionGuard::class) => $user->id,
        ]));

        return $sessionId;
    }

    public function test_guest_is_served_the_seeded_snapshot(): void
    {
        $this->seedSnapshot('/privacy', '<html><body>SEEDED-SNAPSHOT</body></html>');

        $response = $this->get('/privacy');

        $response->assertOk();
        $response->assertHeader('X-Guest-Snapshot', 'hit');
        $response->assertSee('SEEDED-SNAPSHOT', false);
    }

    public function test_junk_paths_get_a_static_404(): void
    {
        foreach (['/wp-login.php', '/.env', '/.git/config'] as $path) {
            $response = $this->get($path);

            $response->assertNotFound();
            // The header proves the static short-circuit answered, not
            // the router's regular 404 handling.
            $response->assertHeader('X-Guest-Snapshot', 'blocked');
        }
    }

    public function test_oauth_callback_without_code_and_state_does_not_touch_the_wake_gate(): void
    {
        $this->mock(DbWakeService::class, function ($mock) {
            $mock->shouldNotReceive('probe');
            $mock->shouldNotReceive('flagPresent');
            $mock->shouldNotReceive('markAwake');
        });

        // Without code/state the callback cannot log anyone in; it just
        // redirects back to the login page, and the wake-up gate (which
        // would call DbWakeService) must stay out of it entirely.
        $this->get('/auth/google/callback')->assertRedirect(route('login'));
    }

    public function test_request_with_a_login_session_is_treated_as_logged_in(): void
    {
        // The detector reads the raw session payload from the session
        // handler, the way production (redis) serves it. The array
        // driver used by the rest of the suite keeps session data in
        // the in-memory store only and never writes it to its
        // handler, so this test switches to a persistent driver to
        // exercise the same path production takes.
        config(['session.driver' => 'file', 'session.default' => 'file']);

        $user = $this->makeUser('snapshot_member');
        $sessionId = $this->fabricateLoginSession($user);

        // Detector level: the login key is found through the encrypted
        // session cookie, without starting the session or using the DB.
        // The cookie value uses the framework's real format,
        // "<hash>|<session id>".
        $request = Request::create('/', 'GET', [], [
            config('session.cookie') => app('encrypter')->encrypt('hashprefix|'.$sessionId, false),
        ]);
        $this->assertSame(
            LoginSessionDetector::LOGGED_IN,
            app(LoginSessionDetector::class)->classify($request)
        );

        // HTTP level: log in for real through the dev login endpoint
        // (dev tools are enabled in the testing environment) and
        // present the session cookie from its response on the next
        // request, exactly as a browser would. The request must
        // bypass the guest snapshot and reach the personalized flow
        // (home redirects members to their dashboard).
        $loginResponse = $this->post('/dev-login', ['user_id' => $user->id]);
        $loginResponse->assertRedirect(route('dashboard'));

        $sessionCookie = collect($loginResponse->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($sessionCookie, 'Dev login did not set a session cookie.');

        $this->seedSnapshot('/', '<html><body>GUEST-SNAPSHOT</body></html>');

        $response = $this->withUnencryptedCookie(
            config('session.cookie'),
            $sessionCookie->getValue()
        )->get('/');

        // Header first: if this fails, the snapshot was wrongly
        // served; if only the redirect fails, the session itself was
        // not picked up by the auth guard downstream.
        $response->assertHeaderMissing('X-Guest-Snapshot');
        $response->assertRedirect(route('dashboard'));
    }

    public function test_guest_render_is_captured_and_then_served_as_snapshot(): void
    {
        $key = $this->snapshots->keyFor(Request::create('/privacy'));
        $this->assertNull($this->snapshots->get($key));

        // First visit renders the real page and captures it.
        $this->get('/privacy')->assertOk();
        $this->assertNotNull($this->snapshots->get($key));

        // Second visit is answered from the snapshot.
        $this->get('/privacy')
            ->assertOk()
            ->assertHeader('X-Guest-Snapshot', 'hit');
    }

    public function test_content_change_invalidates_snapshots(): void
    {
        $admin = $this->makeUser('snapshot_admin');
        $key = $this->snapshots->keyFor(Request::create('/privacy'));

        $this->seedSnapshot('/privacy', '<html><body>SEEDED-SNAPSHOT</body></html>');
        $this->assertNotNull($this->snapshots->get($key));

        StampRally::create([
            'creator_id' => $admin->id,
            'title' => '無効化テストラリー',
            'slug' => 'invalidation-rally',
            'visibility' => 'public',
            'completion_condition' => 'all',
        ]);

        $this->assertNull($this->snapshots->get($key));
    }
}
