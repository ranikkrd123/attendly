<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\HrmsTestCase;

class AuthTest extends HrmsTestCase
{
    private function token(User $user): string
    {
        return $user->createToken('t', ['*'], now()->addHour())->plainTextToken;
    }

    /** A request that carries only this token. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->defaultCookies = [];

        return $this->withToken($token);
    }

    /** Continue in the same browser: only the session cookie carries over. */
    private function browser($response): static
    {
        $cookie = $response->getCookie(config('session.cookie'));
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('auth.driver');
        $this->flushHeaders();

        return $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue())->withHeaders(self::BROWSER);
    }

    private function signIn(string $email, string $password = self::PASSWORD, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password], $headers);
    }

    public function test_api_login_gives_an_expiring_token(): void
    {
        $user = $this->employee()->user;
        $token = $this->signIn($user->email)->assertOk()->json('token');

        $this->assertNotNull($token);
        $this->bearer($token)->getJson('/api/auth/user')->assertOk()->assertJsonPath('user.email', $user->email);

        $this->travel(721)->minutes();
        $this->bearer($token)->getJson('/api/auth/user')->assertUnauthorized();
    }

    public function test_browser_login_uses_a_session_and_returns_no_token(): void
    {
        $user = $this->employee()->user;

        $this->signIn($user->email, headers: self::BROWSER)->assertOk()->assertJsonPath('token', null);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_browser_logout_ends_the_session_and_any_token_sent_with_it(): void
    {
        $user = $this->employee()->user;
        $old = $this->token($user);
        $login = $this->signIn($user->email, headers: self::BROWSER)->assertOk();
        $this->browser($login)->getJson('/api/auth/user')->assertOk();

        $this->browser($login)->postJson('/api/auth/logout', [], ['Authorization' => "Bearer {$old}"])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        // A copy of the old cookie no longer works.
        $this->browser($login)->getJson('/api/auth/user')->assertUnauthorized();
    }

    public function test_api_logout_deletes_only_the_current_token(): void
    {
        $user = $this->employee()->user;
        [$a, $b] = [$this->token($user), $this->token($user)];

        $this->bearer($a)->postJson('/api/auth/logout')->assertOk();

        $this->bearer($a)->getJson('/api/auth/user')->assertUnauthorized();
        $this->bearer($b)->getJson('/api/auth/user')->assertOk();
    }

    public function test_login_is_limited_after_five_failures(): void
    {
        $user = $this->employee()->user;

        for ($i = 0; $i < 5; $i++) {
            $this->signIn($user->email, 'wrong')->assertUnprocessable();
        }

        $this->signIn($user->email)->assertStatus(429)->assertHeader('Retry-After');
        $this->travel(6)->minutes();
        $this->signIn($user->email)->assertOk();
    }

    public function test_one_address_cannot_try_many_accounts(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->signIn("person{$i}@example.test", 'wrong')->assertUnprocessable();
        }

        $this->signIn('another@example.test', 'wrong')->assertStatus(429);
    }

    public function test_inactive_people_cannot_sign_in_or_keep_using_a_token(): void
    {
        $employee = $this->employee();
        $token = $this->token($employee->user);
        $employee->update(['status' => 'inactive']);

        $this->bearer($token)->getJson('/api/auth/user')->assertUnauthorized();
        $this->assertSame(0, $employee->user->tokens()->count());
        $this->flushHeaders();
        $this->signIn($employee->email)->assertUnprocessable()->assertJsonPath('errors.email.0', 'This account is inactive. Contact HR.');

        $disabled = $this->user('hr');
        $disabled->forceFill(['is_active' => false])->save();
        $this->signIn($disabled->email)->assertUnprocessable();
        // A wrong password must not reveal that the account is inactive.
        $this->signIn($disabled->email, 'wrong')->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');
    }

    public function test_changing_the_password_ends_all_other_access(): void
    {
        $user = $this->employee()->user;
        $token = $this->token($user);
        $first = $this->signIn($user->email, headers: self::BROWSER)->assertOk();
        $second = $this->signIn($user->email, headers: self::BROWSER)->assertOk();

        $new = 'Brand-New-Pass-2';
        $changed = $this->browser($first)->putJson('/api/auth/password', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        // The browser that made the change stays signed in. The other one does not.
        $this->browser($changed)->getJson('/api/auth/user')->assertOk();
        $this->browser($second)->getJson('/api/auth/user')->assertUnauthorized();
        $this->bearer($token)->getJson('/api/auth/user')->assertUnauthorized();
        $this->flushHeaders();
        $this->signIn($user->email)->assertUnprocessable();
        $this->signIn($user->email, $new)->assertOk();
    }

    public function test_weak_passwords_are_refused(): void
    {
        $user = $this->employee()->user;

        foreach (['password', 'password123', 'Password@2026', 'short1', 'onlyletters', '1234567890'] as $weak) {
            $this->as($user)->putJson('/api/auth/password', ['current_password' => self::PASSWORD, 'password' => $weak, 'password_confirmation' => $weak])
                ->assertUnprocessable();
        }
    }

    public function test_forgot_password_answers_the_same_for_every_address(): void
    {
        Notification::fake();
        $user = $this->employee()->user;
        $inactive = $this->employee('E2', ['status' => 'inactive'])->user;

        $replies = collect([$user->email, 'nobody@example.test', $inactive->email])
            ->map(fn ($email) => $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertOk()->getContent());

        $this->assertCount(1, $replies->unique());
        Notification::assertSentTo($user, ResetPassword::class, fn ($n) => str_starts_with($n->toMail($user)->actionUrl, 'http://localhost/reset-password#token='));
        Notification::assertNotSentTo($inactive, ResetPassword::class);
    }

    public function test_a_mail_failure_is_not_shown(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->postJson('/api/auth/forgot-password', ['email' => $this->employee()->email])->assertOk();
    }

    public function test_a_reset_link_is_never_written_to_the_log(): void
    {
        $user = $this->employee()->user;
        \Illuminate\Support\Facades\Log::spy();

        foreach (['log', 'failover'] as $mailer) { // failover falls back to the log mailer
            config(['mail.default' => $mailer]);
            $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();
        }

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->atLeast()->twice()
            ->with('Password reset email not sent: MAIL_MAILER writes to the log.', ['user_id' => $user->id]);
    }

    public function test_a_reset_link_expires_after_an_hour(): void
    {
        $user = $this->employee()->user;
        $reset = ['email' => $user->email, 'token' => Password::createToken($user), 'password' => 'Fresh-Start-2468', 'password_confirmation' => 'Fresh-Start-2468'];
        $this->travel(61)->minutes();
        $this->postJson('/api/auth/reset-password', $reset)->assertUnprocessable();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    public function test_password_reset_works_once_and_ends_all_access(): void
    {
        $user = $this->employee()->user;
        $token = $this->token($user);
        $reset = Password::createToken($user);
        $new = 'Reset-Pass-3456';
        $body = ['token' => $reset, 'email' => $user->email, 'password' => $new, 'password_confirmation' => $new];

        $this->postJson('/api/auth/reset-password', ['token' => 'bad'] + $body)->assertUnprocessable();
        $this->postJson('/api/auth/reset-password', $body)->assertOk();
        $this->assertTrue(Hash::check($new, $user->fresh()->password));
        $this->postJson('/api/auth/reset-password', $body)->assertUnprocessable();
        $this->bearer($token)->getJson('/api/auth/user')->assertUnauthorized();
    }

    public function test_reset_failures_do_not_reveal_which_emails_exist(): void
    {
        $body = ['token' => 'bad', 'password' => 'Some-Pass-1234', 'password_confirmation' => 'Some-Pass-1234'];

        $known = $this->postJson('/api/auth/reset-password', $body + ['email' => $this->employee()->email])->assertUnprocessable();
        $unknown = $this->postJson('/api/auth/reset-password', $body + ['email' => 'nobody@example.test'])->assertUnprocessable();

        $this->assertSame($known->getContent(), $unknown->getContent());
    }

    public function test_sign_in_events_are_audited_without_passwords(): void
    {
        $user = $this->employee()->user;
        $this->signIn($user->email, 'wrong-secret');
        $this->signIn($user->email);

        $this->assertSame(['auth.login', 'auth.login_failed'], AuditLog::orderBy('action')->pluck('action')->all());
        $this->assertStringNotContainsString('wrong-secret', AuditLog::all()->toJson());
    }
}
