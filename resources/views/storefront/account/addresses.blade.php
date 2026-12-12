<main data-profile-page>
  @include('storefront.account.page-header', [
      'current' => 'العنوان',
      'eyebrow' => 'عناوين التوصيل المحفوظة',
      'title' => 'العنوان',
      'subtitle' => 'أضف عناوين التوصيل أو عدّلها لتظهر لك عند إتمام الطلب.',
  ])
  <section class="bg-canvas px-4 py-10 sm:py-12 lg:px-8">
    <div class="mx-auto grid max-w-[1216px] gap-6 lg:grid-cols-[250px_minmax(0,1fr)] lg:items-start">
      @include('storefront.account.sidebar', ['active' => 'addresses'])
      <div class="min-w-0 flex flex-col gap-6">
        <!-- Saved addresses -->
        <section class="rounded-[20px] border border-line bg-surface p-5 shadow-card sm:p-6" aria-labelledby="addressesTitle">
          <div class="flex items-center justify-between gap-4 border-b border-line pb-5">
            <div class="text-start">
              <h2 id="addressesTitle" class="text-[22px] font-semibold leading-8 text-ink">عناوين التوصيل</h2>
              <p class="mt-1 text-sm leading-6 text-muted">إدارة العناوين المحفوظة التي تظهر عند إتمام الطلب.</p>
            </div>
            <button type="button" data-open-address-modal
              class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-[12px] border border-line bg-canvas px-4 text-xs font-bold text-olive transition-colors hover:border-olive/50">
              <i data-lucide="plus" class="h-4 w-4"></i>
              <span>إضافة عنوان</span>
            </button>
          </div>

          <div id="addressList" class="mt-5 grid gap-4 sm:grid-cols-2">
            @foreach ($addresses as $address)
<article class="address-list-card flex flex-col gap-3 rounded-[16px] border border-line bg-canvas p-4 text-start"
              data-address-id="{{ $address->id }}">
              <div class="flex items-start justify-between gap-3">
                <span class="flex items-center gap-2">
                  <span class="flex h-9 w-9 items-center justify-center rounded-full bg-olive/10 text-olive"><i
                      data-lucide="home" class="h-4 w-4"></i></span>
                  <strong class="text-sm font-bold leading-6 text-ink">{{ $address->label }}</strong>
                </span>
                @if ($address->is_default)<span class="rounded-full border border-sage/40 bg-sage/20 px-2.5 py-0.5 text-[11px] font-bold text-olive">افتراضي</span>@endif
              </div>
              <p class="text-sm leading-6 text-muted">{{ $address->recipient_name }}<br>{{ $address->governorate?->name }} {{ $address->city?->name }}، {{ $address->address_line }}<br><bdi>{{ $address->phone }}</bdi></p>
              <div class="mt-1 flex items-center gap-3 border-t border-line/70 pt-3 text-xs font-bold">
                <a href="{{ route('customer.addresses', ['edit' => $address->id]) }}" data-edit-address class="text-olive underline underline-offset-2">تعديل</a>
                <button form="delete-address-{{ $address->id }}" type="submit" data-remove-address class="text-[#A13D2B] underline underline-offset-2">حذف</button><form hidden id="delete-address-{{ $address->id }}" method="POST" action="{{ route('customer.addresses.destroy', $address) }}">@csrf
@method('DELETE')</form>
              </div>
            </article>
@endforeach

          </div>

          <div data-address-empty-state class="mt-5 {{ $addresses->isNotEmpty() ? 'hidden' : 'flex' }} flex-col items-center gap-3 rounded-[16px] border border-dashed border-line bg-canvas px-4 py-10 text-center">
            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-surface text-muted shadow-card">
              <i data-lucide="map-pin-off" class="h-6 w-6"></i>
            </span>
            <h3 class="text-base font-bold leading-6 text-ink">لا يوجد عناوين محفوظة</h3>
            <p class="max-w-xs text-sm leading-6 text-muted">أضف عنوان توصيل ليسهل عليك إتمام طلباتك القادمة.</p>
            <button type="button" data-open-address-modal
              class="mt-1 inline-flex h-10 items-center justify-center gap-2 rounded-[12px] bg-sage px-4 text-xs font-bold text-ink shadow-sm">
              <span>إضافة عنوان جديد</span>
            </button>
          </div>
        </section>
      </div>
    </div>
  </section>
</main>

<div id="addressModal" class="fixed start-0 end-0 top-0 bottom-0 z-[90] {{ $editingAddress || $errors->any() ? '' : 'hidden' }} bg-ink/50 p-4 backdrop-blur-sm"
  role="dialog" aria-modal="true" aria-labelledby="addressModalTitle">
  <div class="mx-auto mt-16 max-w-lg rounded-[20px] border border-line bg-surface p-5 shadow-soft sm:p-6">
    <div class="flex items-start justify-between gap-4 border-b border-line pb-4">
      <h2 id="addressModalTitle" class="text-lg font-bold leading-7 text-ink">إضافة عنوان جديد</h2>
      <button type="button" data-close-address-modal
        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-line bg-canvas text-muted hover:text-ink"
        aria-label="إغلاق"><i data-lucide="x" class="h-4 w-4"></i></button>
    </div>
    <form id="addressForm" method="POST" action="{{ $editingAddress ? route('customer.addresses.update', $editingAddress) : route('customer.addresses.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2" novalidate>@csrf @if($editingAddress) @method('PATCH') @endif @if ($returnToCheckout ?? false)<input type="hidden" name="return_to" value="checkout">@endif<input type="hidden" name="recipient_name" value="{{ $editingAddress?->recipient_name ?? auth('customer')->user()->name }}">
      <label class="text-start">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">اسم العنوان</span>
        <input type="text" name="label" value="{{ old('label', $editingAddress?->label) }}" required placeholder="المنزل، العمل..."
          @error('label') aria-invalid="true" aria-describedby="address-label-error" @enderror
          class="h-12 w-full rounded-[14px] border @error('label') border-[#A13D2B]/60 @else border-line @enderror bg-canvas px-4 text-sm outline-none transition-colors focus:border-olive">
        @error('label')<p id="address-label-error" class="mt-1.5 text-xs font-semibold text-[#A13D2B]">{{ $message }}</p>@enderror
      </label>
      <label class="text-start">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">رقم الهاتف</span>
        <input type="tel" name="phone" value="{{ old('phone', $editingAddress?->phone) }}" required placeholder="05xxxxxxxx"
          @error('phone') aria-invalid="true" aria-describedby="address-phone-error" @enderror
          class="h-12 w-full rounded-[14px] border @error('phone') border-[#A13D2B]/60 @else border-line @enderror bg-canvas px-4 text-sm outline-none transition-colors focus:border-olive">
        @error('phone')<p id="address-phone-error" class="mt-1.5 text-xs font-semibold text-[#A13D2B]">{{ $message }}</p>@enderror
      </label>
      @php
        // Governorate → City, both required (UAT-07). Nothing is preselected unless submitted or stored, and a stored value
        // the active lists no longer offer (inactive, or a city outside them) stays as a selected option marked unavailable,
        // never disabled, so the customer sees what to replace (the server refuses it until an active pair is chosen). Every
        // option is rendered, so the form works without JavaScript; storefront-address-location-fields.js narrows the cities
        // to the chosen governorate (data-governorate-id).
        $selectedGovernorate = (string) old('governorate_id', $editingAddress?->governorate_id);
        $selectedCity = (string) old('city_id', $editingAddress?->city_id);
        $selectedRegion = (string) old('region_id', $governorates->firstWhere('id', (int) $selectedGovernorate)?->region_id);
        $unavailableGovernorate = $editingAddress?->governorate_id && ! $governorates->contains('id', $editingAddress->governorate_id) ? $editingAddress->governorate : null;
        $unavailableCity = $editingAddress?->city_id && ! $governorates->pluck('cities')->flatten()->contains('id', $editingAddress->city_id) ? $editingAddress->city : null;
      @endphp
      <label class="text-start sm:col-span-2">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">المنطقة</span>
        <select id="address-region" name="region_id" required class="h-12 w-full rounded-[14px] border border-line bg-canvas px-4 text-sm outline-none transition-colors focus:border-olive"><option value="" @selected($selectedRegion === '')>— اختر المنطقة —</option>@foreach ($regions as $region)<option value="{{ $region->id }}" @selected($selectedRegion === (string) $region->id)>{{ $region->name }}</option>@endforeach</select>
      </label>
      <label class="text-start sm:col-span-2">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">المحافظة</span>
        <select id="address-governorate" name="governorate_id" required @error('governorate_id') aria-invalid="true" aria-describedby="address-governorate-error" @enderror
          class="h-12 w-full rounded-[14px] border @error('governorate_id') border-[#A13D2B]/60 @else border-line @enderror bg-canvas px-4 text-sm outline-none transition-colors focus:border-olive"><option value="" @selected($selectedGovernorate === '')>— اختر المحافظة —</option>@if ($unavailableGovernorate)<option value="{{ $unavailableGovernorate->id }}" @selected($selectedGovernorate === (string) $unavailableGovernorate->id)>{{ $unavailableGovernorate->name }} (غير متاحة)</option>@endif @foreach ($governorates as $governorate)<option value="{{ $governorate->id }}" data-region-id="{{ $governorate->region_id }}" @selected($selectedGovernorate === (string) $governorate->id)>{{ $governorate->name }}</option>@endforeach</select>
        @error('governorate_id')<p id="address-governorate-error" class="mt-1.5 text-xs font-semibold text-[#A13D2B]">{{ $message }}</p>@enderror
      </label>
      <label class="text-start sm:col-span-2">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">المدينة / البلدة</span>
        <select id="address-city" name="city_id" required @error('city_id') aria-invalid="true" aria-describedby="address-city-error" @enderror
          class="h-12 w-full rounded-[14px] border @error('city_id') border-[#A13D2B]/60 @else border-line @enderror bg-canvas px-4 text-sm outline-none transition-colors focus:border-olive"><option value="" @selected($selectedCity === '')>— اختر المدينة / البلدة —</option>@if ($unavailableCity)<option value="{{ $unavailableCity->id }}" data-governorate-id="{{ $unavailableCity->governorate_id }}" @selected($selectedCity === (string) $unavailableCity->id)>{{ $unavailableCity->name }} (غير متاحة)</option>@endif @foreach ($governorates as $governorate)@if ($governorate->cities->isNotEmpty())<optgroup label="{{ $governorate->name }}" data-governorate-id="{{ $governorate->id }}">@foreach ($governorate->cities as $city)<option value="{{ $city->id }}" @selected($selectedCity === (string) $city->id)>{{ $city->name }}</option>@endforeach</optgroup>@endif @endforeach</select>
        @error('city_id')<p id="address-city-error" class="mt-1.5 text-xs font-semibold text-[#A13D2B]">{{ $message }}</p>@enderror
      </label>
      <label class="text-start sm:col-span-2">
        <span class="mb-2 block text-sm font-semibold leading-5 text-ink">الشارع ووصف العنوان</span>
        <textarea name="address_line" rows="3" required @error('address_line') aria-invalid="true" aria-describedby="address-line-error" @enderror
          class="w-full rounded-[14px] border @error('address_line') border-[#A13D2B]/60 @else border-line @enderror bg-canvas px-4 py-3 text-sm leading-6 outline-none transition-colors focus:border-olive"
          placeholder="الحي، الشارع، أقرب علامة واضحة">{{ old('address_line', $editingAddress?->address_line) }}</textarea>
        @error('address_line')<p id="address-line-error" class="mt-1.5 text-xs font-semibold text-[#A13D2B]">{{ $message }}</p>@enderror
      </label>
      <div class="flex items-center justify-end gap-3 sm:col-span-2">
        <button type="button" data-close-address-modal
          class="inline-flex h-11 items-center justify-center rounded-[14px] border border-line bg-canvas px-5 text-sm font-bold text-ink">تراجع</button>
        <button type="submit"
          class="inline-flex h-11 items-center justify-center gap-2 rounded-[14px] bg-olive px-5 text-sm font-bold text-surface shadow-sm hover:bg-[#313923]">
          <span>حفظ العنوان</span>
        </button>
      </div>
    </form>
  </div>
</div>
