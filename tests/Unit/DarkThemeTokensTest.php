<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Koyu tema token'ları: her açık-tema token'ının koyu karşılığı vardır ve metin
 * kontrastları WCAG 2.1 eşiğini geçer (CLAUDE.md §11.2, §11.8). Yalnızca CSS'i okur.
 */
class DarkThemeTokensTest extends TestCase
{
    /** @return array{light: array<string,string>, dark: array<string,string>} */
    private function tokens(): array
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        preg_match('/@theme\s*\{(.*?)\n\}/s', $css, $light);
        preg_match("/:root\[data-theme='dark'\]\s*\{(.*?)\n\}/s", $css, $dark);

        $this->assertNotEmpty($light, '@theme bloğu bulunamadı');
        $this->assertNotEmpty($dark, 'koyu tema bloğu bulunamadı');

        $parse = static function (string $block): array {
            preg_match_all('/--color-([a-z0-9-]+):\s*(#[0-9a-fA-F]{6})\s*;/', $block, $m, PREG_SET_ORDER);

            return array_column($m, 2, 1);
        };

        return ['light' => $parse($light[1]), 'dark' => $parse($dark[1])];
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(
            static fn (string $c): float => ($v = hexdec($c) / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4,
            str_split(ltrim($hex, '#'), 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max($this->luminance($a), $this->luminance($b)), min($this->luminance($a), $this->luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    #[Test]
    public function her_acik_tema_tokeninin_koyu_karsiligi_vardir(): void
    {
        $t = $this->tokens();

        $this->assertSame([], array_values(array_diff(array_keys($t['light']), array_keys($t['dark']))));
    }

    #[Test]
    public function koyu_tema_metin_kontrastlari_esigi_gecer(): void
    {
        $d = $this->tokens()['dark'];

        foreach (['card', 'bg'] as $surface) {
            foreach (['tx', 'mut', 'acc-tx', 'success', 'danger', 'debit', 'credit'] as $fg) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($d[$fg], $d[$surface]), "$fg / $surface");
            }
            // Form kontrolü sınırı (WCAG 1.4.11) ve grafik serileri: 3:1
            foreach (['field', 'chart-stay', 'chart-payment', 'chart-net'] as $fg) {
                $this->assertGreaterThanOrEqual(3.0, $this->contrast($d[$fg], $d[$surface]), "$fg / $surface");
            }
        }

        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['mut'], $d['well']), 'mut / well');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['on-acc'], $d['acc']), 'on-acc / acc');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['acc-tx'], $d['acc-bg']), 'acc-tx / acc-bg');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['nav-tx'], $d['nav']), 'nav-tx / nav');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['nav-mut'], $d['nav-well']), 'nav-mut / nav-well');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['success'], $d['success-bg']), 'success / success-bg');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['danger'], $d['danger-bg']), 'danger / danger-bg');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['tx'], $d['payment-card-bg']), 'tx / payment-card-bg');
        $this->assertGreaterThanOrEqual(4.5, $this->contrast($d['tx'], $d['payment-link-bg']), 'tx / payment-link-bg');

        foreach (['amber', 'green', 'blue', 'purple', 'rose'] as $tone) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($d["tint-$tone-tx"], $d["tint-$tone-bg"]), "tint-$tone");
        }
    }
}
