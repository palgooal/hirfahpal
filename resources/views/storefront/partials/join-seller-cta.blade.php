{{-- JOIN-04: the invitation to sellers, below the homepage artisans and after the vendors listing. To the existing vendor
     registration page. The button label reuses JOIN-01's storefront.Top_Bar_Join_Seller; the heading and description are
     storefront.Join_Seller_Cta_* (StorefrontJoinSellerCtaTranslationSeeder). All read without auto-creating rows, with
     the approved text of the page language as the default. The button is the storefront's sage button (the vendors
     search reset), at least 44px high; the icon is the storefront's shop SVG used as a mask.
     Expects $ctaPlace (home|vendors) and $ctaHeading (h2|h3, under the page's own headings). --}}
@php($joinCtaText = function (string $key, string $ar, string $en): string {
    $autoCreate = config('palgoals-locale.auto_create');
    config(['palgoals-locale.auto_create' => false]);

    try {
        return t('storefront.'.$key, app()->getLocale() === 'ar' ? $ar : $en);
    } finally {
        config(['palgoals-locale.auto_create' => $autoCreate]);
    }
})
<div class="flex w-full flex-col items-start gap-4 rounded-[20px] border border-copper/25 bg-copper/5 p-5 text-start sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:p-6" data-join-seller-cta="{{ $ctaPlace }}">
  <div class="flex min-w-0 flex-col gap-1">
    <{{ $ctaHeading }} class="text-lg font-bold leading-7 text-ink">{{ $joinCtaText('Join_Seller_Cta_Title', 'حرفتك تستحق أن يراها الجميع', 'Your Craft Deserves to Be Seen') }}</{{ $ctaHeading }}>
    <p class="text-sm leading-6 text-muted">{{ $joinCtaText('Join_Seller_Cta_Description', 'انضم إلى حرفة، واعرض منتجاتك، وكن جزءًا من مجتمع الحرفيين والمبدعين.', 'Join Hirfah, showcase your products, and become part of our community of artisans and creators.') }}</p>
  </div>
  <a href="{{ route('vendor.register') }}" data-join-seller-cta-link
    class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-[16px] bg-sage px-5 py-3 text-sm font-bold text-ink shadow-sm transition-colors hover:bg-[#a7af82] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-olive">
    <span aria-hidden="true" class="h-4 w-4 shrink-0 bg-current"
      style="mask: url('{{ asset('assets/storefront/imgs/mcp/arrival-shop.svg') }}') center / contain no-repeat; -webkit-mask: url('{{ asset('assets/storefront/imgs/mcp/arrival-shop.svg') }}') center / contain no-repeat;"></span>
    <span>{{ $joinCtaText('Top_Bar_Join_Seller', 'انضم كبائع أو حرفي', 'Become a Seller') }}</span>
  </a>
</div>
