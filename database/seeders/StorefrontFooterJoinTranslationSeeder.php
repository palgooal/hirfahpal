<?php

namespace Database\Seeders;

use App\Models\TranslationValue;
use Illuminate\Database\Seeder;

/**
 * JOIN-02: the approved Arabic and English labels of the storefront footer's "Join Hirfah" column: its heading and the
 * links to the vendor and delivery driver registration and sign-in pages (storefront.Footer_Join_*). The footer reads
 * them without auto-creating rows and falls back to the same approved label of the page language, so the page is
 * correct before this seeder runs; seeding makes them editable in the translations screen.
 *
 * Only missing (key, locale) rows are inserted; edited values are kept; nothing is deleted. Not called from
 * DatabaseSeeder.
 */
class StorefrontFooterJoinTranslationSeeder extends Seeder
{
    /**
     * key => [locale => value]
     *
     * @var array<string, array<string, string>>
     */
    public const TRANSLATIONS = [
        'storefront.Footer_Join_Title' => ['ar' => 'انضم إلى حرفة', 'en' => 'Join Hirfah'],
        'storefront.Footer_Join_Seller' => ['ar' => 'انضم كبائع أو حرفي', 'en' => 'Become a Seller'],
        'storefront.Footer_Join_Seller_Login' => ['ar' => 'دخول البائعين', 'en' => 'Seller Login'],
        'storefront.Footer_Join_Delivery_Partner' => ['ar' => 'انضم كمندوب توصيل', 'en' => 'Become a Delivery Partner'],
        'storefront.Footer_Join_Delivery_Partner_Login' => ['ar' => 'دخول مندوبي التوصيل', 'en' => 'Delivery Partner Login'],
    ];

    public function run(): void
    {
        $now = now();

        foreach (self::TRANSLATIONS as $key => $values) {
            foreach ($values as $locale => $value) {
                // insertOrIgnore relies on unique(key, locale): an existing row is never overwritten.
                $inserted = TranslationValue::query()->insertOrIgnore([
                    'key' => $key,
                    'locale' => $locale,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($inserted > 0) {
                    cache()->forget("translation.{$locale}.{$key}");
                }
            }
        }
    }
}
