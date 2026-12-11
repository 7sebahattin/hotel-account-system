<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use App\Modules\Authorization\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Açık / koyu tema düğmesi ve ilk boyama betiği (11 Aralık 2026 kararı). */
class ThemeToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    #[Test]
    public function uygulama_kabugunda_tema_dugmesi_ve_baslatma_betigi_vardir(): void
    {
        $html = (string) $this->actingAs($this->userWithRole(RoleName::Personel))
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertSee('aria-label="Koyu tema"', false)
            ->assertSee("localStorage.getItem('lemon-theme')", false)
            ->getContent();

        // Betik, stil/Vite çıktısından ÖNCE gelmelidir (aksi hâlde açık tema yanıp söner).
        $this->assertLessThan(strpos($html, 'rel="manifest"'), strpos($html, "setAttribute('data-theme'"));
    }

    #[Test]
    public function giris_ekraninda_da_tema_secilebilir(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee("setAttribute('data-theme'", false)
            ->assertSee('data-token="bg"', false);
    }

    #[Test]
    public function tema_tercihi_sunucuya_gonderilmez(): void
    {
        // Tercih yalnızca tarayıcıda tutulur: tema için ayrı bir uç/route yoktur.
        $routes = collect(app('router')->getRoutes()->getRoutes())->map->uri()->implode(' ');

        $this->assertStringNotContainsString('theme', $routes);
    }
}
