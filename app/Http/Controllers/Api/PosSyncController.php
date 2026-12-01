<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\{PosCatalogSync, PosOrderSync, PosPriceChanges, PosCatalogCreations};
use Illuminate\Http\Request;
class PosSyncController extends Controller
{
    private function run(Request $request, PosCatalogSync $sync, callable $action) { return response()->json($sync->run($request->attributes->get('pos_device'),$request->attributes->get('pos_token_hash'),$action)); }
    public function pollCatalogCreations(Request $request, PosCatalogSync $sync, PosCatalogCreations $creations)
    {
        $data = $request->validate(['currency' => 'required|string|max:16']);
        return $this->run($request, $sync, fn($business) =>
            $creations->poll($business, $request->attributes->get('pos_device'), $data['currency']));
    }

    public function confirmCatalogCreation(Request $request, PosCatalogSync $sync, PosCatalogCreations $creations)
    {
        $data = $request->validate(['request_uuid' => 'required|uuid', 'outcome' => 'required|in:applied,conflict']);
        return $this->run($request, $sync, fn($business) =>
            $creations->acknowledge($business, $data['request_uuid'], $data['outcome']));
    }

    public function websiteCatalog(Request $request, PosCatalogSync $sync)
    {
        return $this->run($request, $sync, fn($business) => $sync->websiteCatalog($business));
    }

    public function catalog(Request $request, PosCatalogSync $sync)
    {
        $data=$request->validate(['version'=>'required|integer|min:1','currency'=>'required|string|max:16','decimals'=>'required|integer|min:0|max:4',
            'units'=>'present|array|max:10000','units.*.unit_uuid'=>'required|uuid','units.*.product_uuid'=>'required|uuid',
            'units.*.name'=>'required|string|max:255','units.*.unit_name'=>'required|string|max:100','units.*.category'=>'present|nullable|string|max:255',
            'units.*.website_item_id'=>'nullable|integer|min:1','units.*.description'=>'nullable|string|max:2000','units.*.price'=>'required|numeric|min:0|max:99999999',
            'units.*.contains_qty'=>'required|numeric|gt:0|max:999999999','units.*.available_base'=>'required|numeric|min:0|max:999999999']);
        return $this->run($request,$sync,fn($business)=>$sync->publish($business,$data));
    }
    public function pollPrices(Request $request, PosCatalogSync $sync, PosPriceChanges $prices)
    {
        return $this->run($request, $sync, fn($business) => $prices->poll($business, $request->attributes->get('pos_device')));
    }

    public function confirmPrice(Request $request, PosCatalogSync $sync, PosPriceChanges $prices)
    {
        $data = $request->validate(['command_uuid' => 'required|uuid', 'outcome' => 'required|in:applied,conflict']);
        return $this->run($request, $sync, fn($business) => $prices->acknowledge($business, $data['command_uuid'], $data['outcome']));
    }

    public function feed(Request $request, PosCatalogSync $sync, PosOrderSync $orders)
    {
        $data=$request->validate(['cursor'=>'nullable|integer|min:0']);
        return $this->run($request,$sync,fn($business)=>$sync->feed($business,(int)($data['cursor'] ?? 0),$orders));
    }
    public function command(Request $request, PosCatalogSync $sync, PosOrderSync $orders)
    {
        $data=$request->validate(['command_uuid'=>'required|uuid','order_uuid'=>'required|uuid','expected_revision'=>'required|integer|min:1',
            'pos_total'=>'required_if:action,complete_pos|nullable|numeric|min:0|max:99999999','pos_currency'=>'required_if:action,complete_pos|nullable|string|max:16',
            'action'=>'required|in:accept,reject,preparing,ready,deliver,deliver_correct,collect,collect_correct,refund,partial_refund,complete_pos,cancel_pos']);
        return $this->run($request,$sync,fn($business)=>$sync->command($business,$data,$orders));
    }
    public function image(Request $request, PosCatalogSync $sync)
    {
        $data=$request->validate(['unit_uuid'=>'required|uuid','image'=>'required_without:remove|nullable|string|max:2800000','remove'=>'sometimes|accepted']);
        return $this->run($request,$sync,fn($business)=>$sync->image($business,$data));
    }
}
