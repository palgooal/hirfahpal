<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\TranslationValue;
use Database\Seeders\StorefrontFooterJoinTranslationSeeder;
use Database\Seeders\StorefrontTopBarTranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JOIN-03: the "Join Hirfah" section of the storefront mobile menu, to the existing vendor and delivery driver
 * registration pages.
 */
class StorefrontMobileMenuJoinLinksTest extends TestCase
{
    use RefreshDatabase;

    private const LABELS = [
        'ar' => ['title' => 'انضم إلى حرفة', 'vendor' => 'انضم كبائع أو حرفي', 'delivery-driver' => 'انضم كمندوب توصيل'],
        'en' => ['title' => 'Join Hirfah', 'vendor' => 'Become a Seller', 'delivery-driver' => 'Become a Delivery Partner'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Language::create(['name' => 'Arabic', 'native' => 'العربية', 'code' => 'ar', 'is_rtl' => true, 'is_active' => true]);
        Language::create(['name' => 'English', 'native' => 'English', 'code' => 'en', 'is_rtl' => false, 'is_active' => true]);
        $this->withoutVite();
    }

    public function test_the_section_links_to_both_registration_pages_with_the_approved_labels(): void
    {
        foreach (self::LABELS as $locale => $labels) {
            $section = $this->section($this->menu('home', $locale));

            $this->assertStringContainsString('<p id="mobileJoinTitle" class="mb-2 text-xs font-bold leading-4 text-muted">'.$labels['title'].'</p>', $section, $locale);
            $this->assertSame([
                'vendor' => [route('vendor.register'), $labels['vendor']],
                'delivery-driver' => [route('delivery-driver.register'), $labels['delivery-driver']],
            ], $this->links($section), $locale);
        }
    }

    public function test_the_section_is_a_labelled_landmark_with_44px_targets_and_a_visible_focus_ring_and_no_login_links(): void
    {
        $section = $this->section($this->menu('home', 'en'));

        $this->assertStringStartsWith('<nav class="mt-3 border-t border-line pt-4" aria-labelledby="mobileJoinTitle" data-mobile-join>', $section);
        $this->assertSame(2, substr_count($section, 'class="flex min-h-11 items-center gap-2.5 rounded-xl bg-canvas px-3 py-2 text-olive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-olive"'));
        $this->assertSame(2, substr_count($section, '<span aria-hidden="true" class="h-4 w-4 shrink-0 bg-current"'));
        $this->assertStringNotContainsString(route('vendor.login'), $section);
        $this->assertStringNotContainsString(route('delivery-driver.login'), $section);
    }

    public function test_the_existing_menu_its_breakpoint_and_its_links_are_kept_and_the_section_comes_after_them(): void
    {
        $menu = $this->menu('categories', 'ar');

        $this->assertStringStartsWith('<div id="mobileMenu" class="hidden border-t border-line bg-surface px-5 py-4 lg:hidden">', $menu);
        $this->assertStringContainsString('<button type="button" class="mobile-nav-dropdown-toggle flex w-full items-center justify-between py-2"', $menu);
        foreach ([route('home'), route('categories'), route('vendors'), route('browse', ['sale' => 1]), route('home').'#season', route('home').'#artisans'] as $href) {
            $this->assertStringContainsString('href="'.e($href).'"', $menu, $href);
        }
        $this->assertLessThan(strpos($menu, 'data-mobile-join>'), strpos($menu, '</nav>'), 'The section follows the primary navigation.');
    }

    public function test_the_labels_are_the_join_01_and_join_02_keys_and_no_row_is_written_while_rendering(): void
    {
        $this->menu('home', 'ar');
        $this->menu('home', 'en');
        $this->assertSame(0, TranslationValue::query()->where('key', 'like', 'storefront.%')->count());

        $this->seed([StorefrontTopBarTranslationSeeder::class, StorefrontFooterJoinTranslationSeeder::class]);
        TranslationValue::query()->where('key', 'storefront.Top_Bar_Join_Seller')->where('locale', 'en')->update(['value' => 'Sell on Hirfah']);
        TranslationValue::query()->where('key', 'storefront.Footer_Join_Title')->where('locale', 'en')->update(['value' => 'Work with Hirfah']);
        cache()->flush();

        $section = $this->section($this->menu('home', 'en'));
        $this->assertStringContainsString('>Work with Hirfah</p>', $section);
        $this->assertSame('Sell on Hirfah', $this->links($section)['vendor'][1]);
        // Only the JOIN-01 (2) and JOIN-02 (5) keys exist: JOIN-03 added none.
        $this->assertSame(14, TranslationValue::query()->where('key', 'like', 'storefront.%')->count());
    }

    public function test_the_section_is_on_every_public_page_and_join_01_and_join_02_are_unchanged(): void
    {
        foreach (['home', 'categories', 'vendors', 'cart', 'contact.create'] as $route) {
            $html = $this->withSession(['locale' => 'en'])->get(route($route))->assertOk()->getContent();

            $this->assertSame(2, substr_count($html, 'data-mobile-join-link='), $route);
            $this->assertSame(2, substr_count($html, 'data-join-link='), $route);
            $this->assertStringContainsString('<div class="hidden items-center gap-4 xl:flex" data-join-links>', $html, $route);
            $this->assertSame(4, substr_count($html, 'data-footer-join='), $route);
        }
    }

    public function test_both_destinations_open_for_guests(): void
    {
        $this->get(route('vendor.register'))->assertOk();
        $this->get(route('delivery-driver.register'))->assertOk();
    }

    private function menu(string $route, string $locale): string
    {
        $html = $this->withSession(['locale' => $locale])->get(route($route))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<div id="mobileMenu".*?</nav>\s*</div>#s', $html, $match));

        return $match[0];
    }

    private function section(string $menu): string
    {
        $this->assertSame(1, preg_match('#<nav [^>]*data-mobile-join>.*?</nav>#s', $menu, $match));

        return $match[0];
    }

    /** @return array<string, array{0: string, 1: string}> key => [href, label] */
    private function links(string $section): array
    {
        preg_match_all('#<a href="([^"]+)" data-mobile-join-link="([a-z-]+)".*?<span>([^<]+)</span>\s*</a>#s', $section, $matches, PREG_SET_ORDER);

        $links = [];
        foreach ($matches as [, $href, $key, $label]) {
            $links[$key] = [html_entity_decode($href), $label];
        }

        return $links;
    }
}
