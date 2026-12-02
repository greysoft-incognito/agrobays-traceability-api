<?php

namespace Tests\Feature;

use App\Helpers\Provider;
use App\Models\User;
use App\Notifications\SendCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;
use Toneflix\KudiSmsNotification\KudiSmsMessage;

class NotificationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->unverified()->create();
        $this->artisan('app:sync-roles');
        $this->grantPlatformRoles($this->admin);
    }

    public function test_every_message_is_listed_with_its_channels_and_defaults(): void
    {
        $listed = collect($this->asAdmin()->getJson('/api/v1/admin/configurations/notifications/templates')->assertOk()->json('data'))->keyBy('key');

        $this->assertEqualsCanonicalizing(array_keys(config('messages.templates')), $listed->keys()->all());

        $phone = $listed['send_code::verify-phone'];
        $this->assertSame(['sms'], $phone['channels']);
        $this->assertNull($phone['subject']);
        $this->assertNull($phone['body']);
        $this->assertStringContainsString(':code', $phone['sms']);
        $this->assertFalse($phone['custom']);

        $reset = $listed['send_code::reset'];
        $this->assertSame(['mail', 'sms'], $reset['channels']);
        $this->assertSame($reset['defaults']['body'], $reset['body']);
        $this->assertContains('code', $reset['args']);
    }

    public function test_an_admin_rewords_a_message_and_resets_it(): void
    {
        $url = '/api/v1/admin/configurations/notifications/templates/send_code::reset';

        $this->asAdmin()->putJson($url, [
            'subject' => 'New :app_name password',
            'body' => "Hi :firstname,\n\nYour code is **:code**.\n\n[Choose a password](:app_url/reset/password?token=:token)",
            'sms' => 'Reset code :code',
        ])
            ->assertOk()
            ->assertJsonPath('data.custom', true)
            ->assertJsonPath('data.custom_fields', ['subject', 'body', 'sms'])
            ->assertJsonPath('data.subject', 'New :app_name password')
            ->assertJsonPath('data.defaults.subject', 'Reset your :app_name password');

        $message = Provider::messageParser('send_code::reset', ['firstname' => '<Ada>', 'code' => '424242', 'token' => 't1', 'app_url' => 'https://app.test']);
        $html = $message->toMail()->render();

        $this->assertSame('New '.config('app.name').' password', $message->subject);
        $this->assertStringContainsString('<strong>424242</strong>', $html);
        $this->assertStringContainsString('&lt;Ada&gt;', $html);
        $this->assertStringContainsString('href="https://app.test/reset/password?token=t1"', $html);
        $this->assertSame('Reset code 424242', $message->toSms());

        $this->asAdmin()->putJson($url, ['sms' => null])
            ->assertOk()
            ->assertJsonPath('data.custom_fields', ['subject', 'body'])
            ->assertJsonPath('data.sms', config('messages.templates.send_code::reset.sms'));

        $this->asAdmin()->deleteJson($url)->assertOk()->assertJsonPath('data.custom', false);
        $this->assertSame('Reset your '.config('app.name').' password', Provider::messageParser('send_code::reset', [])->subject);
    }

    public function test_fields_a_message_does_not_use_are_ignored(): void
    {
        $this->asAdmin()->putJson('/api/v1/admin/configurations/notifications/templates/send_code::verify-phone', ['subject' => 'x', 'sms' => 'Code :code'])
            ->assertOk()
            ->assertJsonPath('data.subject', null)
            ->assertJsonPath('data.custom_fields', ['sms']);

        $this->asAdmin()->putJson('/api/v1/admin/configurations/notifications/templates/send_code::verify-phone', ['sms' => str_repeat('x', 321)])
            ->assertUnprocessable();
        $this->asAdmin()->getJson('/api/v1/admin/configurations/notifications/templates/unknown')->assertNotFound();
    }

    public function test_the_phone_code_sms_renders_for_field_sign_in(): void
    {
        $user = User::factory()->create(['phone' => '+2348000000001']);
        $user->last_attempt = now();

        $sms = (new SendCode('123456', 'verify-phone'))->toSms($user);
        $text = $sms instanceof KudiSmsMessage ? $sms->message : $sms->content;

        $this->assertStringStartsWith('Your '.config('app.name').' code is 123456. It expires in', $text);
    }

    public function test_a_message_still_renders_in_the_email_layout(): void
    {
        $message = Provider::messageParser('send_code::verify', $this->admin, ['code' => '0000', 'token' => 'tok', 'type' => 'email', 'duration' => '5 minutes']);

        $this->assertInstanceOf(MailMessage::class, $message->toMail());
        $this->assertStringContainsString('0000', $message->toPlain());
        $this->assertStringContainsString('©'.date('Y'), $message->toMail()->render());
    }

    protected function asAdmin(): static
    {
        return $this->actingAs($this->admin->fresh());
    }
}
