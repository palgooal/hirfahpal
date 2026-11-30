<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Setting;
use App\Models\TranslationValue;
use Database\Seeders\StorefrontFooterJoinTranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JOIN-02: the storefront footer's "Join Hirfah" column, to the existing vendor and delivery driver registration and
 * sign-in pages.
 */
class StorefrontFooterJoinLinksTest extends TestCase
{
    use RefreshDatabase;

    private const LABELS = [
        'ar' => [
            'title' => 'انضم إلى حرفة',
            'vendor-register' => 'انضم كبائع أو حرفي',
            'vendor-login' => 'دخول البائعين',
            'delivery-driver-register' => 'انضم كمندوب توصيل',
            'delivery-driver-login' => 'دخول مندوبي التوصيل',
        ],
        'en' => [
            'title' => 'Join Hirfah',
            'vendor-register' => 'Become a Seller',
            'vendor-login' => 'Seller Login',
            'delivery-driver-register' => 'Become a Delivery Partner',
            'delivery-driver-login' => 'Delivery Partner Login',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Language::create(['name' => 'Arabic', 'native' => 'العربية', 'code' => 'ar', 'is_rtl' => true, 'is_active' => true]);
        Language::create(['name' => 'English', 'native' => 'English', 'code' => 'en', 'is_rtl' => false, 'is_active' => true]);
        $this->withoutVite();
    }

    public function test_the_four_links_go_to_the_existing_routes_with_the_approved_labels_in_both_languages(): void
    {
        $routes = [
            'vendor-register' => route('vendor.register'),
            'vendor-login' => route('vendor.login'),
            'delivery-driver-register' => route('delivery-driver.register'),
            'delivery-driver-login' => route('delivery-driver.login'),
        ];

        foreach (self::LABELS as $locale => $labels) {
            $column = $this->joinColumn($this->footer('home', $locale));

            $this->assertStringContainsString('aria-label="'.$labels['title'].'" data-footer-nav="join"', $column, $locale);
            $this->assertStringContainsString('<h2 class="w-full text-start text-sm font-bold leading-5 tracking-[.35px] text-[#fde68a]"><span>'.$labels['title'].'</span></h2>', $column, $locale);

            preg_match_all('#<a href="([^"]+)" class="[^"]*" data-footer-join="([a-z-]+)"><i [^>]*></i><span>([^<]+)</span></a>#', $column, $links, PREG_SET_ORDER);
            $found = [];
            foreach ($links as [, $href, $key, $label]) {
                $found[$key] = [html_entity_decode($href), $label];
            }

            $expected = [];
            foreach ($routes as $key => $url) {
                $expected[$key] = [$url, $labels[$key]];
            }
            $this->assertSame($expected, $found, $locale);
        }
    }

    public function test_the_existing_columns_and_footer_content_are_kept(): void
    {
        $footer = $this->footer('home', 'en');
        $defaults = Setting::footerDefaults('en');

        preg_match_all('#data-footer-nav="([a-z_]+)"#', $footer, $navs);
        $this->assertSame(['about_title', 'links_title', 'customer_service_title', 'join'], $navs[1]);

        foreach (['tagline', 'description', 'about_title', 'links_title', 'customer_service_title', 'orders_label', 'cart_label', 'login_label', 'shipping_label', 'faq_label', 'copyright', 'payment_methods_title'] as $field) {
            $this->assertStringContainsString(e($defaults[$field]), $footer, $field);
        }
        $this->assertStringContainsString('href="'.route('customer.login').'"', $footer, 'The customer sign-in link stays.');
    }

    public function test_the_grid_keeps_two_columns_on_small_screens_and_gives_the_join_column_its_own_track_on_desktop(): void
    {
        $footer = $this->footer('home', 'ar');

        $this->assertStringContainsString('<div class="grid w-full grid-cols-2 gap-x-6 gap-y-9 sm:gap-10 lg:min-h-[159px] lg:grid-cols-4 lg:gap-12 xl:grid-cols-6">', $footer);
        $this->assertStringContainsString('<div class="col-span-2 flex flex-col items-start gap-4 text-start lg:col-span-4 xl:col-span-2">', $footer);
    }

    public function test_the_column_is_on_every_public_storefront_page_and_the_top_bar_links_stay(): void
    {
        foreach (['home', 'categories', 'vendors', 'cart', 'contact.create'] as $route) {
            $html = $this->withSession(['locale' => 'ar'])->get(route($route))->assertOk()->getContent();

            $this->assertSame(4, substr_count($this->footerOf($html), 'data-footer-join='), $route);
            // JOIN-01 is unchanged: the two Top Bar links, still from 1280px.
            $this->assertStringContainsString('<div class="hidden items-center gap-4 xl:flex" data-join-links>', $html, $route);
            $this->assertSame(2, substr_count($html, 'data-join-link='), $route);
        }
    }

    public function test_rendering_never_creates_translation_rows(): void
    {
        $this->footer('home', 'ar');
        $this->footer('home', 'en');

        $this->assertSame(0, TranslationValue::query()->where('key', 'like', 'storefront.Footer_Join_%')->count());
    }

    public function test_seeded_and_edited_labels_are_shown_and_the_seeder_never_overwrites_an_edit(): void
    {
        TranslationValue::create(['key' => 'storefront.Footer_Join_Seller_Login', 'locale' => 'en', 'value' => 'Seller sign-in']);

        $this->seed(StorefrontFooterJoinTranslationSeeder::class);

        $this->assertSame('Seller sign-in', TranslationValue::query()->where('key', 'storefront.Footer_Join_Seller_Login')->where('locale', 'en')->value('value'));
        // 5 keys × 2 languages, the edited English row among them.
        $this->assertSame(10, TranslationValue::query()->where('key', 'like', 'storefront.Footer_Join_%')->count());
        $this->assertStringContainsString('data-footer-join="vendor-login"><i class="h-1 w-1 rounded-full bg-[#fde68a]/50"></i><span>Seller sign-in</span>', $this->footer('home', 'en'));
        $this->assertStringContainsString('<span>'.self::LABELS['ar']['delivery-driver-login'].'</span>', $this->footer('home', 'ar'));
    }

    public function test_the_seeder_holds_the_approved_labels(): void
    {
        $expected = [];
        foreach (['Title' => 'title', 'Seller' => 'vendor-register', 'Seller_Login' => 'vendor-login', 'Delivery_Partner' => 'delivery-driver-register', 'Delivery_Partner_Login' => 'delivery-driver-login'] as $suffix => $label) {
            $expected['storefront.Footer_Join_'.$suffix] = ['ar' => self::LABELS['ar'][$label], 'en' => self::LABELS['en'][$label]];
        }

        $this->assertSame($expected, StorefrontFooterJoinTranslationSeeder::TRANSLATIONS);
    }

    public function test_the_four_destination_pages_open_for_guests(): void
    {
        foreach (['vendor.register', 'vendor.login', 'delivery-driver.register', 'delivery-driver.login'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    private function footer(string $route, string $locale): string
    {
        return $this->footerOf($this->withSession(['locale' => $locale])->get(route($route))->assertOk()->getContent());
    }

    private function footerOf(string $html): string
    {
        $this->assertSame(1, preg_match('#<footer\b.*?</footer>#s', $html, $match));

        return $match[0];
    }

    private function joinColumn(string $footer): string
    {
        $this->assertSame(1, preg_match('#<nav [^>]*data-footer-nav="join">.*?</nav>#s', $footer, $match));

        return $match[0];
    }
}
