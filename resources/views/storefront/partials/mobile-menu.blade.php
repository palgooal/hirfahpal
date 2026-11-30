@php($onHome = request()->routeIs('home'))
    <div id="mobileMenu" class="hidden border-t border-line bg-surface px-5 py-4 lg:hidden">
      <nav class="grid gap-1 text-sm font-semibold">
        <a href="{{ $onHome ? '#home' : route('home') }}" class="py-2">الرئيسية</a>

        <div class="mobile-nav-dropdown">
          <button type="button" class="mobile-nav-dropdown-toggle flex w-full items-center justify-between py-2"
            aria-expanded="false">
            <span>تسوّق</span>
            <i data-lucide="chevron-down" class="h-4 w-4 transition-transform duration-200"></i>
          </button>
          <div class="mobile-nav-dropdown-panel hidden ps-4">
            @foreach ($navigationCategories as $navigationCategory)
<a href="{{ route('browse', ['category' => $navigationCategory->slug]) }}" class="block py-2 text-muted">{{ $navigationCategory->name }}</a>
@endforeach

            <a href="{{ route('categories') }}" class="block py-2 font-bold text-olive">استعراض جميع الفئات</a>
          </div>
        </div>

        <a href="{{ route('vendors') }}" class="py-2">الحرفيون والمتاجر</a>
        <a href="{{ route('browse', ['sale' => 1]) }}" class="py-2">العروض</a>
        <a href="{{ $onHome ? '#season' : route('home') . '#season' }}" class="py-2">مختارات الموسم</a>
        <a href="{{ $onHome ? '#artisans' : route('home') . '#artisans' }}" class="py-2">حكايات حِرفة</a>
      </nav>

      {{-- JOIN-03: the links to the existing vendor and delivery driver registration pages, below the primary links. The
           texts reuse JOIN-02's heading (storefront.Footer_Join_Title) and JOIN-01's labels (storefront.Top_Bar_Join_*),
           read without auto-creating rows with the approved label of the page language as the default. Tiles at least
           44px high; the icons are the storefront's own SVGs used as masks, so they take the link colour. --}}
      @php($mobileJoinText = function (string $key, string $ar, string $en): string {
          $autoCreate = config('palgoals-locale.auto_create');
          config(['palgoals-locale.auto_create' => false]);

          try {
              return t('storefront.'.$key, app()->getLocale() === 'ar' ? $ar : $en);
          } finally {
              config(['palgoals-locale.auto_create' => $autoCreate]);
          }
      })
      <nav class="mt-3 border-t border-line pt-4" aria-labelledby="mobileJoinTitle" data-mobile-join>
        <p id="mobileJoinTitle" class="mb-2 text-xs font-bold leading-4 text-muted">{{ $mobileJoinText('Footer_Join_Title', 'انضم إلى حرفة', 'Join Hirfah') }}</p>
        <ul class="grid gap-2 text-sm font-semibold">
          @foreach ([
              ['vendor', route('vendor.register'), 'arrival-shop.svg', $mobileJoinText('Top_Bar_Join_Seller', 'انضم كبائع أو حرفي', 'Become a Seller')],
              ['delivery-driver', route('delivery-driver.register'), 'trust-truck.svg', $mobileJoinText('Top_Bar_Join_Delivery_Partner', 'انضم كمندوب توصيل', 'Become a Delivery Partner')],
          ] as [$joinKey, $joinUrl, $joinIcon, $joinLabel])
            <li><a href="{{ $joinUrl }}" data-mobile-join-link="{{ $joinKey }}"
                class="flex min-h-11 items-center gap-2.5 rounded-xl bg-canvas px-3 py-2 text-olive focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-olive">
                <span aria-hidden="true" class="h-4 w-4 shrink-0 bg-current"
                  style="mask: url('{{ asset('assets/storefront/imgs/mcp/'.$joinIcon) }}') center / contain no-repeat; -webkit-mask: url('{{ asset('assets/storefront/imgs/mcp/'.$joinIcon) }}') center / contain no-repeat;"></span>
                <span>{{ $joinLabel }}</span>
              </a></li>
          @endforeach
        </ul>
      </nav>
    </div>
