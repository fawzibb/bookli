<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BusinessController extends Controller
{
    public function index()
    {
        $businesses = Business::with('subscription')
            ->withExists(['users as has_owner' => fn ($query) => $query->where('is_owner', true)])
            ->orderByDesc('id')
            ->get();

        return view('admin.businesses.index', compact('businesses'));
    }

    public function ownerPassword(Business $business)
    {
        $owners = $business->users()->where('is_owner', true)->orderBy('id')->get();

        return view('admin.businesses.owner-password', compact('business', 'owners'));
    }

    public function resetOwnerPassword(Request $request, Business $business, BusinessUser $owner)
    {
        abort_unless((int) $owner->business_id === (int) $business->id && $owner->is_owner, 404);
        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', 'min:8', 'max:72', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('The password may not exceed 72 bytes.');
                }
            }],
        ]);

        $owner->password = Hash::make($data['password']);
        $owner->setRememberToken(Str::random(60));
        $owner->save();

        Log::info('Administrator reset a business owner password', [
            'admin_id' => $request->user('admin')->id,
            'business_id' => $business->id,
            'owner_id' => $owner->id,
        ]);

        return redirect()->route('admin.businesses.owner-password', $business)
            ->with('success', 'Owner password updated.');
    }

    public function menuItems(Business $business)
    {
        abort_unless($business->mode === 'menu', 404);
        $items = $business->menuItems()->with('category')->latest('id')->paginate(20);
        $categories = $business->categories()->orderBy('sort_order')->get();
        $currency = DB::table('pos_catalogs')->where('business_id', $business->id)->value('currency')
            ?? $business->settings?->currency ?? '$';

        return view('admin.businesses.menu-items', compact('business', 'items', 'categories', 'currency'));
    }

    public function toggle(Business $business)
    {
        $business->update([
            'is_active' => !$business->is_active,
        ]);

        return back()->with('success', 'Business status updated.');
    }
    public function reduce(Request $request, Business $business)
{
    $request->validate([
        'days' => 'required|integer|min:1'
    ]);

    $subscription = $business->subscription;

    if ($subscription && $subscription->subscription_ends_at) {
        $subscription->subscription_ends_at =
            \Carbon\Carbon::parse($subscription->subscription_ends_at)
                ->subDays($request->days);

        $subscription->save();
    }

    return back()->with('success', 'Days reduced.');
}
public function destroy(Business $business)
{
    DB::transaction(function () use ($business) {
        // Lock the tenant before removing its dependent records.
        Business::whereKey($business->getKey())->lockForUpdate()->firstOrFail();
        // Used POS codes cannot be deleted while redemption records reference them.
        // Remove this tenant's redemptions before the business cascade reaches codes.
        DB::table('pos_code_redemptions')
            ->where('business_id', $business->getKey())
            ->delete();

        $business->subscription()->delete();
        $business->users()->delete();
        $business->bookings()->delete();
        $business->services()->delete();
        $business->orders()->delete();
        $business->menuItems()->delete();
        $business->categories()->delete();
        $business->delete();
    });

    return back()->with('success', 'Business deleted.');
}

    public function extend(Request $request, Business $business)
    {
        $request->validate([
            'days' => ['required', 'integer', 'min:1'],
        ]);

        $subscription = Subscription::firstOrCreate(
            ['business_id' => $business->id],
            [
                'status' => 'active',
            ]
        );

        $baseDate =
            $subscription->subscription_ends_at &&
            now()->lt($subscription->subscription_ends_at)
                ? $subscription->subscription_ends_at
                : now();

        $newEnd = \Carbon\Carbon::parse($baseDate)->addDays($request->days);

        $subscription->update([
            'subscription_starts_at' => now(),
            'subscription_ends_at' => $newEnd,
            'status' => 'active',
        ]);

        return back()->with('success', 'Subscription extended.');
    }
}
