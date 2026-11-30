<?php

use App\Filament\Admin\Pages\AnalyticsDashboard;
use App\Filament\Admin\Widgets\BookingCalendarWidget;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Department;
use App\Models\Salon;
use App\Models\Service;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\UserSubscription;
use App\Notifications\SubscriptionExpiringNotification;
use App\Services\AccountNotifications;
use App\Services\AccountService;
use App\Services\BookingService;
use App\Support\ManagementAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['subscriptions.enabled' => false]);
    Notification::fake();
    Role::findOrCreate('owner', 'web');
    $this->owner = User::factory()->create(['is_approved' => true]);
    $this->owner->assignRole('owner');
    $this->other = User::factory()->create(['is_approved' => true]);
    $this->other->assignRole('owner');
    $this->salon = Salon::create(['name' => 'Free salon', 'owner_name' => 'Owner',
        'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        'number_of_staff' => 1, 'open_time' => '09:00', 'close_time' => '18:00', 'show_price' => true]);
    $department = Department::create(['name' => 'Hair', 'slug' => 'hair']);
    $category = Category::create(['name' => 'Cut', 'department_id' => $department->id]);
    $this->serviceData = ['title' => 'Cut', 'slug' => 'cut', 'description' => 'Haircut',
        'department_id' => $department->id, 'category_id' => $category->id,
        'price' => 100, 'duration' => 30, 'status' => 'published'];
    $this->service = Service::create($this->serviceData + ['created_by' => $this->owner->id, 'updated_by' => $this->owner->id]);
    $this->bookingData = ['salon_id' => $this->salon->id, 'service_id' => $this->service->id,
        'name' => 'Client', 'email' => 'client@example.com', 'phone' => '0700000000',
        'date' => today()->addDay()->format('Y-m-d'), 'time' => '10:00'];
});

it('allows free management and features without inventing a subscription', function () {
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/owner/overview')->assertOk()
        ->assertJsonPath('data.subscriptions_enabled', false)
        ->assertJsonPath('data.access_mode', 'free')
        ->assertJsonPath('data.capabilities.manage', true)
        ->assertJsonPath('data.capabilities.calendar', true)
        ->assertJsonPath('data.capabilities.analytics', true)
        ->assertJsonPath('data.capabilities.create_salon', true)
        ->assertJsonPath('data.subscription', null);
    $this->getJson('/api/v1/owner/reports')->assertOk();
    $this->getJson('/api/v1/owner/calendar?date='.today()->format('Y-m-d'))->assertOk();
    $this->actingAs($this->owner, 'web');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    expect(AnalyticsDashboard::canAccess())->toBeTrue()
        ->and(BookingCalendarWidget::canView())->toBeTrue()
        ->and($this->owner->hasActiveSubscription())->toBeFalse();
    $this->get('/filament/owner-dashboard')->assertOk()->assertSee('Free access')
        ->assertDontSee('Membership days remaining')->assertDontSee('View subscription options')
        ->assertDontSee('Your membership')->assertDontSee('Subscription Plans');
    $this->get('/filament/bookings')->assertOk();
    $this->assertDatabaseCount('user_subscriptions', 0);
});

it('creates salons and services without package limits while retaining validation and ownership', function () {
    Sanctum::actingAs($this->owner);
    foreach (range(1, 3) as $number) {
        $this->postJson('/api/v1/owner/salons', ['name' => 'Salon '.$number, 'owner_name' => 'Owner',
            'number_of_staff' => 999, 'show_price' => true, 'owner_id' => $this->other->id])->assertCreated();
    }
    $this->postJson('/api/v1/owner/services', $this->serviceData + ['salon_id' => $this->salon->id])->assertCreated();
    expect(Salon::where('created_by', $this->other->id)->count())->toBe(0);
    $this->postJson('/api/v1/owner/salons', ['name' => 'Invalid'])->assertUnprocessable();
    $this->postJson('/api/v1/owner/services', array_merge($this->serviceData, ['salon_id' => $this->salon->id, 'price' => -1]))->assertUnprocessable();
    Sanctum::actingAs($this->other);
    $this->patchJson('/api/v1/owner/salons/'.$this->salon->id, [])->assertNotFound();
});

it('accepts public bookings and owner approval while retaining slot and ownership checks', function () {
    $booking = app(BookingService::class)->create($this->bookingData);
    expect($booking->status)->toBe('pending');
    expect(fn () => app(BookingService::class)->create($this->bookingData))->toThrow(ValidationException::class);
    Sanctum::actingAs($this->owner);
    $version = $this->getJson('/api/v1/owner/bookings')->assertOk()->json('data.0.version');
    $this->patchJson('/api/v1/owner/bookings/'.$booking->id, ['version' => $version, 'status' => 'approved'])
        ->assertOk()->assertJsonPath('data.status', 'approved');
    Sanctum::actingAs($this->other);
    $this->patchJson('/api/v1/owner/bookings/'.$booking->id, ['version' => $version, 'status' => 'rejected'])->assertNotFound();
});

it('keeps approval email verification and owner roles mandatory in free mode', function () {
    foreach ([['is_approved' => false], ['is_approved' => true, 'email_verified_at' => null]] as $changes) {
        $this->owner->update($changes);
        Sanctum::actingAs($this->owner->fresh());
        $this->getJson('/api/v1/owner/overview')->assertForbidden();
        expect(ManagementAccess::owner($this->owner->fresh(), true))->toBeFalse()
            ->and(Gate::forUser($this->owner->fresh())->allows('create', Booking::class))->toBeFalse();
    }
    $this->owner->update(['is_approved' => true, 'email_verified_at' => now()]);
    $this->owner->removeRole('owner');
    expect(ManagementAccess::owner($this->owner->fresh(), true))->toBeFalse();
});

it('restores paid restrictions when the feature is enabled', function () {
    config(['subscriptions.enabled' => true]);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/owner/overview')->assertOk()->assertJsonPath('data.capabilities.manage', false);
    $this->getJson('/api/v1/owner/bookings')->assertForbidden();
    $this->postJson('/api/v1/owner/salons', [])->assertForbidden();
    expect(fn () => app(BookingService::class)->create($this->bookingData))
        ->toThrow(HttpException::class);
});

it('ignores expired plans and disabled package features in free mode without altering history', function () {
    $package = SubscriptionPackage::create(['name' => 'Old plan', 'slug' => 'old-plan', 'price' => 100,
        'duration_days' => 30, 'max_salons' => 1, 'max_staff' => 1, 'max_services' => 1,
        'max_bookings_per_month' => 0, 'analytics' => false, 'calendar' => false, 'is_active' => true]);
    $subscription = UserSubscription::create(['user_id' => $this->owner->id, 'package_id' => $package->id,
        'status' => 'expired', 'starts_at' => now()->subMonths(2), 'ends_at' => now()->subMonth(), 'amount_paid' => 100]);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/owner/overview')->assertOk()->assertJsonPath('data.capabilities.manage', true);
    $this->getJson('/api/v1/owner/reports')->assertOk();
    $this->postJson('/api/v1/owner/salons', ['name' => 'Another', 'owner_name' => 'Owner',
        'number_of_staff' => 50, 'show_price' => true])->assertCreated();
    expect(app(BookingService::class)->create($this->bookingData)->exists)->toBeTrue()
        ->and($subscription->fresh()->status)->toBe('expired')
        ->and((float) $subscription->fresh()->amount_paid)->toBe(100.0);
});

it('hides billing pages and blocks direct payment requests in free mode', function () {
    $package = SubscriptionPackage::create(['name' => 'Archived', 'slug' => 'archived', 'price' => 100,
        'duration_days' => 30, 'max_salons' => 1, 'max_staff' => 1, 'max_services' => 1, 'is_active' => true]);
    $this->actingAs($this->owner, 'web');
    $this->get('/subscription/required')->assertRedirect(route('filament.admin.pages.owner-dashboard'));
    $this->get('/subscription/packages')->assertNotFound();
    $this->get('/subscription/checkout/'.$package->id)->assertNotFound();
    $this->post('/subscription/subscribe/'.$package->id, ['payment_method' => 'one_pay'])->assertNotFound();
    foreach (['subscription-plans', 'subscription-checkout/'.$package->id, 'user-subscriptions', 'user-subscriptions/create'] as $path) {
        $this->get('/filament/'.$path)->assertForbidden();
    }
    Role::findOrCreate('admin', 'web');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin, 'web');
    $this->get('/filament/dashboard')->assertOk()->assertSee('Owners awaiting approval')
        ->assertDontSee('Recorded subscription payments')->assertDontSee('Top Subscription Packages')
        ->assertDontSee('Subscription Packages')->assertDontSee('User Subscriptions');
    foreach (['subscription-packages', 'subscription-packages/create', 'subscription-packages/'.$package->id.'/edit', 'user-subscriptions'] as $path) {
        $this->get('/filament/'.$path)->assertForbidden();
    }
    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/owner/subscriptions', ['package_id' => $package->id, 'payment_method' => 'one_pay'])->assertForbidden();
    $this->postJson('/api/v1/owner/subscriptions', [])->assertForbidden()->assertJsonPath('code', 'subscriptions_disabled');
    $this->getJson('/api/v1/owner/subscriptions')->assertOk()
        ->assertJsonPath('data.subscriptions_enabled', false)->assertJsonPath('data.packages', [])
        ->assertJsonPath('data.history', []);
    $this->assertDatabaseCount('user_subscriptions', 0);
});

it('registers owners without plans or trials and keeps approval required', function () {
    $owner = app(AccountService::class)->register(['name' => 'New owner', 'email' => 'newowner@example.test',
        'password' => 'test-password-123', 'password_confirmation' => 'test-password-123', 'role' => 'owner'], false);
    expect($owner->is_approved)->toBeFalse()->and($owner->hasVerifiedEmail())->toBeFalse();
    $this->assertDatabaseCount('user_subscriptions', 0);
    $this->get('/register')->assertOk()->assertSee('use BookMyStyle free')->assertDontSee('90-day trial');
    config(['operations.subscription_reminders_enabled' => true]);
    $this->artisan('subscriptions:notify-expiring --send')->expectsOutput('Subscriptions are disabled; no reminders sent.')->assertSuccessful();
    Notification::assertNothingSent();
});

it('hides stored expiry warnings without deleting notification history', function () {
    $this->owner->notifications()->create(['id' => (string) Str::uuid(),
        'type' => SubscriptionExpiringNotification::class,
        'data' => ['subscription_id' => 1, 'message' => 'Renew your subscription']]);
    $notifications = app(AccountNotifications::class);
    expect($notifications->query($this->owner)->count())->toBe(0)
        ->and($notifications->unread($this->owner))->toBe(0)
        ->and($this->owner->notifications()->count())->toBe(1);
    config(['subscriptions.enabled' => true]);
    expect($notifications->query($this->owner)->count())->toBe(1)
        ->and($notifications->unread($this->owner))->toBe(1);
});

it('returns consistent mobile capabilities and keeps history for existing plans in free mode', function (string $status) {
    $package = SubscriptionPackage::create(['name' => 'Existing plan', 'slug' => 'existing-plan', 'price' => 100,
        'duration_days' => 30, 'max_salons' => 1, 'max_staff' => 1, 'max_services' => 1,
        'max_bookings_per_month' => 0, 'analytics' => false, 'calendar' => false, 'is_active' => true]);
    UserSubscription::create(['user_id' => $this->owner->id, 'package_id' => $package->id,
        'status' => $status, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'amount_paid' => 100]);
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/owner/overview')->assertOk()
        ->assertJsonPath('data.access_mode', 'free')->assertJsonPath('data.capabilities.manage', true)
        ->assertJsonPath('data.capabilities.analytics', true)->assertJsonPath('data.capabilities.calendar', true);
    $this->getJson('/api/v1/owner/subscriptions')->assertOk()
        ->assertJsonPath('data.subscriptions_enabled', false)->assertJsonPath('data.packages', [])
        ->assertJsonCount(1, 'data.history')->assertJsonPath('data.history.0.status', $status);
    $this->getJson('/api/v1/owner/reports')->assertOk();
    $this->getJson('/api/v1/owner/calendar?date='.today()->format('Y-m-d'))->assertOk();
})->with(['active', 'expired', 'pending']);
