import { addressLocations } from './storefront-address-location-fields.js';

const $ = window.jQuery;

if ($) {
    $(function () {
        // Address modal UI binds only on the Storefront addresses page.
        const $addressModal = $('#addressModal');
        if (!$('[data-profile-page]').length || !$addressModal.length) return;
        if ($addressModal.data('storefrontAddressesInitialized')) return;
        $addressModal.data('storefrontAddressesInitialized', true);

        const $addressForm = $('#addressForm');
        const $addressModalTitle = $('#addressModalTitle');
        const defaultAddressModalTitle = $addressModalTitle.text();
        const locations = addressLocations($addressForm[0]);
        const region = document.getElementById('address-region');
        const governorate = document.getElementById('address-governorate');

        // Region → Governorate → City. The server still renders every governorate for a no-JavaScript form; once a
        // region is selected, only its governorates remain available and the existing location helper narrows cities.
        if (region && governorate) {
            const options = Array.from(governorate.options).map((option) => option.cloneNode(true));
            const renderGovernorates = () => {
                const selected = governorate.value;
                const regionId = region.value;
                governorate.replaceChildren(...options
                    .filter((option) => option.value === '' || option.dataset.regionId === regionId)
                    .map((option) => option.cloneNode(true)));
                governorate.value = Array.from(governorate.options).some((option) => option.value === selected) ? selected : '';
                governorate.dispatchEvent(new Event('change'));
            };

            region.addEventListener('change', renderGovernorates);
            renderGovernorates();
        }

        // Open/close only: saving, editing and deleting addresses stay deferred until the backend exists.
        function openAddressModal(title) {
            $addressModalTitle.text(title);
            locations?.restore();
            $addressModal.removeClass('hidden');
            $('body').addClass('overflow-hidden');
        }

        // reset() alone would not restore the rebuilt city options, so the opening pair is rendered again.
        function closeAddressModal() {
            $addressModal.addClass('hidden');
            $('body').removeClass('overflow-hidden');
            $addressForm[0].reset();
            locations?.restore();
            $addressModalTitle.text(defaultAddressModalTitle);
        }

        $('[data-open-address-modal]').on('click', function () {
            openAddressModal(defaultAddressModalTitle);
        });
        $('[data-edit-address]').on('click', function () {
            openAddressModal('تعديل العنوان');
        });

        $('[data-close-address-modal]').on('click', closeAddressModal);
        $addressModal.on('click', function (event) {
            if ($(event.target).is('#addressModal')) {
                closeAddressModal();
            }
        });
        $(document).on('keydown.storefrontAddresses', function (event) {
            if (event.key === 'Escape' && !$addressModal.hasClass('hidden')) {
                closeAddressModal();
            }
        });
    });
}
