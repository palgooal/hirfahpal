<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerAddressRequest;
use App\Models\CustomerAddress;
use App\Models\Governorate;
use App\Models\Region;
use App\Support\Storefront\BrowserResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function index(Request $request): View
    {
        $editingAddress = $request->filled('edit') ? $request->user('customer')->addresses()->findOrFail($request->input('edit')) : null;

        return view('pages.customer-addresses', [
            'editingAddress' => $editingAddress,
            // UAT-07: opened from the checkout to complete an address; saving goes back to the checkout.
            'returnToCheckout' => $request->query('return') === 'checkout',
            'addresses' => $request->user('customer')
                ->addresses()
                ->with(['governorate', 'city'])
                ->latest('is_default')
                ->latest()
                ->get(),
            'governorates' => Governorate::query()
                ->where('status', 'active')
                ->with(['region', 'cities' => fn ($query) => $query->where('status', 'active')->orderBy('name')])
                ->orderBy('name')
                ->get(),
            'regions' => Region::query()->where('status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreCustomerAddressRequest $request): JsonResponse|RedirectResponse
    {
        $address = DB::transaction(function () use ($request): CustomerAddress {
            $customer = $request->user('customer');
            $data = $request->validated();

            if (($data['is_default'] ?? false) || $customer->addresses()->doesntExist()) {
                $customer->addresses()->update(['is_default' => false]);
                $data['is_default'] = true;
            }

            return $customer->addresses()->create($data);
        });

        return BrowserResponse::saved($request, $address->load(['governorate', 'city']), 201, $this->savedRoute($request));
    }

    public function update(StoreCustomerAddressRequest $request, CustomerAddress $address): JsonResponse|RedirectResponse
    {
        $this->authorizeAddress($request, $address);

        DB::transaction(function () use ($request, $address): void {
            $data = $request->validated();

            if ($data['is_default'] ?? false) {
                $request->user('customer')->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
            }

            $address->update($data);
        });

        return BrowserResponse::saved($request, $address->fresh(['governorate', 'city']), 200, $this->savedRoute($request));
    }

    /** UAT-07: back to the checkout when the form was opened from it (a fixed route name, never a URL from the request). */
    private function savedRoute(Request $request): string
    {
        return $request->input('return_to') === 'checkout' ? 'customer.checkout.show' : 'customer.addresses';
    }

    public function destroy(Request $request, CustomerAddress $address): JsonResponse|RedirectResponse
    {
        $this->authorizeAddress($request, $address);
        $wasDefault = $address->is_default;
        $address->delete();

        if ($wasDefault) {
            $request->user('customer')->addresses()->oldest()->first()?->update(['is_default' => true]);
        }

        return BrowserResponse::saved($request, ['message' => 'Address deleted.']);
    }

    private function authorizeAddress(Request $request, CustomerAddress $address): void
    {
        abort_unless((int) $address->customer_id === (int) $request->user('customer')->id, 403);
    }
}
