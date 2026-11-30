<?php

use App\Models\Booking;
use App\Models\Category;
use App\Models\Department;
use App\Models\Salon;
use App\Models\Service;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Mail::fake();
    Notification::fake();
    foreach (['owner', 'customer', 'admin'] as $role) {
        Role::findOrCreate($role, 'web');
    }
    $this->owner = User::factory()->create(['is_approved' => true]);
    $this->owner->assignRole('owner');
    $this->other = User::factory()->create(['is_approved' => true]);
    $this->other->assignRole('owner');
    $this->customer = User::factory()->create();
    $this->customer->assignRole('customer');
    $this->package = SubscriptionPackage::create(['name' => 'Mobile test', 'slug' => 'mobile-test', 'price' => 100,
        'duration_days' => 30, 'max_salons' => 2, 'max_staff' => 3, 'max_services' => 3, 'max_bookings_per_month' => 10, 'analytics' => true, 'calendar' => true, 'is_active' => true]);
    $this->subscription = UserSubscription::create(['user_id' => $this->owner->id, 'package_id' => $this->package->id,
        'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'amount_paid' => 100]);
    $this->salon = Salon::create(['name' => 'Mine', 'owner_name' => 'Owner', 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        'number_of_staff' => 2, 'open_time' => '09:00', 'close_time' => '18:00', 'show_price' => true]);
    $this->foreign = Salon::create(['name' => 'Other', 'owner_name' => 'Other', 'created_by' => $this->other->id, 'updated_by' => $this->other->id, 'number_of_staff' => 1]);
    $d = Department::create(['name' => 'Hair', 'slug' => 'hair']);
    $c = Category::create(['name' => 'Cut', 'slug' => 'cut', 'department_id' => $d->id]);
    $this->serviceData = ['title' => 'Haircut', 'slug' => 'haircut', 'description' => 'A haircut', 'department_id' => $d->id,
        'category_id' => $c->id, 'price' => 1500, 'duration' => 30, 'status' => 'published'];
    $this->service = Service::create($this->serviceData + ['created_by' => $this->owner->id, 'updated_by' => $this->owner->id]);
    $this->booking = Booking::create(['salon_id' => $this->salon->id, 'service_id' => $this->service->id, 'name' => 'Client',
        'email' => 'client@example.com', 'phone' => '0700000000', 'date' => today()->addDay()->format('Y-m-d'), 'time' => '10:00', 'status' => 'pending']);
});


it('round trips map URLs for owners and administrators', function () {
    Sanctum::actingAs($this->owner);
    $this->patchJson('/api/v1/owner/salons/'.$this->salon->id, ['name' => 'Mine', 'owner_name' => 'Owner', 'show_price' => true, 'map_url' => 'https://maps.app.goo.gl/test', 'number_of_staff' => 2, 'open_time' => '09:00', 'close_time' => '18:00'])
        ->assertOk()->assertJsonPath('data.map_url', 'https://maps.app.goo.gl/test');
    $this->getJson('/api/v1/owner/salons')->assertOk()->assertJsonPath('data.0.map_url', 'https://maps.app.goo.gl/test');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/salons')->assertOk();
    $this->patchJson('/api/v1/admin/salons/'.$this->salon->id, ['name' => 'Mine', 'owner_name' => 'Owner', 'show_price' => true, 'map_url' => null, 'number_of_staff' => 2, 'open_time' => '09:00', 'close_time' => '18:00'])
        ->assertOk()->assertJsonPath('data.map_url', null);
});

it('scopes closures and rejects appointment conflicts without partial saves', function () {
    Sanctum::actingAs($this->owner);
    $path = '/api/v1/owner/salons/'.$this->salon->id.'/closed-dates';
    $free = today()->addDays(2)->format('Y-m-d');
    $this->patchJson($path, ['dates' => [$free], 'reason' => 'Private'])->assertOk()->assertJsonPath('data.dates', [$free]);
    $this->getJson($path)->assertOk()->assertJsonMissing(['reason' => 'Private']);
    $this->patchJson($path, ['dates' => [$free, today()->addDay()->format('Y-m-d')]])->assertUnprocessable();
    $this->getJson($path)->assertOk()->assertJsonPath('data.dates', [$free]);
    $this->patchJson('/api/v1/owner/salons/'.$this->foreign->id.'/closed-dates', ['dates' => []])->assertNotFound();
    $this->patchJson($path, ['dates' => []])->assertOk()->assertJsonPath('data.dates', []);
    Sanctum::actingAs($this->customer);
    $this->getJson($path)->assertForbidden();
});

it('retains past closures and enforces expired-owner write restrictions', function () {
    $this->salon->closedDates()->create(['date' => today()->subDay()->format('Y-m-d')]);
    Sanctum::actingAs($this->owner);
    $path = '/api/v1/owner/salons/'.$this->salon->id.'/closed-dates';
    $this->patchJson($path, ['dates' => []])->assertOk();
    expect($this->salon->closedDates()->count())->toBe(1);
    $this->subscription->update(['ends_at' => now()->subDay()]);
    $this->getJson($path)->assertOk();
    $this->patchJson($path, ['dates' => []])->assertForbidden();
});
