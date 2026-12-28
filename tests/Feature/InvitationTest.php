<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmployeeInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\HrmsTestCase;

class InvitationTest extends HrmsTestCase
{
    private const NEW = 'Chosen-Pass-3456';

    private function payload(array $extra = []): array
    {
        return ['employee_code' => 'N1', 'first_name' => 'New', 'last_name' => 'Person', 'email' => 'new@example.test',
            'status' => 'active', 'create_account' => true, 'send_invitation' => true, ...$extra];
    }

    /** Create an invited employee and return the link's query values. */
    private function invited(): array
    {
        Notification::fake();
        $this->as($this->user('hr'))->postJson('/api/employees', $this->payload())
            ->assertCreated()->assertJsonPath('invitation_sent', true);
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $url = null;
        Notification::assertSentTo($user, EmployeeInvitation::class, function ($n) use ($user, &$url) {
            $url = $n->toMail($user)->actionUrl;

            return true;
        });
        $this->assertStringStartsWith('http://localhost/reset-password#', $url);
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $query);

        return $query;
    }

    private function setPassword(array $query, array $extra = [])
    {
        return $this->postJson('/api/auth/reset-password', [...$query, 'password' => self::NEW, 'password_confirmation' => self::NEW, ...$extra]);
    }

    public function test_the_invitation_link_sets_the_password_once(): void
    {
        $query = $this->invited();
        $this->assertSame('1', $query['invitation']);

        $this->setPassword($query)->assertOk();
        $this->assertTrue(Hash::check(self::NEW, User::where('email', 'new@example.test')->value('password')));
        $this->setPassword($query)->assertUnprocessable();
        $this->assertStringNotContainsString($query['token'], AuditLog::all()->toJson());
    }

    public function test_an_invitation_outlasts_a_reset_link_but_expires_after_72_hours(): void
    {
        $query = $this->invited();
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->travel(71)->hours();
        $this->assertTrue(Password::broker('invitations')->tokenExists($user, $query['token']));
        $this->travel(2)->hours();
        $this->setPassword($query)->assertUnprocessable();
    }

    public function test_a_reset_link_expires_after_an_hour_and_cannot_pass_as_an_invitation(): void
    {
        $user = $this->employee()->user;
        $query = ['email' => $user->email, 'token' => Password::createToken($user)];
        $this->setPassword($query, ['invitation' => true])->assertUnprocessable();
        $this->travel(61)->minutes();
        $this->setPassword($query)->assertUnprocessable();
    }

    public function test_setting_a_password_another_way_cancels_the_invitation(): void
    {
        $query = $this->invited();
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->setPassword(['email' => $user->email, 'token' => Password::createToken($user)])->assertOk();
        $this->setPassword($query)->assertUnprocessable();
    }

    public function test_an_employee_without_a_login_can_be_invited_later_but_only_once(): void
    {
        Notification::fake();
        $hr = $this->user('hr');
        $id = $this->as($hr)->postJson('/api/employees', $this->payload(['create_account' => false]))
            ->assertCreated()->assertJsonPath('invitation_sent', null)->json('data.id');
        Notification::assertNothingSent();

        $this->as($hr)->putJson("/api/employees/{$id}", $this->payload())->assertOk()->assertJsonPath('invitation_sent', true);
        $this->as($hr)->putJson("/api/employees/{$id}", $this->payload())->assertOk()->assertJsonPath('invitation_sent', null);
        Notification::assertSentTimes(EmployeeInvitation::class, 1);
    }

    public function test_a_mail_failure_keeps_the_employee_and_tells_hr(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->as($this->user('hr'))->postJson('/api/employees', $this->payload())
            ->assertCreated()->assertJsonPath('invitation_sent', false);
        $this->assertDatabaseHas('users', ['email' => 'new@example.test']);
    }

    /** The link's values from the newest invitation sent to this user. */
    private function latestLink(User $user): array
    {
        $url = Notification::sent($user, EmployeeInvitation::class)->last()->toMail($user)->actionUrl;
        parse_str(parse_url($url, PHP_URL_FRAGMENT), $values);

        return $values;
    }

    public function test_resending_replaces_the_link_and_revoking_ends_it(): void
    {
        $first = $this->invited();
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $hr = $this->user('hr');
        $url = "/api/employees/{$user->employee->id}/invitation";
        $this->as($hr)->getJson('/api/employees')->assertJsonPath('data.0.user.invited_at', fn ($at) => $at !== null);

        $this->as($hr)->postJson($url)->assertOk();
        $second = $this->latestLink($user);
        $this->assertNotSame($first['token'], $second['token']);
        $this->setPassword($first)->assertUnprocessable();

        $this->as($hr)->deleteJson($url)->assertOk();
        $this->setPassword($second)->assertUnprocessable();
        $this->assertDatabaseMissing('invitation_tokens', ['email' => $user->email]);

        $this->as($hr)->postJson($url)->assertOk();
        $this->setPassword($this->latestLink($user))->assertOk();

        // Once a password is chosen there is nothing left to resend or revoke.
        $this->assertNull($user->fresh()->invited_at);
        $this->as($hr)->postJson($url)->assertUnprocessable();
        $this->as($hr)->deleteJson($url)->assertUnprocessable();
        $this->assertSame(3, AuditLog::where('action', 'auth.invitation_sent')->count());
        $this->assertSame(1, AuditLog::where('action', 'auth.invitation_revoked')->count());
    }

    public function test_archiving_or_changing_the_email_ends_open_links(): void
    {
        $link = $this->invited();
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $hr = $this->user('hr');
        $this->as($hr)->putJson("/api/employees/{$user->employee->id}", $this->payload(['email' => 'moved@example.test']))->assertOk();
        $this->setPassword($link)->assertUnprocessable();
        $this->assertDatabaseCount('invitation_tokens', 0);

        $user->refresh();
        $this->as($hr)->postJson("/api/employees/{$user->employee->id}/invitation")->assertOk();
        $link = $this->latestLink($user);
        $this->as($hr)->postJson("/api/employees/{$user->employee->id}/archive", ['exit_date' => '2026-07-15', 'reason' => 'Left'])->assertOk();
        $this->setPassword($link)->assertUnprocessable();
        $this->as($hr)->postJson("/api/employees/{$user->employee->id}/invitation")->assertUnprocessable();
    }

    public function test_tokens_are_stored_only_as_hashes(): void
    {
        $link = $this->invited();
        $stored = DB::table('invitation_tokens')->value('token');
        $this->assertNotSame($link['token'], $stored);
        $this->assertTrue(Hash::check($link['token'], $stored));

        $user = $this->employee()->user;
        $raw = Password::createToken($user);
        $this->assertTrue(Hash::check($raw, DB::table('password_reset_tokens')->value('token')));
        $this->assertFalse(DB::table('password_reset_tokens')->where('token', $raw)->exists());
    }

    /** Writes to a real log file, with every way a link could get there. */
    public function test_links_and_tokens_never_reach_the_application_log(): void
    {
        $file = storage_path('logs/token-test-'.getmypid().'.log');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $file, 'logging.channels.single.level' => 'debug']);
        Log::forgetChannel('single');
        $user = $this->employee()->user;
        $forgot = fn () => $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk();

        try {
            foreach (['log', 'failover'] as $mailer) {
                config(['mail.default' => $mailer]);
                $this->as($this->user('hr'))->postJson('/api/employees', $this->payload(['employee_code' => $mailer, 'email' => "{$mailer}@example.test"]))
                    ->assertCreated()->assertJsonPath('invitation_sent', false);
                $forgot();
            }

            // A mail server that quotes the whole message in its refusal.
            $seen = [];
            Mail::extend('refusing', function () use (&$seen) {
                return new class($seen) extends AbstractTransport
                {
                    public function __construct(private array &$seen)
                    {
                        parent::__construct();
                    }

                    protected function doSend(SentMessage $message): void
                    {
                        $body = $message->getOriginalMessage()->getHtmlBody();
                        preg_match('/token=([a-f0-9]{64})/', $body, $m);
                        $this->seen[] = $m[1];
                        throw new TransportException('554 refused: '.$body);
                    }

                    public function __toString(): string
                    {
                        return 'refusing';
                    }
                };
            });
            config(['mail.default' => 'refusing', 'mail.mailers.refusing' => ['transport' => 'refusing']]);
            $this->as($this->user('hr'))->postJson('/api/employees', $this->payload())->assertCreated()->assertJsonPath('invitation_sent', false);
            $forgot();

            $log = (string) file_get_contents($file);
        } finally {
            Log::forgetChannel('single');
            @unlink($file);
        }

        $this->assertGreaterThanOrEqual(2, count($seen));
        foreach ($seen as $token) {
            $this->assertStringNotContainsString($token, $log);
        }
        $this->assertStringContainsString('Invitation email failed.', $log);
        $this->assertStringContainsString('Password reset email failed.', $log);
        $this->assertStringNotContainsString('reset-password', $log);
        $this->assertDoesNotMatchRegularExpression('/[a-f0-9]{64}/', $log);
    }
}
