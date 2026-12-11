<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use App\Modules\Authorization\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Personel menüsü şimdilik gizlidir; bayrakla geri açılabilir (11 Aralık 2026). */
class SidebarPersonnelMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    #[Test]
    public function personel_menusu_varsayilan_olarak_gorunmez(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin))
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Personel Takibi')
            ->assertDontSee('Kart Okutma')
            ->assertDontSee(route('personnel.index'), false)
            // Diğer gruplar etkilenmez.
            ->assertSee('Aylık Hesap');
    }

    #[Test]
    public function bayrak_acilinca_personel_menusu_geri_gelir(): void
    {
        config(['hotel.personnel_menu' => true]);

        $this->actingAs($this->userWithRole(RoleName::Admin))
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Personel Takibi')
            ->assertSee(route('personnel.index'), false);
    }

    #[Test]
    public function menu_gizliyken_modul_rotalari_calismaya_devam_eder(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Admin))
            ->get(route('personnel.index'))
            ->assertOk();
    }
}
