<?php

namespace App\Services;

use App\Models\{Business, BusinessUser, MenuItem, PosDevice, PosSubscription};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosPriceChanges
{
    private const ONLINE_SECONDS = 45;

    public function online(int $businessId): bool
    {
        $subscription = PosSubscription::where('business_id', $businessId)->first();
        if (!$subscription?->is_valid || !$subscription->primary_device_id) return false;

        return DB::table('pos_price_devices as contact')
            ->join('pos_devices as device', 'device.id', '=', 'contact.pos_device_id')
            ->where('contact.business_id', $businessId)
            ->where('contact.pos_device_id', $subscription->primary_device_id)
            ->where('device.business_id', $businessId)
            ->where('device.status', 'active')
            ->where('device.role', 'primary')
            ->whereNotNull('device.token_hash')
            ->where('contact.last_contact_at', '>', now()->subSeconds(self::ONLINE_SECONDS))
            ->exists();
    }

    public function recent(int $businessId): array
    {
        $this->expireUnclaimed($businessId);

        $latestIds = DB::table('pos_price_changes')->where('business_id', $businessId)
            ->selectRaw('MAX(id)')->groupBy('menu_item_id');
        return DB::table('pos_price_changes')->whereIn('id', $latestIds)->get()->keyBy('menu_item_id')->all();
    }

    private function expireUnclaimed(int $businessId): void
    {
        DB::table('pos_price_changes')->where('business_id', $businessId)->where('status', 'queued')
            ->where('created_at', '<=', now()->subSeconds(self::ONLINE_SECONDS))
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    public function request(BusinessUser $owner, MenuItem $item, string $expectedPrice, string $newPrice): void
    {
        DB::transaction(function () use ($owner, $item, $expectedPrice, $newPrice) {
            $business = Business::whereKey($owner->business_id)->lockForUpdate()->firstOrFail();
            abort_unless($owner->is_owner && $owner->is_active && $business->is_active, 403);

            $item = MenuItem::where('business_id', $business->id)->whereKey($item->id)->firstOrFail();
            abort_unless($item->pos_published && $item->pos_unit_uuid, 409, __('pos_prices.unavailable'));
            abort_unless($this->online($business->id), 409, __('pos_prices.offline'));

            $expected = PosOrderSync::money($expectedPrice);
            $new = PosOrderSync::money($newPrice);
            abort_if($new > PosOrderSync::money("99999999"), 409, __("pos_prices.price_limit"));
            abort_unless($expected === PosOrderSync::money($item->pos_retail_price), 409, __('pos_prices.stale'));

            $this->expireUnclaimed($business->id);
            $changes = DB::table('pos_price_changes')->where('business_id', $business->id)
                ->where('menu_item_id', $item->id);
            abort_if($changes->whereIn('status', ['queued', 'delivered'])->exists(), 409, __('pos_prices.pending'));
            if ($expected === $new) return;

            $currency = DB::table('pos_catalogs')->where('business_id', $business->id)->value('currency') ?? 'USD';
            DB::table('pos_price_changes')->insert([
                'business_id' => $business->id,
                'menu_item_id' => $item->id,
                'business_user_id' => $owner->id,
                'command_uuid' => (string) Str::uuid(),
                'unit_uuid' => $item->pos_unit_uuid,
                'currency' => $currency,
                'expected_price' => PosOrderSync::amount($expected),
                'new_price' => PosOrderSync::amount($new),
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    // The caller uses the same business lock and device validation as catalog publication.
    public function poll(Business $business, PosDevice $device): array
    {
        DB::table('pos_price_devices')->updateOrInsert(['business_id' => $business->id], [
            'pos_device_id' => $device->id,
            'last_contact_at' => now(),
        ]);
        $this->expireUnclaimed($business->id);
        $command = DB::table('pos_price_changes')->where('business_id', $business->id)
            ->whereIn('status', ['delivered', 'queued'])->orderBy('id')->first();
        if (!$command) return ['change' => null];

        if ($command->status === 'queued') {
            DB::table('pos_price_changes')->where('id', $command->id)
                ->update(['status' => 'delivered', 'updated_at' => now()]);
        }

        return ['change' => [
            'command_uuid' => $command->command_uuid,
            'unit_uuid' => $command->unit_uuid,
            'currency' => $command->currency,
            'expected_price' => $command->expected_price,
            'new_price' => $command->new_price,
        ]];
    }

    public function acknowledge(Business $business, string $uuid, string $outcome): array
    {
        $command = DB::table('pos_price_changes')->where('business_id', $business->id)
            ->where('command_uuid', $uuid)->first();
        abort_unless($command, 404);
        if (in_array($command->status, ['applied', 'conflict'], true))
            return ['status' => $command->status];
        abort_unless($command->status === 'delivered', 409);

        $status = 'conflict';
        if ($outcome === 'applied') {
            $item = MenuItem::where('business_id', $business->id)->whereKey($command->menu_item_id)
                ->where('pos_unit_uuid', $command->unit_uuid)->where('pos_published', true)->first();
            $currency = DB::table('pos_catalogs')->where('business_id', $business->id)->value('currency') ?? 'USD';
            if ($item && $currency === $command->currency) {
                $price = PosOrderSync::money($item->pos_retail_price);
                $expected = PosOrderSync::money($command->expected_price);
                $new = PosOrderSync::money($command->new_price);
                if (in_array($price, [$expected, $new], true)) {
                    $item->forceFill(['price' => $command->new_price, 'pos_retail_price' => $command->new_price])->save();
                    $status = 'applied';
                }
            }
        }

        DB::table('pos_price_changes')->where('id', $command->id)
            ->update(['status' => $status, 'updated_at' => now()]);
        return ['status' => $status];
    }
}
