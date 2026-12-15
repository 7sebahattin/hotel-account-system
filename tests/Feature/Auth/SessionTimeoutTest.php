<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\AuditLog\Enums\AuditEvent;
use App\Modules\AuditLog\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SessionTimeoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('test@example.com|127.0.0.1');
    }

    #[Test]
    public function on_bes_dakika_icindeki_istek_oturumu_acik_tutar_ve_son_etkinligi_yeniler(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ]);

        $this->post(route('login'), [
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ])->assertRedirect(route('home'));

        $initialActivity = (int) session('auth.last_activity_at');
        $this->assertGreaterThan(0, $initialActivity);

        $this->travel(10)->minutes();

        $this->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);

        $refreshedActivity = (int) session('auth.last_activity_at');
        $this->assertGreaterThan($initialActivity, $refreshedActivity);
    }

    #[Test]
    public function on_bes_dakika_hareketsizlikten_sonra_web_istegi_oturumu_sonlandirir(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ]);

        $this->post(route('login'), [
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ])->assertRedirect(route('home'));

        $previousSessionId = session()->getId();

        $this->travel(16)->minutes();

        $response = $this->get(route('home'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', __('auth.session_expired'));
        $this->assertGuest();
        $this->assertNotSame($previousSessionId, session()->getId());

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('zaman aşımı');

        $logoutAudit = AuditLog::query()
            ->where('event', AuditEvent::Logout)
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($logoutAudit);
        $this->assertSame('session_timeout', $logoutAudit->new_values['reason'] ?? null);
    }

    #[Test]
    public function on_bes_dakika_hareketsizlikten_sonra_json_istegi_401_doner(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ]);

        $this->post(route('login'), [
            'email' => 'test@example.com',
            'password' => 'sifre-123',
        ])->assertRedirect(route('home'));

        $this->travel(16)->minutes();

        $this->getJson(route('home'))
            ->assertUnauthorized()
            ->assertJson([
                'message' => __('auth.session_expired'),
            ]);

        $this->assertGuest();
    }

    #[Test]
    public function giris_sayfasinda_beni_hatirla_yoktur_ve_remember_parametresi_token_olusturmaz(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Beni hatırla');

        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'sifre-123',
            'remember_token' => null,
        ]);

        $response = $this->post(route('login'), [
            'email' => 'test@example.com',
            'password' => 'sifre-123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);

        $response->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    #[Test]
    public function eski_remember_cereziyle_canlandirilan_oturum_derhal_sonlandirilir(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => 'sifre-123',
            'remember_token' => 'eski-remember-token-123',
        ]);

        $recallerName = Auth::guard()->getRecallerName();
        $recallerValue = $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$user->getAuthPassword();

        $response = $this->withCookie($recallerName, $recallerValue)
            ->get(route('home'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', __('auth.session_expired'));
        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'remember_token' => null,
        ]);
    }
}
