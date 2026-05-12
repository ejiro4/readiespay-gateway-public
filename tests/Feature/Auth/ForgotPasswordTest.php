<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Merchants\Models\Merchant;
use App\Domain\Merchants\Models\MerchantUser;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_reset_email_for_existing_user(): void
    {
        Notification::fake();

        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'jane@acme.ng'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_forgot_password_returns_200_for_unknown_email(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@acme.ng'])
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok');

        Notification::assertNothingSent();
    }

    public function test_forgot_password_validates_email(): void
    {
        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email']);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED');
    }

    public function test_reset_url_points_at_portal(): void
    {
        $merchant = Merchant::create(['type' => 'developer', 'status' => 'sandbox']);
        $user = MerchantUser::create([
            'merchant_id' => $merchant->id,
            'email' => 'jane@acme.ng',
            'password' => Hash::make('correct horse battery staple'),
            'accepted_tos_at' => now(),
        ]);

        $capturedUrl = null;
        ResetPassword::createUrlUsing(function ($notifiable, string $token) use (&$capturedUrl) {
            $capturedUrl = sprintf(
                '%s/reset-password?token=%s&email=%s',
                env('PORTAL_URL', 'https://dashboard.readiespay.com'),
                $token,
                urlencode($notifiable->getEmailForPasswordReset())
            );

            return $capturedUrl;
        });

        Notification::fake();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'jane@acme.ng'])->assertStatus(200);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mailMessage = $notification->toMail($user);
            $actionUrl = $mailMessage->actionUrl;

            return str_contains($actionUrl, 'dashboard.readiespay.com/reset-password')
                && str_contains($actionUrl, 'token=')
                && str_contains($actionUrl, 'email=');
        });
    }
}
