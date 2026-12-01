<?php

namespace App\Services;

use App\Models\{Business, BusinessUser, Category, MenuItem, PosDevice, PosSubscription};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosCatalogCreations
{
    private const FRESH_SECONDS = 45;

    public function connectedCurrency(int $businessId): ?string
    {
        $subscription = PosSubscription::where('business_id', $businessId)->first();
        if (!$subscription?->is_valid || !$subscription->primary_device_id) return null;

        return DB::table('pos_catalog_device_contacts as contact')
            ->join('pos_devices as device', 'device.id', '=', 'contact.pos_device_id')
            ->where('contact.business_id', $businessId)
            ->where('contact.pos_device_id', $subscription->primary_device_id)
            ->where('device.business_id', $businessId)
            ->where('device.status', 'active')
            ->where('device.role', 'primary')
            ->whereNotNull('device.token_hash')
            ->where('contact.last_contact_at', '>', now()->subSeconds(self::FRESH_SECONDS))
            ->value('contact.currency');
    }

    private function expire(int $businessId): void
    {
        DB::table('pos_catalog_creations')->where('business_id', $businessId)->where('status', 'queued')
            ->where('created_at', '<=', now()->subSeconds(self::FRESH_SECONDS))
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    public function recent(int $businessId): Collection
    {
        $this->expire($businessId);
        return DB::table('pos_catalog_creations')->where('business_id', $businessId)
            ->orderByDesc('id')->limit(10)->get();
    }

    public function request(BusinessUser $owner, array $input): void
    {
        DB::transaction(function () use ($owner, $input) {
            $business = Business::whereKey($owner->business_id)->lockForUpdate()->firstOrFail();
            abort_unless($owner->is_owner && $owner->is_active && $business->is_active && $business->mode === 'menu', 403);

            $name = trim($input['name']);
            $category = isset($input['category_id'])
                ? Category::where('business_id', $business->id)->where('is_active', true)
                    ->whereKey($input['category_id'])->firstOrFail()->name
                : 'Other';
            $price = PosOrderSync::money($input['price']);
            abort_if($name === '' || $price > PosOrderSync::money('99999999'), 422, __('pos_prices.invalid_product'));

            $this->expire($business->id);
            $prior = DB::table('pos_catalog_creations')->where('business_id', $business->id)
                ->where('request_uuid', $input['request_uuid'])->first();
            if ($prior) {
                abort_unless($prior->name === $name && $prior->category === $category &&
                    PosOrderSync::money($prior->price) === $price, 409, __('pos_prices.duplicate_request'));
                return;
            }
            $currency = $this->connectedCurrency($business->id);
            abort_unless($currency, 409, __('pos_prices.creation_offline'));

            $catalogCurrency = DB::table('pos_catalogs')->where('business_id', $business->id)->value('currency') ?? 'USD';
            abort_unless($currency === $catalogCurrency, 409, __('pos_prices.creation_currency'));

            DB::table('pos_catalog_creations')->insert([
                'business_id' => $business->id,
                'business_user_id' => $owner->id,
                'request_uuid' => $input['request_uuid'],
                'product_uuid' => (string) Str::uuid(),
                'unit_uuid' => (string) Str::uuid(),
                'name' => $name,
                'category' => $category,
                'currency' => $currency,
                'price' => PosOrderSync::amount($price),
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    // The sync controller calls this under the verified primary device and business lock.
    public function poll(Business $business, PosDevice $device, string $currency): array
    {
        if ($business->mode !== 'menu') return ['creation' => null];

        DB::table('pos_catalog_device_contacts')->updateOrInsert(['business_id' => $business->id], [
            'pos_device_id' => $device->id,
            'currency' => $currency,
            'last_contact_at' => now(),
        ]);

        $this->expire($business->id);
        $request = DB::table('pos_catalog_creations')->where('business_id', $business->id)
            ->whereIn('status', ['delivered', 'queued'])->orderBy('id')->first();
        if (!$request) return ['creation' => null];

        if ($request->status === 'queued')
            DB::table('pos_catalog_creations')->where('id', $request->id)->update(['status' => 'delivered', 'updated_at' => now()]);

        return ['creation' => [
            'request_uuid' => $request->request_uuid,
            'product_uuid' => $request->product_uuid,
            'unit_uuid' => $request->unit_uuid,
            'name' => $request->name,
            'category' => $request->category,
            'currency' => $request->currency,
            'price' => $request->price,
        ]];
    }

    public function acknowledge(Business $business, string $uuid, string $outcome): array
    {
        $request = DB::table('pos_catalog_creations')->where('business_id', $business->id)
            ->where('request_uuid', $uuid)->first();
        abort_unless($request, 404);
        if (in_array($request->status, ['applied', 'conflict'], true)) return ['status' => $request->status];
        abort_unless($request->status === 'delivered', 409);

        $status = 'conflict';
        if ($outcome === 'applied') {
            $existing = MenuItem::where('business_id', $business->id)->where('pos_unit_uuid', $request->unit_uuid)->first();
            if (!$existing) {
                $category = Category::firstOrCreate(['business_id' => $business->id, 'name' => $request->category],
                    ['is_active' => true, 'sort_order' => 0]);
                $existing = new MenuItem(['business_id' => $business->id]);
                $existing->forceFill([
                    'category_id' => $category->id,
                    'name' => $request->name,
                    'price' => $request->price,
                    'pos_retail_price' => $request->price,
                    'pos_unit_uuid' => $request->unit_uuid,
                    'pos_product_uuid' => $request->product_uuid,
                    'pos_unit_name' => 'Piece',
                    'pos_contains_qty' => 1,
                    'pos_available_base' => 0,
                    'pos_published' => true,
                    'is_available' => false,
                ])->save();
            }
            if ($existing->pos_product_uuid === $request->product_uuid) $status = 'applied';
        }

        DB::table('pos_catalog_creations')->where('id', $request->id)->update(['status' => $status, 'updated_at' => now()]);
        return ['status' => $status];
    }
}
