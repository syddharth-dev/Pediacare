<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Spec 003: visual refresh with the owner-supplied brand palette and logo. */
final class VisualRefreshTest extends TestCase
{
    private static function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');
    }

    /** @return array<string, string> */
    private static function tokens(): array
    {
        preg_match('/:root\s*\{(.*?)\}/s', self::css(), $root);
        preg_match_all('/--([a-z-]+):\s*(#[0-9a-f]{6})/i', $root[1] ?? '', $matches, PREG_SET_ORDER);
        $tokens = [];
        foreach ($matches as [, $name, $value]) {
            $tokens[$name] = strtolower($value);
        }

        return $tokens;
    }

    /** WCAG 2.x relative-luminance contrast ratio. */
    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
            $linear = array_map(static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $channels);

            return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        };
        [$high, $low] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($high + 0.05) / ($low + 0.05);
    }

    public function test_AC23_stylesheet_uses_the_brand_palette_and_logo(): void
    {
        $t = self::tokens();
        // Owner-supplied medical palette (spec 003 §3).
        self::assertSame(
            ['#122056', '#5b65dc', '#eeeffd', '#fafafd', '#ffffff', '#ffffff'],
            [$t['ink'], $t['primary'], $t['primary-soft'], $t['canvas'], $t['surface'], $t['nav']]
        );
        self::assertStringNotContainsStringIgnoringCase('#245cf5', self::css());
        $root = dirname(__DIR__, 2);
        self::assertFileExists($root . '/public/assets/images/pediacare-logo.png');
        self::assertStringContainsString('/assets/images/pediacare-logo.png', (string) file_get_contents($root . '/views/partials/sidebar.php'));
        // Sign-in page (spec 003 §3.5): the logo's mark in the tile, beside the PediaCare wordmark.
        $login = (string) file_get_contents($root . '/views/auth/login.php');
        self::assertStringContainsString('/assets/images/pediacare-mark.png', $login);
        self::assertStringContainsString('<span>P</span><span>e</span><span>d</span><span>i</span><span>a</span><span>C</span><span>a</span><span>r</span><span>e</span>', $login, 'Wordmark, one span per letter for the reveal');
    }

    public function test_AC24_text_and_buttons_meet_wcag_aa_contrast(): void
    {
        $t = self::tokens();
        self::assertGreaterThanOrEqual(4.5, self::contrast($t['ink'], $t['canvas']));
        self::assertGreaterThanOrEqual(4.5, self::contrast($t['muted'], $t['canvas']));
        self::assertGreaterThanOrEqual(4.5, self::contrast($t['muted'], $t['primary-soft']));
        self::assertGreaterThanOrEqual(4.5, self::contrast('#ffffff', $t['primary']), 'Primary button text');
        self::assertGreaterThanOrEqual(4.5, self::contrast('#ffffff', $t['primary-hover']), 'Primary button hover');
        self::assertGreaterThanOrEqual(4.5, self::contrast($t['primary-ink'], $t['primary-soft']), 'Secondary button and active menu text');
        self::assertGreaterThanOrEqual(3.0, self::contrast('#848aae', $t['surface']), 'Input borders');
    }

    public function test_AC25_no_fonts_or_styles_load_from_the_internet(): void
    {
        self::assertDoesNotMatchRegularExpression('#(@import|url\(\s*["\']?https?:)#i', self::css());
        $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/views/layouts/main.php');
        self::assertDoesNotMatchRegularExpression('#<link[^>]+href="https?://#i', $layout);
    }

    public function test_AC29_navy_sidebar_text_meets_wcag_aa_contrast(): void
    {
        self::assertSame(1, preg_match('/--sidebar:\s*(#[0-9a-f]{6});\s*--sidebar-ink:\s*(#[0-9a-f]{6});\s*--sidebar-muted:\s*(#[0-9a-f]{6})/i', self::css(), $m));
        [, $sidebar, $ink, $muted] = array_map('strtolower', $m);
        self::assertSame('#122056', $sidebar, 'Sidebar uses the owner navy');
        self::assertGreaterThanOrEqual(4.5, self::contrast($ink, $sidebar), 'Menu text');
        self::assertGreaterThanOrEqual(4.5, self::contrast($muted, $sidebar), 'Group headings and role');
        self::assertGreaterThanOrEqual(4.5, self::contrast('#ffffff', self::tokens()['primary']), 'Current page item');
    }

    public function test_AC29_sidebar_shows_account_sign_out_and_hide_button(): void
    {
        $view = new \Pediacare\Core\View(dirname(__DIR__, 2) . '/views');
        ob_start();
        $view->partial('partials/sidebar', [
            'navigation' => [['label' => 'Children', 'href' => '/children', 'current' => true]],
            'account' => ['name' => 'Test Nurse Uno', 'role' => 'Health Staff'],
            'layoutCsrfToken' => 'fake-token',
        ]);
        $html = (string) ob_get_clean();

        self::assertStringContainsString('Test Nurse Uno', $html);
        self::assertStringContainsString('Health Staff', $html);
        self::assertMatchesRegularExpression('#<form[^>]+method="post"[^>]+action="/logout"|<form[^>]+action="/logout"[^>]+method="post"#', $html);
        self::assertStringContainsString('value="fake-token"', $html);
        self::assertMatchesRegularExpression('#<button[^>]+class="sidebar-toggle"[^>]+aria-controls="app-sidebar"[^>]+aria-expanded="true"[^>]+aria-label="Hide sidebar"#', $html);

        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/layout.js');
        self::assertStringContainsString("'pediacare.sidebar'", $js, 'The choice is remembered');
        self::assertStringContainsString('localStorage', $js);
    }

    public function test_AC30_page_polish_is_screen_only(): void
    {
        $css = self::css();
        $start = strpos($css, 'Spec 003 §3.4');
        self::assertNotFalse($start, 'Page polish block present');
        // Every rule block after the marker sits inside a screen media query, so print is unchanged.
        $polish = substr($css, $start);
        $depth = 0;
        foreach (preg_split('/(\{|\})/', $polish, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $i => $part) {
            if ($part === '{') {
                if ($depth === 0) {
                    self::assertMatchesRegularExpression('/@media screen[^{]*$/', $previous ?? '', 'Top-level polish rules are screen-only');
                }
                $depth++;
            } elseif ($part === '}') {
                $depth--;
            }
            $previous = $part;
        }
        self::assertSame(0, $depth);
    }

    public function test_AC31_sign_in_page_keeps_the_same_form_and_adds_no_features(): void
    {
        $root = dirname(__DIR__, 2);
        $html = (new \Pediacare\Core\View($root . '/views'))->render('auth/login', [
            'title' => 'Staff login', 'signedIn' => false, 'error' => null, 'csrfToken' => 'fake-token', 'navigation' => [],
        ]);
        self::assertSame(1, substr_count($html, '<form '), 'One form only');
        self::assertStringContainsString('<form method="post" action="/login"', $html);
        self::assertStringContainsString('name="email" type="email" autocomplete="username"', $html);
        self::assertStringContainsString('name="password" type="password" autocomplete="current-password"', $html);
        self::assertStringContainsString('value="fake-token"', $html);
        self::assertStringContainsString('RA 10173', $html);
        foreach (['Forgot', 'Remember me', 'Google', 'Sign up', 'Million'] as $notAdded) {
            self::assertStringNotContainsStringIgnoringCase($notAdded, $html);
        }
    }

    public function test_AC32_sidebar_text_stays_readable_across_the_violet_blend(): void
    {
        $css = self::css();
        self::assertSame(1, preg_match('/\.sidebar \{ background: linear-gradient\(180deg, (#[0-9a-f]{6}) 0%, (#[0-9a-f]{6}) 45%, (#[0-9a-f]{6}) 100%\)/i', $css, $m));
        foreach (array_slice($m, 1) as $stop) {
            self::assertGreaterThanOrEqual(4.5, self::contrast('#c9cdee', $stop), "Menu text on $stop");
            self::assertGreaterThanOrEqual(4.5, self::contrast('#9ba1d0', $stop), "Headings and role on $stop");
        }
    }

    public function test_AC33_sign_in_scene_is_decorative_and_still_under_reduced_motion(): void
    {
        $root = dirname(__DIR__, 2);
        $login = (string) file_get_contents($root . '/views/auth/login.php');
        self::assertMatchesRegularExpression('#<div class="login-art" aria-hidden="true">.*class="login-floor".*class="login-heart-stage"#s', $login);
        $scene = substr(self::css(), (int) strpos(self::css(), 'Spec 003 §3.7'));
        self::assertNotSame('', $scene);
        // Every animation in the scene is inside the no-preference block.
        $outside = preg_replace('/@media screen and \(prefers-reduced-motion: no-preference\) \{.*?\n\}\n/s', '', $scene);
        self::assertDoesNotMatchRegularExpression('/\banimation\s*:/', (string) $outside);
    }

    public function test_AC34_buttons_do_not_move_on_hover_or_press(): void
    {
        $css = self::css();
        // A lift or shrink moves the button out from under the pointer and makes hover flicker.
        self::assertDoesNotMatchRegularExpression('/:(hover|active)\s*\{[^}]*transform:\s*(translateY|scale)\(/', $css);
        $polish = substr($css, (int) strpos($css, 'Spec 003 §3.8'));
        self::assertStringContainsString('button:hover', $polish);
        self::assertMatchesRegularExpression('/button:active[^{]*\{\s*transform:\s*none;/', $polish);
    }
}
