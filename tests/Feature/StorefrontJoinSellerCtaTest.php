<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\TranslationValue;
use App\Models\Vendor;
use Database\Seeders\StorefrontJoinSellerCtaTranslationSeeder;
use Database\Seeders\StorefrontTopBarTranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * JOIN-04: the seller invitation below the homepage artisans and after the public vendors listing.
 */
class StorefrontJoinSellerCtaTest extends TestCase
{
    use RefreshDatabase;

    private const TEXTS = [
        'ar' => ['title' => 'حرفتك تستحق أن يراها الجميع', 'description' => 'انضم إلى حرفة، واعرض منتجاتك، وكن جزءًا من مجتمع الحرفيين والمبدعين.', 'label' => 'انضم كبائع أو حرفي'],
        'en' => ['title' => 'Your Craft Deserves to Be Seen', 'description' => 'Join Hirfah, showcase your products, and become part of our community of artisans and creators.', 'label' => 'Become a Seller'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Language::create(['name' => 'Arabic', 'native' => 'العربية', 'code' => 'ar', 'is_rtl' => true, 'is_active' => true]);
        Language::create(['name' => 'English', 'native' => 'English', 'code' => 'en', 'is_rtl' => false, 'is_active' => true]);
        $this->withoutVite();
    }

    public function test_both_pages_invite_sellers_to_the_registration_page_in_both_languages(): void
    {
        $this->vendor('مشغل أصالة', 'asala');

        foreach (['home' => 'h3', 'vendors' => 'h2'] as $route => $heading) {
            foreach (self::TEXTS as $locale => $texts) {
                $cta = $this->cta($this->page($route, $locale), $route);

                $this->assertStringContainsString('<'.$heading.' class="text-lg font-bold leading-7 text-ink">'.e($texts['title']).'</'.$heading.'>', $cta, "$route $locale");
                $this->assertStringContainsString('<p class="text-sm leading-6 text-muted">'.e($texts['description']).'</p>', $cta, "$route $locale");
                $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('vendor.register'), '#').'" data-join-seller-cta-link\s+class="[^"]*min-h-11[^"]*focus-visible:outline-olive">.*?<span>'.preg_quote(e($texts['label']), '#').'</span>\s*</a>#s', $cta, "$route $locale");
                $this->assertSame(1, substr_count($cta, '<a '), 'One link: the seller registration only.');
                $this->assertStringNotContainsString(route('delivery-driver.register'), $cta);
            }
        }
    }

    public function test_the_homepage_invitation_follows_the_artisan_cards_inside_the_artisans_section(): void
    {
        $this->vendor('مشغل أصالة', 'asala');
        $html = $this->page('home', 'ar');

        $this->assertSame(1, preg_match('#<section id="artisans" class="([^"]+)".*?</section>#s', $html, $section));
        $this->assertStringContainsString('lg:min-h-[490px]', $section[1]);
        $this->assertStringContainsString('مشغل أصالة', $section[0]);
        $this->assertGreaterThan(strrpos($section[0], '</article>'), strpos($section[0], 'data-join-seller-cta="home"'));
        $this->assertSame(1, substr_count($html, 'data-join-seller-cta='));
    }

    public function test_the_vendors_invitation_follows_the_listing_and_its_empty_state_and_keeps_the_search(): void
    {
        $this->vendor('مشغل أصالة', 'asala');
        $html = $this->page('vendors', 'ar');

        $this->assertStringContainsString('id="vendorSearch"', $html);
        $this->assertStringContainsString('data-name="مشغل أصالة"', $html);
        $this->assertGreaterThan(strpos($html, 'id="clearVendorSearch"'), strpos($html, 'data-join-seller-cta="vendors"'));
        $this->assertSame(1, preg_match('#<div id="vendorsGrid".*?</article>\s*</div>#s', $html, $grid));
        $this->assertStringNotContainsString('data-join-seller-cta', $grid[0], 'Never inside the listing the search filters.');
        $this->assertSame(1, substr_count($html, 'data-join-seller-cta='));
    }

    public function test_with_no_artisans_the_existing_empty_states_stay_and_the_invitation_still_shows(): void
    {
        $home = $this->page('home', 'ar');
        $this->assertSame(1, preg_match('#<section id="artisans".*?</section>#s', $home, $section));
        $this->assertStringContainsString(e(config('homepage.artisans_text_4')), $section[0]);
        $this->assertStringContainsString('data-join-seller-cta="home"', $section[0]);

        $vendors = $this->page('vendors', 'en');
        $this->assertMatchesRegularExpression('/id="vendorEmptyState"\s+class="rounded-/', $vendors);
        $this->assertStringContainsString('data-join-seller-cta="vendors"', $vendors);
    }

    public function test_rendering_writes_no_translation_rows_and_seeded_edits_are_shown(): void
    {
        foreach (['home', 'vendors'] as $route) {
            $this->page($route, 'ar');
            $this->page($route, 'en');
        }
        $this->assertSame(0, TranslationValue::query()->where('key', 'like', 'storefront.%')->count());

        $this->seed([StorefrontTopBarTranslationSeeder::class, StorefrontJoinSellerCtaTranslationSeeder::class]);
        TranslationValue::query()->where('key', 'storefront.Join_Seller_Cta_Title')->where('locale', 'en')->update(['value' => 'Sell your craft']);
        TranslationValue::query()->where('key', 'storefront.Top_Bar_Join_Seller')->where('locale', 'en')->update(['value' => 'Open a shop']);
        cache()->flush();

        $cta = $this->cta($this->page('vendors', 'en'), 'vendors');
        $this->assertStringContainsString('>Sell your craft</h2>', $cta);
        $this->assertStringContainsString('<span>Open a shop</span>', $cta, 'The label is JOIN-01\'s key.');
        // JOIN-01 (2 keys) and JOIN-04 (2 keys) in two languages: JOIN-04 adds only the heading and description.
        $this->assertSame(8, TranslationValue::query()->where('key', 'like', 'storefront.%')->count());
    }

    public function test_the_seeder_holds_the_approved_texts_and_never_overwrites_an_edit(): void
    {
        $this->assertSame([
            'storefront.Join_Seller_Cta_Title' => ['ar' => self::TEXTS['ar']['title'], 'en' => self::TEXTS['en']['title']],
            'storefront.Join_Seller_Cta_Description' => ['ar' => self::TEXTS['ar']['description'], 'en' => self::TEXTS['en']['description']],
        ], StorefrontJoinSellerCtaTranslationSeeder::TRANSLATIONS);

        TranslationValue::create(['key' => 'storefront.Join_Seller_Cta_Title', 'locale' => 'ar', 'value' => 'نص معدّل']);
        $this->seed(StorefrontJoinSellerCtaTranslationSeeder::class);
        $this->seed(StorefrontJoinSellerCtaTranslationSeeder::class);

        $this->assertSame('نص معدّل', TranslationValue::query()->where('key', 'storefront.Join_Seller_Cta_Title')->where('locale', 'ar')->value('value'));
        $this->assertSame(4, TranslationValue::query()->where('key', 'like', 'storefront.Join_Seller_Cta_%')->count());
    }

    public function test_join_01_to_03_are_unchanged_on_both_pages(): void
    {
        foreach (['home', 'vendors'] as $route) {
            $html = $this->page($route, 'en');

            $this->assertStringContainsString('<div class="hidden items-center gap-4 xl:flex" data-join-links>', $html, $route);
            $this->assertSame(2, substr_count($html, 'data-join-link='), $route);
            $this->assertSame(4, substr_count($html, 'data-footer-join='), $route);
            $this->assertSame(2, substr_count($html, 'data-mobile-join-link='), $route);
        }
    }

    public function test_the_destination_opens_for_guests(): void
    {
        $this->get(route('vendor.register'))->assertOk();
    }

    private function page(string $route, string $locale): string
    {
        return $this->withSession(['locale' => $locale])->get(route($route))->assertOk()->getContent();
    }

    private function cta(string $html, string $place): string
    {
        $this->assertSame(1, preg_match('#<div class="[^"]*" data-join-seller-cta="'.$place.'">.*?</a>\s*</div>#s', $html, $match), $place);

        return $match[0];
    }

    private function vendor(string $storeName, string $slug): Vendor
    {
        $vendor = Vendor::factory()->withProfile('approved')->create(['status' => 'active']);
        $vendor->profile()->update(['store_name' => $storeName, 'slug' => $slug]);

        return $vendor;
    }
}
