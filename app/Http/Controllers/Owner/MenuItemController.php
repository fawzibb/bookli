<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\PosDevice;
use App\Models\PosSubscription;
use App\Services\{PosCatalogCreations, PosPriceChanges};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

class MenuItemController extends Controller
{
    public function index(PosPriceChanges $prices, PosCatalogCreations $creations)
    {
        $businessId = Auth::guard('business')->user()->business_id;

        $categories = Category::where('business_id', $businessId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $items = MenuItem::with('category')
            ->where('business_id', $businessId)
            ->orderByDesc('id')
            ->get();

        $catalog = DB::table('pos_catalogs')->where('business_id', $businessId)->first();
        $isOwner = (bool) Auth::guard('business')->user()->is_owner;
        $priceChanges = $isOwner ? $prices->recent($businessId) : [];
        $posOnline = $isOwner && $prices->online($businessId);

        $primaryDeviceName = null;
        if ($catalog && $isOwner) {
            $primaryId = PosSubscription::where('business_id', $businessId)->value('primary_device_id');
            if ($primaryId) {
                $primaryDeviceName = PosDevice::where('business_id', $businessId)->whereKey($primaryId)
                    ->where('role', 'primary')->where('status', 'active')->value('name');
            }
        }
        $posSubscription = PosSubscription::where('business_id', $businessId)->first();
        $hasPosCatalog = Auth::guard('business')->user()->business?->mode === 'menu'
            && ($catalog || $posSubscription?->is_valid);
        $managePosProducts = $isOwner && $hasPosCatalog;
        $creationCurrency = $managePosProducts ? $creations->connectedCurrency($businessId) : null;
        $creationOnline = $creationCurrency !== null && $creationCurrency === ($catalog?->currency ?? 'USD');
        $creationRequests = $managePosProducts ? $creations->recent($businessId) : collect();

        return view('owner.menu_items.index', compact('categories', 'items', 'catalog', 'isOwner', 'posOnline',
            'priceChanges', 'primaryDeviceName', 'hasPosCatalog', 'managePosProducts', 'creationOnline', 'creationRequests'));
    }

    public function priceStatus(PosPriceChanges $prices, PosCatalogCreations $creations)
    {
        $businessId = Auth::guard('business')->user()->business_id;
        $currency = DB::table('pos_catalogs')->where('business_id', $businessId)->value('currency') ?? 'USD';
        return response()->json([
            'online' => $prices->online($businessId),
            'creation_online' => $creations->connectedCurrency($businessId) === $currency,
            'creation_statuses' => $creations->recent($businessId)->mapWithKeys(fn ($creation) => [
                $creation->request_uuid => __('pos_prices.' . (in_array($creation->status, ['queued', 'delivered'], true)
                    ? 'creation_pending' : 'creation_' . $creation->status)),
            ]),
        ])->header('Cache-Control', 'no-store');
    }

    public function createPosProduct(Request $request, PosCatalogCreations $creations)
    {
        $data = $request->validate([
            'request_uuid' => 'required|uuid',
            'name' => 'required|string|max:255',
            'category_id' => 'nullable|integer|min:1',
            'price' => ['required', 'regex:/^\d{1,8}(?:\.\d{1,4})?$/D'],
        ]);
        try {
            $creations->request(Auth::guard('business')->user(), $data);
        } catch (HttpExceptionInterface $error) {
            if ($request->expectsJson() || !in_array($error->getStatusCode(), [409, 422], true)) throw $error;
            return back()->withErrors(['new_product' => $error->getMessage()])->withInput();
        }
        if ($request->expectsJson()) return response()->json(['status' => 'accepted'], 202);
        return back();
    }

    public function requestPrice(Request $request, MenuItem $menuItem, PosPriceChanges $prices)
    {
        $owner = Auth::guard('business')->user();
        abort_unless($menuItem->business_id == $owner->business_id, 404);
        $rules = ['required', 'regex:/^\d{1,8}(?:\.\d{1,4})?$/D'];
        $data = $request->validate(['expected_price' => $rules, 'price' => $rules]);

        try {
            $prices->request($owner, $menuItem, $data['expected_price'], $data['price']);
        } catch (HttpExceptionInterface $error) {
            if ($request->expectsJson() || $error->getStatusCode() !== 409) throw $error;
            return back()->withErrors(['price' => $error->getMessage()]);
        }

        if ($request->expectsJson()) return response()->json(['status' => 'accepted'], 202);
        return back();
    }

    public function store(Request $request)
    {
        $businessId = Auth::guard('business')->user()->business_id;
        $subscription = PosSubscription::where('business_id', $businessId)->first();
        abort_if(\DB::table('pos_catalogs')->where('business_id',$businessId)->exists() || $subscription?->is_valid,
            403, __('pos_prices.create_pos_product'));

        $request->validate([
            'category_id' => ['required', \Illuminate\Validation\Rule::exists('categories','id')->where('business_id',$businessId)],
            'name' => ['required', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $imagePath = null;

        if ($request->hasFile('image')) {
            $imagePath = $this->uploadMenuItemImage($request->file('image'), $businessId);
        }

        MenuItem::create([
            'business_id' => $businessId,
            'category_id' => $request->category_id,
            'name' => $request->name,
            'price' => $request->price,
            'description' => $request->description,
            'image' => $imagePath,
            'is_available' => true,
        ]);

        return back()->with('success', 'Menu item created successfully.');
    }

    public function update(Request $request, MenuItem $menuItem)
    {
        $businessId = Auth::guard('business')->user()->business_id;

        return $this->updateForBusiness($request, $menuItem, $businessId);
    }

    public function updateAsAdmin(Request $request, Business $business, MenuItem $menuItem)
    {
        abort_unless($business->mode === 'menu' && (int) $menuItem->business_id === (int) $business->id, 404);

        return $this->updateForBusiness($request, $menuItem, $business->id);
    }

    private function updateForBusiness(Request $request, MenuItem $menuItem, int $businessId)
    {
        abort_if((int) $menuItem->business_id !== $businessId, 403);
        abort_if($menuItem->pos_unit_uuid,403,'Manage this product and its publication from the POS.');

        $request->validate([
            'category_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('categories','id')->where('business_id',$businessId)],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $data = [
            'category_id' => $request->category_id,
            'name' => $request->name,
            'price' => $request->price,
            'description' => $request->description,
            'is_available' => $request->has('is_available'),
        ];

        $previousImage = $menuItem->image;
        if ($request->hasFile('image')) {
            $data['image'] = $this->uploadMenuItemImage($request->file('image'), $businessId);
        }

        $menuItem->update($data);
        if (isset($data['image']) && $previousImage) {
            Storage::disk('s3')->delete($previousImage);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('messages.item_saved'),
                'image_url' => isset($data['image']) ? Storage::disk('s3')->url($data['image']) : null,
            ]);
        }

        return back()->with('success', __('messages.item_saved'));
    }

    public function destroy(MenuItem $menuItem)
    {
        abort_unless($menuItem->business_id==Auth::guard('business')->user()->business_id,403);
        abort_if($menuItem->pos_unit_uuid,403,'Manage this product from the POS.');
        if (\App\Models\OrderItem::where('menu_item_id',$menuItem->id)->exists()) $menuItem->update(['is_available'=>false]);
        else $menuItem->delete();
        return back()->with('success','Menu item removed from the menu. Order history is retained.');
    }

   private function uploadMenuItemImage($file, int $businessId): string
{
    $sourcePath = $file->getRealPath();
    $mime = $file->getMimeType();

    if ($mime === 'image/jpeg') {
        $sourceImage = imagecreatefromjpeg($sourcePath);
    } elseif ($mime === 'image/png') {
        $sourceImage = imagecreatefrompng($sourcePath);
        imagepalettetotruecolor($sourceImage);
        imagealphablending($sourceImage, true);
        imagesavealpha($sourceImage, true);
    } elseif ($mime === 'image/webp') {
        $sourceImage = imagecreatefromwebp($sourcePath);
    } else {
        throw new \Exception('Unsupported image type.');
    }

    $width = imagesx($sourceImage);
    $height = imagesy($sourceImage);

    $newWidth = min(900, $width);
    $newHeight = intval(($height / $width) * $newWidth);

    $resizedImage = imagecreatetruecolor($newWidth, $newHeight);

    imagecopyresampled(
        $resizedImage,
        $sourceImage,
        0,
        0,
        0,
        0,
        $newWidth,
        $newHeight,
        $width,
        $height
    );

    $tempPath = tempnam(sys_get_temp_dir(), 'bookli_') . '.webp';

    imagewebp($resizedImage, $tempPath, 80);

    imagedestroy($sourceImage);
    imagedestroy($resizedImage);

    $path = 'businesses/' . $businessId . '/menu-items/' . Str::uuid() . '.webp';

    Storage::disk('s3')->put($path, file_get_contents($tempPath));

    unlink($tempPath);

    return $path;
}
}
