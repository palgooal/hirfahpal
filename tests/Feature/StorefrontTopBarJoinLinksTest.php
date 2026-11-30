<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\TranslationValue;
use Database\Seeders\StorefrontTopBarTranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JOIN-01: the storefront Top Bar links to the existing vendor and delivery driver registration pages.
 */
class StorefrontTopBarJoinLinksTest extends TestCase
{
    use RefreshDatabase;

    private const LABELS = [
        'ar' => ['vendor' => 'انضم كبائع أو حرفي', 'delivery-driver' => 'انضم كمندوب توصيل'],
        'en' => ['vendor' => 'Become a Seller', 'delivery-driver' => 'Become a Delivery Partner'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Language::create(['name' => 'Arabic', 'native' => 'العربية', 'code' => 'ar', 'is_rtl' => true, 'is_active' => true]);
        Language::create(['name' => 'English', 'native' => 'English', 'code' => 'en', 'is_rtl' => false, 'is_active' => true]);
        $this->withoutVite();
    }

    public function test_both_links_point_to_the_existing_registration_routes_with_the_approved_labels(): void
    {
        foreach (self::LABELS as $locale => $labels) {
            $links = $this->joinLinks($this->topBar($locale));

            $this->assertSame([
                'vendor' => [route('vendor.register'), $labels['vendor']],
                'delivery-driver' => [route('delivery-driver.register'), $labels['delivery-driver']],
            ], $links, $locale);
        }
    }

    public function test_the_links_show_on_desktop_only_and_never_in_the_mobile_menu(): void
    {
        foreach (['ar', 'en'] as $locale) {
            $html = $this->withSession(['locale' => $locale])->get(route('home'))->assertOk()->getContent();

            $this->assertStringContainsString('<div class="hidden items-center gap-4 xl:flex" data-join-links>', $this->topBar($locale));
            $this->assertSame(2, substr_count($html, 'data-join-link='), $locale);
        }
    }

    public function test_the_links_appear_on_other_public_storefront_pages(): void
    {
        foreach (['categories', 'vendors', 'cart'] as $route) {
            $html = $this->withSession(['locale' => 'en'])->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('href="'.route('vendor.register').'" data-join-link="vendor"', $html, $route);
            $this->assertStringContainsString('href="'.route('delivery-driver.register').'" data-join-link="delivery-driver"', $html, $route);
        }
    }

    public function test_viewing_the_page_never_creates_translation_rows(): void
    {
        $this->topBar('ar');
        $this->topBar('en');

        $this->assertSame(0, TranslationValue::query()->where('key', 'like', 'storefront.Top_Bar_Join_%')->count());
    }

    public function test_seeded_and_edited_labels_are_shown_and_the_seeder_never_overwrites_an_edit(): void
    {
        TranslationValue::create(['key' => 'storefront.Top_Bar_Join_Seller', 'locale' => 'en', 'value' => 'Sell with us']);

        $this->seed(StorefrontTopBarTranslationSeeder::class);

        $this->assertSame('Sell with us', TranslationValue::query()->where('key', 'storefront.Top_Bar_Join_Seller')->where('locale', 'en')->value('value'));
        // 2 keys × 2 languages, the edited English row among them.
        $this->assertSame(4, TranslationValue::query()->where('key', 'like', 'storefront.Top_Bar_Join_%')->count());
        $this->assertSame('Sell with us', $this->joinLinks($this->topBar('en'))['vendor'][1]);
        $this->assertSame(self::LABELS['ar'], array_map(fn (array $link) => $link[1], $this->joinLinks($this->topBar('ar'))));
    }

    public function test_the_seeder_holds_the_approved_labels(): void
    {
        $this->assertSame([
            'storefront.Top_Bar_Join_Seller' => ['ar' => self::LABELS['ar']['vendor'], 'en' => self::LABELS['en']['vendor']],
            'storefront.Top_Bar_Join_Delivery_Partner' => ['ar' => self::LABELS['ar']['delivery-driver'], 'en' => self::LABELS['en']['delivery-driver']],
        ], StorefrontTopBarTranslationSeeder::TRANSLATIONS);
    }

    public function test_the_registration_pages_open(): void
    {
        $this->get(route('vendor.register'))->assertOk();
        $this->get(route('delivery-driver.register'))->assertOk();
    }

    private function topBar(string $locale): string
    {
        $html = $this->withSession(['locale' => $locale])->get(route('home'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<aside class="bg-sage[^"]*".*?</aside>#s', $html, $match));

        return $match[0];
    }

    /** @return array<string, array{0: string, 1: string}> key => [href, label] */
    private function joinLinks(string $html): array
    {
        preg_match_all('#<a href="([^"]+)" data-join-link="([a-z-]+)".*?<span>([^<]+)</span>\s*</a>#s', $html, $matches, PREG_SET_ORDER);

        $links = [];
        foreach ($matches as [, $href, $key, $label]) {
            $links[$key] = [html_entity_decode($href), $label];
        }

        return $links;
    }
}
