<?php

namespace App\Http\Controllers;

use App\Models\BlockedTime;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Service;
use App\Models\WeeklySchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Events\NewOrderCreated;
use App\Events\NewBookingCreated;
use App\Notifications\NewBookingNotification;
use App\Notifications\NewOrderNotification;

class PublicBusinessController extends Controller
{
    public function show(string $slug)
    {
        $business = Business::where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $settings = BusinessSetting::firstOrCreate(
            ['business_id' => $business->id],
            [
                'booking_enabled' => $business->mode === 'booking',
                'ordering_enabled' => $business->mode === 'menu',
                'public_theme' => 'default',
            ]
        );

        if ($business->mode === 'booking') {
            $serviceGroups = \App\Models\ServiceGroup::with(['services' => function ($query) use ($business) {
        $query->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('name');
            }])
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $services = Service::where('business_id', $business->id)
            ->where('is_active', true)
            ->get();

            return view('public.booking.index', compact(
                'business',
                'services',
                'serviceGroups',
                'settings'
            ));
        }

        if ($business->mode === 'menu') {
            $posCatalog=\DB::table('pos_catalogs')->where('business_id',$business->id)->exists();
            $categories = \App\Models\Category::with(['menuItems' => function ($query) use ($business,$posCatalog) {
                $query->where('business_id', $business->id)
                    ->where('is_available', true);
                if($posCatalog)$query->where('pos_published',true)->whereNotNull('pos_unit_uuid');
            }])
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get();

            $isOpenNow = $this->isBusinessOpenNow($business) && $settings->ordering_enabled && app(\App\Services\PosOrderSync::class)->websiteActive($business);

            return view('public.menu.index', compact(
                'business',
                'categories',
                'isOpenNow',
                'settings'
            ));
        }

        abort(404);
    }

    private function isBusinessOpenNow(Business $business): bool
    {
        $timezone = 'Asia/Beirut';
        $now = now($timezone);

        $todaySchedule = WeeklySchedule::where('business_id', $business->id)
            ->where('day_of_week', $now->dayOfWeek)
            ->first();

        $yesterday = $now->copy()->subDay();

        $yesterdaySchedule = WeeklySchedule::where('business_id', $business->id)
            ->where('day_of_week', $yesterday->dayOfWeek)
            ->first();

        $periods = [];

        if ($todaySchedule && !$todaySchedule->is_off && $todaySchedule->open_time && $todaySchedule->close_time) {
            $open = Carbon::parse($now->toDateString() . ' ' . $todaySchedule->open_time, $timezone);
            $close = Carbon::parse($now->toDateString() . ' ' . $todaySchedule->close_time, $timezone);

            if ($close->lte($open)) {
                $close->addDay();
            }

            $periods[] = [$open, $close, $now->dayOfWeek, $now->toDateString()];
        }

        if ($yesterdaySchedule && !$yesterdaySchedule->is_off && $yesterdaySchedule->open_time && $yesterdaySchedule->close_time) {
            $open = Carbon::parse($yesterday->toDateString() . ' ' . $yesterdaySchedule->open_time, $timezone);
            $close = Carbon::parse($yesterday->toDateString() . ' ' . $yesterdaySchedule->close_time, $timezone);

            if ($close->lte($open)) {
                $close->addDay();
                $periods[] = [$open, $close, $yesterday->dayOfWeek, $yesterday->toDateString()];
            }
        }

        foreach ($periods as [$open, $close, $dayOfWeek, $date]) {
            if (!$now->between($open, $close)) {
                continue;
            }

            $blockedTimes = BlockedTime::where('business_id', $business->id)
                ->where(function ($query) use ($dayOfWeek, $now, $date) {
                    $query->where(function ($q) use ($dayOfWeek) {
                        $q->where('is_recurring', true)
                            ->where('day_of_week', $dayOfWeek);
                    })->orWhere(function ($q) use ($now, $date) {
                        $q->where('is_recurring', false)
                            ->whereIn('blocked_date', [$date, $now->toDateString()]);
                    });
                })
                ->get();

            foreach ($blockedTimes as $blocked) {
                if ($blocked->full_day) {
                    return false;
                }

                if (!$blocked->start_time || !$blocked->end_time) {
                    continue;
                }

                $blockedStart = Carbon::parse($date . ' ' . $blocked->start_time, $timezone);
                $blockedEnd = Carbon::parse($date . ' ' . $blocked->end_time, $timezone);

                if ($blockedEnd->lte($blockedStart)) {
                    $blockedEnd->addDay();
                }

                if ($now->between($blockedStart, $blockedEnd)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    public function availableSlots(Request $request, string $slug)
{
    $business = Business::where('slug', $slug)->where('is_active', true)->firstOrFail();

    $request->validate([
        'service_id' => ['required', 'exists:services,id'],
        'date' => ['required', 'date'],
    ]);

    $service = Service::where('business_id', $business->id)
        ->findOrFail($request->service_id);

    $slots = $this->getAvailableSlots(
        $business,
        $service,
        $request->date
    );

    return response()->json($slots);
}

   public function storeBooking(Request $request, string $slug)
{
    $business = Business::where('slug', $slug)->where('is_active', true)->firstOrFail();
    abort_unless($business->mode === 'booking', 404);

    $settings = BusinessSetting::firstOrCreate(
        ['business_id' => $business->id],
        ['booking_enabled' => true, 'ordering_enabled' => false]
    );
    if (!$settings->booking_enabled || !app(\App\Services\PosOrderSync::class)->websiteActive($business)) {
        return back()->withErrors(['start_time' => 'Online booking is currently unavailable.']);
    }

    $request->validate([
        'service_id' => ['required', 'integer'],
        'name' => ['required', 'string', 'max:150'],
        'phone' => ['required', 'string', 'max:50'],
        'booking_date' => ['required', 'date_format:Y-m-d'],
        'start_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
    ]);

    $service = Service::where('business_id', $business->id)
        ->where('is_active', true)
        ->findOrFail($request->service_id);

    $timezone = 'Asia/Beirut';

    $start = Carbon::parse($request->booking_date . ' ' . $request->start_time, $timezone);

    $effectiveDuration = (int) ceil($service->duration / 15) * 15;
    $end = $start->copy()->addMinutes($effectiveDuration);

    $slots = $this->getAvailableSlots(
        $business,
        $service,
        $request->booking_date
    );

    if (!in_array($start->format('H:i'), $slots)) {
        return back()->withErrors([
            'start_time' => 'Selected time is no longer available.',
        ]);
    }

    $groupId = $service->service_group_id;
    $capacity = max(1, (int) optional($service->serviceGroup)->capacity_per_slot);

    // Lock the business row so two customers cannot take the last place in the same slot at once.
    $booking = DB::transaction(function () use ($request, $business, $service, $groupId, $capacity, $start, $end) {
        Business::whereKey($business->id)->lockForUpdate()->firstOrFail();

        $overlapCount = Booking::where('business_id', $business->id)
            ->whereDate('booking_date', $request->booking_date)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereHas('service', function ($q) use ($groupId) {
                $q->where('service_group_id', $groupId);
            })
            ->where(function ($query) use ($start, $end) {
                $query->where('start_time', '<', $end->format('H:i:s'))
                    ->where('end_time', '>', $start->format('H:i:s'));
            })
            ->count();

        if ($overlapCount >= $capacity) {
            return null;
        }

        $customer = Customer::firstOrCreate(
            [
                'business_id' => $business->id,
                'phone' => $request->phone,
            ],
            [
                'name' => $request->name,
            ]
        );

        return Booking::create([
            'business_id' => $business->id,
            'customer_id' => $customer->id,
            'customer_name' => $request->name,
            'customer_phone' => $request->phone,
            'service_id' => $service->id,
            'booking_date' => $request->booking_date,
            'start_time' => $start->format('H:i:s'),
            'end_time' => $end->format('H:i:s'),
            'status' => 'pending',
        ]);
    });

    if (!$booking) {
        return back()->withErrors([
            'start_time' => 'This time slot is fully booked.',
        ]);
    }

    // Notifications are best-effort after the booking has been saved.
    try {
        event(new NewBookingCreated($booking));
        $business->users->each(fn ($user) => $user->notify(new NewBookingNotification($booking)));
    } catch (\Throwable $error) {
        report($error);
    }

    return back()->with('success', 'Booking created successfully.');

}

public function storeOrder(Request $request, string $slug)
{
    $business = Business::where('slug',$slug)->where('is_active',true)->firstOrFail();
    abort_unless($business->mode==='menu',404);
    $settings = BusinessSetting::firstOrCreate(['business_id'=>$business->id],['ordering_enabled'=>true,'booking_enabled'=>false]);
    if (!$this->isBusinessOpenNow($business)) return back()->withErrors(['order'=>'We are currently closed.']);
    $request->validate(['items'=>'required|string|max:100000']);
    $input = $request->only(['name','phone','notes','request_id','delivery_address']);
    $input['order_type'] = $request->input('order_type','inside');
    $input['items'] = json_decode($request->items,true);
    $order = app(\App\Services\PosOrderSync::class)->place($business,$settings,$input);
    // Notifications are best-effort after the complete order transaction has committed.
    if ($order->wasRecentlyCreated) {
        try { event(new NewOrderCreated($order)); $business->users->each(fn($user)=>$user->notify(new NewOrderNotification($order))); }
        catch (\Throwable $error) { report($error); }
    }
    return back()->with('success','Order received and waiting for confirmation from the store.');
}

    private function getAvailableSlots($business, Service $service, string $date): array
{
    $timezone = 'Asia/Beirut';

    $selectedDate = Carbon::parse($date, $timezone);
    $dayOfWeek = $selectedDate->dayOfWeek;

    $schedule = WeeklySchedule::where('business_id', $business->id)
        ->where('day_of_week', $dayOfWeek)
        ->first();

    if (!$schedule || $schedule->is_off || !$schedule->open_time || !$schedule->close_time) {
        return [];
    }

    $interval = 30;

    $duration = $service->duration;
    $effectiveDuration = (int) ceil($duration / 15) * 15;

    $dayStart = Carbon::parse($date . ' ' . $schedule->open_time, $timezone);
    $dayEnd = Carbon::parse($date . ' ' . $schedule->close_time, $timezone);

    if ($dayEnd->lte($dayStart)) {
        $dayEnd->addDay();
    }

    $blockedTimes = BlockedTime::where('business_id', $business->id)
        ->where(function ($query) use ($date, $dayOfWeek) {
            $query->where(function ($q) use ($date) {
                $q->where('is_recurring', false)
                    ->where('blocked_date', $date);
            })->orWhere(function ($q) use ($dayOfWeek) {
                $q->where('is_recurring', true)
                    ->where('day_of_week', $dayOfWeek);
            });
        })
        ->get();

    $groupId = $service->service_group_id;

    $bookings = Booking::with('service')
        ->where('business_id', $business->id)
        ->whereDate('booking_date', $date)
        ->whereIn('status', ['pending', 'confirmed'])
        ->whereHas('service', function ($q) use ($groupId) {
            $q->where('service_group_id', $groupId);
        })
        ->get();

    $capacity = max(1, (int) optional($service->serviceGroup)->capacity_per_slot);
    $now = now($timezone)->addMinutes(15);

    $candidates = [];

    for ($cursor = $dayStart->copy(); $cursor->lt($dayEnd); $cursor->addMinutes($interval)) {
        $candidates[] = $cursor->copy();
    }

    foreach ($bookings as $booking) {
        $bookingEnd = Carbon::parse($date . ' ' . $booking->end_time, $timezone);

        if ($bookingEnd->betweenIncluded($dayStart, $dayEnd)) {
            $candidates[] = $bookingEnd->copy();
        }
    }

    $slots = [];

    foreach ($candidates as $slotStart) {
        $slotEnd = $slotStart->copy()->addMinutes($effectiveDuration);

        if ($slotEnd->gt($dayEnd)) {
            continue;
        }

        if ($slotStart->lte($now)) {
            continue;
        }

        $blocked = false;

        foreach ($blockedTimes as $item) {
            if ($item->full_day) {
                $blocked = true;
                break;
            }

            if (!$item->start_time || !$item->end_time) {
                continue;
            }

            $blockedStart = Carbon::parse($date . ' ' . $item->start_time, $timezone);
            $blockedEnd = Carbon::parse($date . ' ' . $item->end_time, $timezone);

            if ($blockedEnd->lte($blockedStart)) {
                $blockedEnd->addDay();
            }

            if ($slotStart < $blockedEnd && $slotEnd > $blockedStart) {
                $blocked = true;
                break;
            }
        }

        if ($blocked) {
            continue;
        }

        $overlapCount = 0;

        foreach ($bookings as $booking) {
            $bookingStart = Carbon::parse($date . ' ' . $booking->start_time, $timezone);
            $bookingEnd = Carbon::parse($date . ' ' . $booking->end_time, $timezone);

            if ($bookingEnd->lte($bookingStart)) {
                $bookingEnd->addDay();
            }

            if ($slotStart < $bookingEnd && $slotEnd > $bookingStart) {
                $overlapCount++;
            }
        }

        if ($overlapCount < $capacity) {
            $slots[] = $slotStart->format('H:i');
        }
    }

    $slots = array_values(array_unique($slots));
    sort($slots);

    return $slots;
}
}
