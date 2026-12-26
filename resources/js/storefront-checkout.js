import { addressLocations } from './storefront-address-location-fields.js';
import { initDeliverySchedule } from './storefront-delivery-schedule.js';

const $ = window.jQuery;

if ($) {
    $(function () {
        // Checkout UI binds only on the Storefront checkout page.
        const $checkoutPage = $('[data-checkout-page]');
        if (!$checkoutPage.length) return;
        if ($checkoutPage.data('storefrontCheckoutInitialized')) return;
        $checkoutPage.data('storefrontCheckoutInitialized', true);

        // Local visual state only: placing the order stays deferred until the checkout backend is integrated.
        const paymentLabels = {
            online: 'الدفع الإلكتروني',
            cod: 'الدفع عند الاستلام'
        };

        const $confirmOrderModal = $('#confirmOrderModal');
        const currency = 'ILS';
        const vendorCount = $('[data-vendor-delivery-fee]').length;
        // FE-DEL-01: the requested delivery schedule section (absent unless live, or a local preview).
        const deliverySchedule = initDeliverySchedule(document.querySelector('[data-delivery-schedule]'));

        function formatAmount(amount) {
            return `${Number(amount || 0).toFixed(2)} ${currency}`;
        }

        function renderDeliveryFee(fee) {
            const deliveryFee = Math.max(0, Number(fee) || 0);
            const deliveryTotal = deliveryFee * vendorCount;

            $('[data-vendor-delivery-fee]').text(formatAmount(deliveryFee));
            $('[data-vendor-grand-total]').each(function () {
                $(this).text(formatAmount(Number($(this).data('vendorSubtotal')) + deliveryFee));
            });
            $('[data-delivery-total]').text(formatAmount(deliveryTotal));
            $('[data-grand-total]').each(function () {
                $(this).text(formatAmount(Number($(this).data('subtotal')) + deliveryTotal));
            });
        }

        function getSelectedPayment() {
            return $('input[name="paymentMethod"]:checked').val() || '';
        }

        function setPrimaryReady(isReady) {
            $('#placeOrderButton')
                .attr('aria-disabled', isReady ? 'false' : 'true')
                .toggleClass('opacity-70', !isReady)
                .toggleClass('hover:bg-[#313923]', isReady);
        }

        function clearPaymentError() {
            $('#paymentError').addClass('hidden').text('');
            $('[data-payment-selector]').removeClass('border-[#A13D2B]/30 bg-[#A13D2B]/10');
        }

        function showPaymentError() {
            $('#paymentError').removeClass('hidden').text('اختر طريقة الدفع قبل تأكيد الطلب.');
            $('[data-payment-selector]').addClass('border-[#A13D2B]/30 bg-[#A13D2B]/10');
        }

        function renderPaymentSelection(value) {
            $('.payment-card').each(function () {
                const $card = $(this);
                const isSelected = $card.data('paymentValue') === value;

                $card
                    .attr('aria-checked', isSelected ? 'true' : 'false')
                    .toggleClass('border-olive bg-olive/5 shadow-card', isSelected)
                    .toggleClass('border-line bg-surface', !isSelected);
                $card.find('.payment-check').toggleClass('opacity-100', isSelected).toggleClass('scale-75 opacity-0', !isSelected);
            });

            $('[data-selected-payment]').text(paymentLabels[value] || 'لم يتم الاختيار بعد');
            setPrimaryReady(Boolean(value));
        }

        function closeModal() {
            $confirmOrderModal.addClass('hidden');
            $('body').removeClass('overflow-hidden');
        }

        function openModal() {
            $('[data-confirm-payment]').text(paymentLabels[getSelectedPayment()]);
            $confirmOrderModal.removeClass('hidden');
            $('body').addClass('overflow-hidden');
            $('#finalConfirmButton').trigger('focus');
        }

        function setNewAddressFormEnabled(isEnabled) {
            $('#newAddressForm [data-new-address-fields]').prop('disabled', !isEnabled);
        }

        $('input[name="addressChoice"]').on('change', function () {
            const isNewAddress = $(this).val() === 'new';
            $('#newAddressForm').toggleClass('hidden', !isNewAddress);
            setNewAddressFormEnabled(isNewAddress);
            $('[data-add-address]').attr('aria-expanded', isNewAddress ? 'true' : 'false');
            renderDeliveryFee(isNewAddress
                ? $('#address-region option:selected').data('deliveryFee')
                : $(this).data('deliveryFee'));
        });

        // UAT-07: the new address's city follows its governorate (the same module as the address book).
        addressLocations(document.getElementById('newAddressForm'));

        // Region → Governorate: retain all options for non-JavaScript submissions, but only offer governorates in the
        // selected region in the interactive checkout form.
        const region = document.getElementById('address-region');
        const governorate = document.getElementById('address-governorate');
        if (region && governorate) {
            const options = Array.from(governorate.options).map((option) => option.cloneNode(true));
            const renderGovernorates = () => {
                const selected = governorate.value;
                governorate.replaceChildren(...options
                    .filter((option) => option.value === '' || option.dataset.regionId === region.value)
                    .map((option) => option.cloneNode(true)));
                governorate.value = Array.from(governorate.options).some((option) => option.value === selected) ? selected : '';
                governorate.dispatchEvent(new Event('change'));
            };

            region.addEventListener('change', renderGovernorates);
            region.addEventListener('change', () => renderDeliveryFee(region.selectedOptions[0]?.dataset.deliveryFee));
            renderGovernorates();
        }

        $('.address-card').on('click keydown', function (event) {
            // UAT-07: the "complete the address" link inside an incomplete saved address keeps its own navigation.
            if ($(event.target).closest('a').length) return;
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();

            $(this).find('input[name="addressChoice"]').prop('checked', true).trigger('change');

            $('.address-card').removeClass('border-olive bg-olive/5 shadow-card').addClass('border-line bg-surface');
            $(this).removeClass('border-line bg-surface').addClass('border-olive bg-olive/5 shadow-card');
        });

        $('[data-add-address]').on('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            const $newAddressOption = $('[data-new-address-option]');
            $('#addressChoiceNew').prop('checked', true).trigger('change');
            $('.address-card').removeClass('border-olive bg-olive/5 shadow-card').addClass('border-line bg-surface');
            $newAddressOption.removeClass('border-line bg-surface').addClass('border-olive bg-olive/5 shadow-card').trigger('focus');
        });

        $('.payment-card').on('click keydown', function (event) {
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();

            $('#' + $(this).attr('for')).prop('checked', true).trigger('change');
            clearPaymentError();
            renderPaymentSelection($(this).data('paymentValue'));
        });

        $('input[name="paymentMethod"]').on('change', function () {
            clearPaymentError();
            renderPaymentSelection(getSelectedPayment());
        });

        $('#placeOrderButton').on('click', function () {
            // FE-DEL-01: validate() only blocks when the live schedule is required; a preview never blocks.
            const scheduleReady = deliverySchedule ? deliverySchedule.validate() : true;
            if (!getSelectedPayment()) {
                showPaymentError();
                return;
            }
            if (!scheduleReady) return;

            openModal();
        });

        $('[data-close-confirm-modal]').on('click', closeModal);

        $confirmOrderModal.on('click', function (event) {
            if ($(event.target).is($confirmOrderModal)) closeModal();
        });

        $(document).on('keydown', function (event) {
            if (event.key === 'Escape' && !$confirmOrderModal.hasClass('hidden')) closeModal();
        });

        // #finalConfirmButton is intentionally left without a handler: no order is created from this static page.

        renderPaymentSelection('');
        const selectedAddress = $('input[name="addressChoice"]:checked');
        setNewAddressFormEnabled(selectedAddress.val() === 'new');
        renderDeliveryFee(selectedAddress.val() === 'new'
            ? $('#address-region option:selected').data('deliveryFee')
            : selectedAddress.data('deliveryFee'));
    });
}
