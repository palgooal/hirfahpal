<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\RoleUser;
use App\Models\Vendor;
use App\Notifications\VendorRegistrationReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorRegistrationNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_registration_notifies_only_active_admins_who_can_review_vendors(): void
    {
        $superAdmin = $this->admin(superAdmin: true);
        $reviewer = $this->admin(['vendors.view']);
        $inactiveReviewer = $this->admin(['vendors.view'], 'pending');
        $unrelatedAdmin = $this->admin();

        $this->post(route('vendor.register.store'), $this->registrationInput())
            ->assertRedirect(route('vendor.login'));

        $vendor = Vendor::sole();

        foreach ([$superAdmin, $reviewer] as $admin) {
            $notification = $admin->fresh()->notifications()->sole();

            $this->assertSame(VendorRegistrationReceived::class, $notification->type);
            $this->assertSame($vendor->id, $notification->data['vendor_id']);
            $this->assertSame('Store Owner', $notification->data['vendor_name']);
        }

        $this->assertCount(0, $inactiveReviewer->fresh()->notifications);
        $this->assertCount(0, $unrelatedAdmin->fresh()->notifications);
    }

    public function test_opening_a_notification_marks_it_read_and_opens_pending_vendor_requests(): void
    {
        $admin = $this->admin(['vendors.view']);
        $notification = $this->notificationFor($admin);

        $this->actingAs($admin, 'admin')
            ->get(route('dashboard.vendor-registration-notifications.visit', $notification->id))
            ->assertRedirect(route('dashboard.vendors.index', ['approval_status' => 'pending']));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_admin_can_dismiss_only_their_own_vendor_registration_notification(): void
    {
        $admin = $this->admin(['vendors.view']);
        $otherAdmin = $this->admin(['vendors.view']);
        $notification = $this->notificationFor($admin);
        $otherNotification = $this->notificationFor($otherAdmin);

        $this->actingAs($admin, 'admin')
            ->delete(route('dashboard.vendor-registration-notifications.destroy', $notification->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);

        $this->actingAs($admin, 'admin')
            ->delete(route('dashboard.vendor-registration-notifications.destroy', $otherNotification->id))
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', ['id' => $otherNotification->id]);
    }

    private function admin(array $abilities = [], string $status = 'active', bool $superAdmin = false): Admin
    {
        $number = Admin::query()->count() + 1;
        $admin = Admin::create([
            'name' => 'Admin '.$number,
            'email' => "admin{$number}@example.test",
            'phone' => '05980000'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            'password' => 'password',
            'status' => $status,
            'super_admin' => $superAdmin,
        ]);

        foreach ($abilities as $ability) {
            RoleUser::create(['role_name' => $ability, 'user_id' => $admin->id, 'ability' => 'allow']);
        }

        return $admin;
    }

    private function notificationFor(Admin $admin): object
    {
        $vendor = Vendor::factory()->create(['name' => 'New Vendor']);
        $admin->notify(new VendorRegistrationReceived($vendor));

        return $admin->notifications()->sole();
    }

    /** @return array<string, string> */
    private function registrationInput(): array
    {
        return [
            'full_name' => 'Store Owner',
            'phone' => '0591000009',
            'email' => 'vendor@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => '1',
        ];
    }
}
