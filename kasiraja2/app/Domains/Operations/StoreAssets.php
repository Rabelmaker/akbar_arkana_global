<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreAssets
{
    public function index(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'assets.view');

        return DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->whereNull('archived_at')->when($r->query('q'), fn ($q, $s) => $q->where('name', 'like', '%'.mb_substr($s, 0, 100).'%'))->orderBy('name')->paginate(20);
    }

    public function save(Request $r, int $merchant, ?int $asset = null)
    {
        app(CashAccess::class)->merchant($r, $merchant, $asset ? 'assets.update' : 'assets.create');
        $d = $r->validate(['name' => 'required|string|max:150', 'asset_category' => 'prohibited', 'asset_location' => 'prohibited', 'good' => ($asset ? 'prohibited' : 'required|integer|between:0,999999'), 'asset_damaged' => 'prohibited', 'asset_missing' => 'prohibited', 'cost_price' => 'nullable|decimal:0,2|between:0,9999999999.99', 'reason' => ($asset ? 'required|string|max:500' : 'nullable|string|max:500')]);

        return DB::transaction(function () use ($r, $merchant, $asset, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $before = $asset ? DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->whereNull('archived_at')->where('id', $asset)->firstOrFail() : null;
            $reason = $asset ? $d['reason'] : 'Saldo awal aset';
            unset($d['reason']);
            if (! $asset) {
                $d['stock_units'] = $d['good'] * 10000;
                unset($d['good']);
            }
            if ($asset) {
                DB::table('inventory_items')->where('id', $asset)->update([...$d, 'updated_at' => now()]);
            } else {
                $asset = DB::table('inventory_items')->insertGetId([...$d, 'merchant_id' => $merchant, 'kind' => 'packaging', 'unit' => 'pcs', 'is_asset' => true, 'selling_price' => '0', 'created_at' => now(), 'updated_at' => now()]);
            }DB::table('asset_events')->insert(['merchant_id' => $merchant, 'inventory_item_id' => $asset, 'user_id' => $r->user()->id, 'reason' => $reason, 'snapshot' => json_encode(['before' => $before, 'after' => $d]), 'created_at' => now()]);

            return response()->json(DB::table('inventory_items')->find($asset));
        });
    }

    public function audit(Request $r, int $merchant, int $asset)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'assets.update');
        $d = $r->validate(['action' => 'required|in:damage,loss,repair,add,maintenance,finish_maintenance', 'source' => 'sometimes|in:good,damaged,maintenance', 'quantity' => 'required|integer|between:1,999999', 'reason' => 'required|string|max:500']);

        return DB::transaction(function () use ($r, $merchant, $asset, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $row = DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->whereNull('archived_at')->where('id', $asset)->lockForUpdate()->firstOrFail();
            $good = (int) ($row->stock_units / 10000);
            $damaged = (int) $row->asset_damaged;
            $missing = (int) $row->asset_missing;
            $maintenance = (int) $row->asset_maintenance;
            $qty = $d['quantity'];
            switch ($d['action']) {
                case 'maintenance':
                    if (($d['source'] ?? 'good') === 'damaged') {
                        abort_if($qty > $damaged, 422, 'Jumlah melebihi aset rusak.');
                        $damaged -= $qty;
                    } else {
                        abort_if($qty > $good, 422, 'Jumlah melebihi aset baik.');
                        $good -= $qty;
                    }$maintenance += $qty;
                    break;
                case 'finish_maintenance':
                    abort_if($qty > $maintenance, 422, 'Jumlah melebihi aset maintenance.');
                    $maintenance -= $qty;
                    if (($d['source'] ?? 'good') === 'damaged') {
                        $damaged += $qty;
                    } else {
                        $good += $qty;
                    }break;

                case 'add': $good += $qty;
                    break;
                case 'damage': abort_if($qty > $good, 422, 'Jumlah melebihi aset baik.');
                    $good -= $qty;
                    $damaged += $qty;
                    break;
                case 'repair': abort_if($qty > $damaged, 422, 'Jumlah melebihi aset yang perlu diperbaiki.');
                    $damaged -= $qty;
                    $good += $qty;
                    break;
                case 'loss':
                    if (($d['source'] ?? 'good') === 'maintenance') {
                        abort_if($qty > $maintenance, 422, 'Jumlah melebihi aset maintenance.');
                        $maintenance -= $qty;
                    } elseif (($d['source'] ?? 'good') === 'damaged') {
                        abort_if($qty > $damaged, 422, 'Jumlah melebihi aset rusak.');
                        $damaged -= $qty;
                    } else {
                        abort_if($qty > $good, 422, 'Jumlah melebihi aset baik.');
                        $good -= $qty;
                    }
                    $missing += $qty;
                    break;
            }
            abort_if(max($good, $damaged, $missing, $maintenance) > 999999, 422, 'Jumlah aset melebihi batas.');
            $values = ['stock_units' => $good * 10000, 'asset_damaged' => $damaged, 'asset_missing' => $missing, 'asset_maintenance' => $maintenance, 'updated_at' => now()];
            DB::table('inventory_items')->where('id', $asset)->update($values);
            DB::table('asset_events')->insert(['merchant_id' => $merchant, 'inventory_item_id' => $asset, 'user_id' => $r->user()->id, 'reason' => $d['reason'], 'snapshot' => json_encode(['action' => $d['action'], 'source' => $d['source'] ?? 'good', 'quantity' => $qty, 'before' => $row, 'after' => $values]), 'created_at' => now()]);

            return response()->json(DB::table('inventory_items')->find($asset));
        });
    }

    public function history(Request $r, int $merchant, int $asset)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'assets.view');
        DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->where('id', $asset)->firstOrFail();

        return DB::table('asset_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.merchant_id', $merchant)->where('e.inventory_item_id', $asset)->select('e.*', 'u.name as actor_name')->orderByDesc('e.id')->paginate(20);
    }

    public function destroy(Request $r, int $merchant, int $asset)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'assets.delete');
        $r->validate(['reason' => 'required|string|max:500']);

        return DB::transaction(function () use ($r, $merchant, $asset) {
            $row = DB::table('inventory_items')->where('merchant_id', $merchant)->where('is_asset', true)->where('id', $asset)->lockForUpdate()->firstOrFail();
            abort_if($row->stock_units || $row->asset_damaged, 409, 'Kosongkan saldo aset melalui penyesuaian sebelum arsip.');
            abort_if(DB::table('fulfillment_packaging')->where('inventory_item_id', $asset)->exists(), 409, 'Aset masih digunakan sebagai kemasan produk.');
            DB::table('inventory_items')->where('id', $asset)->update(['archived_at' => now()]);
            DB::table('asset_events')->insert(['merchant_id' => $merchant, 'inventory_item_id' => $asset, 'user_id' => $r->user()->id, 'reason' => $r->input('reason'), 'snapshot' => json_encode(['archived' => true]), 'created_at' => now()]);

            return response()->noContent();
        });
    }
}
