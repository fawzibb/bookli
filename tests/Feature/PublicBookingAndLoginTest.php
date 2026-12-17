<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Service;
use App\Models\ServiceGroup;
use App\Models\WeeklySchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicBookingAndLoginTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $service;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->travelTo(Carbon::parse('2026-12-14 08:00', 'Asia/Beirut'));
        $this->date = Carbon::parse('2026-12-15', 'Asia/Beirut')->format('Y-m-d');

        $id = (string) Str::uuid();
        $this->business = Business::create(['name' => 'Salon', 'slug' => 'salon-'.$id, 'business_type' => 'salon', 'mode' => 'booking', 'phone' => $id, 'is_active' => true]);
        DB::table('subscriptions')->insert(['business_id' => $this->business->id, 'status' => 'active', 'subscription_ends_at' => now()->addMonth()]);
        $group = ServiceGroup::create(['business_id' => $this->business->id, 'name' => 'Chairs', 'capacity_per_slot' => 1, 'is_active' => true]);
        $this->service = Service::create(['business_id' => $this->business->id, 'service_group_id' => $group->id, 'name' => 'Cut', 'price' => 10, 'duration' => 30, 'is_active' => true]);
        WeeklySchedule::create(['business_id' => $this->business->id, 'day_of_week' => Carbon::parse($this->date)->dayOfWeek, 'open_time' => '09:00', 'close_time' => '17:00', 'is_off' => false]);
    }

    private function book(array $overrides = [])
    {
        return $this->post('/b/'.$this->business->slug.'/book', array_merge([
            'service_id' => $this->service->id, 'name' => 'Sara', 'phone' => '70123456',
            'booking_date' => $this->date, 'start_time' => '10:00',
        ], $overrides));
    }

    public function test_booking_is_saved_once_and_a_full_slot_is_refused(): void
    {
        $this->book()->assertSessionHasNoErrors();
        $this->book(['phone' => '70999999'])->assertSessionHasErrors('start_time');
        $this->assertSame(1, Booking::count());
    }

    public function test_inactive_business_cannot_receive_bookings(): void
    {
        $this->business->update(['is_active' => false]);
        $this->book()->assertNotFound();
        $this->assertSame(0, Booking::count());
    }

    public function test_expired_subscription_cannot_receive_bookings(): void
    {
        DB::table('subscriptions')->where('business_id', $this->business->id)->update(['status' => 'expired', 'subscription_ends_at' => now()->subDay()]);
        $this->book()->assertSessionHasErrors('start_time');
        $this->assertSame(0, Booking::count());
    }

    public function test_owner_login_is_locked_after_five_failed_attempts(): void
    {
        RateLimiter::clear('business-login:70111222|127.0.0.1');
        BusinessUser::create(['business_id' => $this->business->id, 'first_name' => 'O', 'last_name' => 'W', 'phone' => '70111222', 'password' => Hash::make('right-password'), 'is_owner' => true, 'is_active' => true]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['phone' => '70111222', 'password' => 'wrong'])->assertSessionHasErrors('phone');
        }
        $this->post('/login', ['phone' => '70111222', 'password' => 'right-password'])->assertSessionHasErrors('phone');
        $this->assertGuest('business');
    }
}
