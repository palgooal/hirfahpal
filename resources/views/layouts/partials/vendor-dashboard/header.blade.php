@php
    $vendorOrderNotifications = auth('vendor')->user()
        ->notifications()
        ->whereIn('type', [\App\Notifications\VendorOrderPlaced::class, \App\Notifications\DeliveryOrderUpdate::class])
        ->latest()
        ->take(8)
        ->get();
    $unreadVendorOrderNotifications = auth('vendor')->user()->unreadNotifications()
        ->whereIn('type', [\App\Notifications\VendorOrderPlaced::class, \App\Notifications\DeliveryOrderUpdate::class])
        ->count();
@endphp

<header class="pc-header">
    <div class="header-wrapper vendor-header-wrapper">
        <ul class="vendor-header-group">
            {{-- Desktop: hide/show the sidebar. --}}
            <li class="pc-h-item vendor-desktop-only">
                <button
                    type="button"
                    class="pc-head-link vendor-icon-button"
                    data-vendor-sidebar-toggle
                    aria-controls="vendor-sidebar"
                    aria-expanded="true"
                    aria-label="{{ t('vendor.Menu_Collapse', 'Collapse menu') }}"
                    data-label-collapse="{{ t('vendor.Menu_Collapse', 'Collapse menu') }}"
                    data-label-expand="{{ t('vendor.Menu_Expand', 'Expand menu') }}"
                >
                    <i class="ti ti-menu-2" aria-hidden="true"></i>
                </button>
            </li>
            {{-- Mobile and tablet: open the sidebar as a drawer. --}}
            <li class="pc-h-item vendor-mobile-only">
                <button
                    type="button"
                    class="pc-head-link vendor-icon-button"
                    data-vendor-drawer-toggle
                    aria-controls="vendor-sidebar"
                    aria-expanded="false"
                    aria-label="{{ t('vendor.Menu', 'Menu') }}"
                >
                    <i class="ti ti-menu-2" aria-hidden="true"></i>
                </button>
            </li>
        </ul>

        <ul class="vendor-header-group">
            <li class="pc-h-item">
                @include('layouts.partials.vendor-dashboard.language-switcher')
            </li>

            <li class="pc-h-item vendor-notifications" data-vendor-dropdown>
                <button type="button" class="vendor-notifications-trigger" data-vendor-dropdown-toggle
                    aria-haspopup="true" aria-expanded="false" aria-controls="vendor-notifications-dropdown"
                    aria-label="{{ t('vendor.Notifications', 'Notifications') }}">
                    <i class="ph-duotone ph-bell" aria-hidden="true"></i>
                    @if ($unreadVendorOrderNotifications > 0)
                        <span class="vendor-notifications-count" aria-label="{{ $unreadVendorOrderNotifications }}">{{ $unreadVendorOrderNotifications }}</span>
                    @endif
                </button>
                <div class="vendor-dropdown vendor-notifications-dropdown" id="vendor-notifications-dropdown" hidden>
                    <p class="vendor-notifications-heading">{{ t('vendor.Notifications', 'Notifications') }}</p>
                    @forelse ($vendorOrderNotifications as $notification)
                        @php
                            $vendorOrderMessage = $notification->type === \App\Notifications\DeliveryOrderUpdate::class
                                ? str_replace(':number', (string) ($notification->data['vendor_order_number'] ?? ''), t('vendor.Delivery_Completed_Notification', 'تم تسليم الطلب :number بنجاح'))
                                : str_replace(
                                ':product',
                                (string) ($notification->data['product_name'] ?? ''),
                                t('vendor.New_Order_Notification', 'New order received: :product')
                            );
                        @endphp
                        <div @class(['vendor-notification', 'is-unread' => is_null($notification->read_at)])>
                            <a class="vendor-notification-link" href="{{ route('vendor.dashboard.notifications.visit', $notification->id) }}">
                                <i class="ph-duotone ph-shopping-bag" aria-hidden="true"></i>
                                <span>{{ $vendorOrderMessage }}@if ($notification->type === \App\Notifications\VendorOrderPlaced::class && ! empty($notification->data['order_number'])) <bdi>({{ $notification->data['order_number'] }})</bdi>@endif</span>
                            </a>
                            <form method="POST" action="{{ route('vendor.dashboard.notifications.destroy', $notification->id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="vendor-notification-dismiss" aria-label="{{ t('vendor.Dismiss_Notification', 'Dismiss notification') }}">
                                    <i class="ph-duotone ph-x" aria-hidden="true"></i>
                                </button>
                            </form>
                        </div>
                    @empty
                        <p class="vendor-notifications-empty">{{ t('vendor.No_New_Notifications', 'No new notifications') }}</p>
                    @endforelse
                </div>
            </li>

            <li class="pc-h-item vendor-user-menu" data-vendor-dropdown>
                <button
                    type="button"
                    class="vendor-user-trigger"
                    data-vendor-dropdown-toggle
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-controls="vendor-user-dropdown"
                    aria-label="{{ t('vendor.Account_Menu', 'Account menu') }}: {{ $displayName }}"
                >
                    @if ($logo)<img src="{{ $logo }}" alt="" class="vendor-monogram vendor-monogram-sm object-fit-cover">@else<span class="vendor-monogram vendor-monogram-sm" aria-hidden="true">{{ $initial }}</span>@endif
                    <span class="vendor-user-trigger-name" dir="auto">{{ $displayName }}</span>
                    <i class="ti ti-chevron-down vendor-user-trigger-caret" aria-hidden="true"></i>
                </button>

                <div class="vendor-dropdown" id="vendor-user-dropdown" hidden>
                    <div class="vendor-dropdown-identity">
                        @if ($logo)<img src="{{ $logo }}" alt="" class="vendor-monogram object-fit-cover">@else<span class="vendor-monogram" aria-hidden="true">{{ $initial }}</span>@endif
                        <span class="vendor-dropdown-identity-text">
                            <span class="vendor-dropdown-name"><bdi>{{ $displayName }}</bdi></span>
                            <span class="vendor-dropdown-role">{{ t('vendor.Portal', 'Vendor portal') }}</span>
                        </span>
                    </div>
                    <form method="POST" action="{{ route('vendor.logout') }}">
                        @csrf
                        <button type="submit" class="vendor-dropdown-item">
                            <i class="ph-duotone ph-sign-out" aria-hidden="true"></i>
                            <span>{{ t('vendor.Sign_Out', 'Sign out') }}</span>
                        </button>
                    </form>
                </div>
            </li>
        </ul>
    </div>
</header>
