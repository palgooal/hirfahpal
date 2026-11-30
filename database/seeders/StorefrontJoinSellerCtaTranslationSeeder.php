<?php

namespace Database\Seeders;

use App\Models\TranslationValue;
use Illuminate\Database\Seeder;

/**
 * JOIN-04: the approved Arabic and English heading and description of the seller invitation below the homepage artisans
 * and after the vendors listing (storefront.Join_Seller_Cta_*). Its button reuses JOIN-01's storefront.Top_Bar_Join_Seller
 * (StorefrontTopBarTranslationSeeder). The pages read them without auto-creating rows and fall back to the same approved
 * text of the page language, so they are correct before this seeder runs; seeding makes them editable in the
 * translations screen.
 *
 * Only missing (key, locale) rows are inserted; edited values are kept; nothing is deleted. Not called from
 * DatabaseSeeder.
 */
class StorefrontJoinSellerCtaTranslationSeeder extends Seeder
{
    /**
     * key => [locale => value]
     *
     * @var array<string, array<string, string>>
     */
    public const TRANSLATIONS = [
        'storefront.Join_Seller_Cta_Title' => ['ar' => 'حرفتك تستحق أن يراها الجميع', 'en' => 'Your Craft Deserves to Be Seen'],
        'storefront.Join_Seller_Cta_Description' => [
            'ar' => 'انضم إلى حرفة، واعرض منتجاتك، وكن جزءًا من مجتمع الحرفيين والمبدعين.',
            'en' => 'Join Hirfah, showcase your products, and become part of our community of artisans and creators.',
        ],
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
