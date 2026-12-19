<?php

namespace App\Domains\Operations;

use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SelfCheckout
{
    private function data(Request $r, bool $checkout): array
    {
        return $r->validate([
            'request_id' => [$checkout ? 'required' : 'sometimes', CashAmounts::REQUEST_KEY], 'customer_name' => [$checkout ? 'required' : 'sometimes', 'string', 'max:80'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'], 'items.*' => ['array:product_id,variant_id,packaging_id,addon_ids,quantity'],
            'items.*.product_id' => ['required', 'integer', 'min:1'], 'items.*.variant_id' => ['nullable', 'integer', 'min:1'], 'items.*.packaging_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'between:1,999'], 'items.*.addon_ids' => ['present', 'array', 'list', 'max:100'], 'items.*.addon_ids.*' => ['integer', 'min:1'],
            'table_id' => ['nullable', 'integer', 'min:1'], 'fulfillment' => ['sometimes', 'in:dine_in,takeaway'], 'notes' => ['nullable', 'string', 'max:2000'],
            'expected_gift_signature' => ['nullable', 'string', 'size:64'],
            'promotion_mode' => ['sometimes', 'in:auto,voucher,none'], 'voucher_code' => ['nullable', 'string', 'max:50'], 'reward_voucher_id' => ['nullable', 'integer', 'min:1'], 'expected_total_minor' => [$checkout ? 'required' : 'sometimes', 'integer', 'min:0', 'max:'.CashAmounts::MAX_MINOR],
        ]);
    }

    private function price(object $link, array $data, ?object $customer): array
    {
        foreach ($data['items'] as &$item) {
            $item['addon_ids'] = array_map('intval', $item['addon_ids']);
            abort_unless(count($item['addon_ids']) === count(array_unique($item['addon_ids'])), 422, 'Add-on tidak boleh berulang dalam satu item.');
        } unset($item);
        abort_if((! empty($data['reward_voucher_id']) || ! empty($data['voucher_code'])) && ! $customer, 401, 'Masuk untuk menggunakan voucher.');
        $sale = app(SalePricing::class)->prepare($link->tenant_id, $link->merchant_id, $data['items'], automaticPackaging: true, fulfillment: $link->table_id ? 'dine_in' : ($data['fulfillment'] ?? 'takeaway'));
        $promo = app(SalePromotions::class)->forSale($link->merchant_id, $sale, [...$data, 'customer_id' => $customer?->id], $link->table_id ? 'dine_in' : ($data['fulfillment'] ?? 'takeaway'));
        $tax = app(SaleTax::class)->calculate($link->merchant_id, $promo['total_minor']);

        return ['sale' => $sale, 'promotion' => $promo, 'tax' => $tax];
    }

    public function quote(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $data = $this->data($request, false);
        $customer = app(CustomerAccess::class)->current($request, $link->merchant_id);

        return DB::transaction(function () use ($link, $data, $customer) {
            DB::table('tenants')->where('id', $link->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $link->merchant_id)->lockForUpdate()->firstOrFail();
            $p = $this->price($link, $data, $customer);

            return response()->json(['gift_signature' => $p['sale']['gift_signature'] ?? null, 'subtotal_minor' => $p['sale']['total'], 'discount_minor' => $p['promotion']['discount_minor'], ...$p['tax'], 'lines' => array_map(fn ($line) => array_diff_key($line, array_flip(['unit_cost_minor', 'cost_snapshot'])), $p['sale']['lines']), 'available_promotions' => app(SalePromotions::class)->offers($link->merchant_id, $p['sale']['lines']), 'promotion' => $p['promotion']['snapshot'], 'applied_promotions' => $p['promotion']['applied_promotions'] ?? []]);
        }, 3);
    }

    public function checkout(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $data = $this->data($request, true);
        $customer = app(CustomerAccess::class)->current($request, $link->merchant_id);
        $hash = hash('sha256', json_encode([$link->id, $customer?->id, $data], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($link, $data, $customer, $hash) {
            DB::table('tenants')->where('id', $link->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $link->merchant_id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('sales_orders')->where('merchant_id', $link->merchant_id)->where('request_id', $data['request_id'])->first();
            if ($existing) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci checkout sudah digunakan.');

                return response()->json(app(SplitPayments::class)->view($existing));
            }
            $p = $this->price($link, $data, $customer);
            if ($p['tax']['total_minor'] !== (int) $data['expected_total_minor'] || ($p['sale']['gift_signature'] ?? null) !== ($data['expected_gift_signature'] ?? null)) {
                return response()->json(['code' => 'sale_price_changed', 'message' => 'Harga diperbarui. Periksa rincian sebelum melanjutkan.', ...$p['tax'], 'discount_minor' => $p['promotion']['discount_minor'], 'lines' => array_map(fn ($line) => array_diff_key($line, array_flip(['unit_cost_minor', 'cost_snapshot'])), $p['sale']['lines'])], 409);
            }
            $fulfillment = $link->table_id ? 'dine_in' : ($data['fulfillment'] ?? 'takeaway');
            $tableId = $link->table_id ?? ($data['table_id'] ?? null);
            abort_if($fulfillment === 'dine_in' && ! $tableId, 422, 'Pilih meja terlebih dahulu.');
            $table = $fulfillment === 'dine_in' ? DB::table('dining_tables')->where('merchant_id', $link->merchant_id)->where('id', $tableId)->whereNull('archived_at')->firstOrFail() : null;
            $access = bin2hex(random_bytes(32));
            $promo = $p['promotion'];
            $sale = $p['sale'];
            $id = DB::table('sales_orders')->insertGetId(['merchant_id' => $link->merchant_id, 'user_id' => null, 'cashier_name' => 'Pemesanan mandiri', 'opened_shift_id' => null, 'customer_id' => $customer?->id, 'customer_name' => $customer?->name ?? $data['customer_name'], 'customer_phone' => $customer?->phone, 'table_id' => $table?->id, 'table_name' => $table?->name,
                'origin' => 'public', 'fulfillment' => $fulfillment, 'status' => 'awaiting_payment', 'method' => 'qris_static', 'subtotal_minor' => $sale['total'], 'discount_minor' => $promo['discount_minor'], ...$p['tax'],
                'promotion_id' => $promo['id'], 'promotion_snapshot' => $promo['snapshot'] ? json_encode($promo['snapshot']) : null, 'reward_voucher_id' => $data['reward_voucher_id'] ?? null, 'loyalty_rule' => json_encode(app(Loyalty::class)->rule($link->merchant_id)),
                'bill_snapshot' => json_encode(app(SaleBill::class)->snapshot($link->merchant_id)), 'stock_snapshot' => json_encode($sale['stock']), 'stock_pending' => true, 'reservation_deadline' => now('UTC')->addMinutes(15), 'public_hash' => hash('sha256', $access), 'public_ciphertext' => Crypt::encryptString($access),
                'notes' => $data['notes'] ?? null, 'request_id' => $data['request_id'], 'request_hash' => $hash, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
            app(SalePromotions::class)->stamp($sale['lines'], $promo);
            foreach ($sale['lines'] as $line) {
                DB::table('sales_order_lines')->insert(['order_id' => $id, ...$line]);
            }
            app(StockReservations::class)->reserve($link->merchant_id, $id, $sale['stock']);
            app(SalePromotions::class)->record($id, $promo);
            if (! empty($data['reward_voucher_id'])) {
                app(Loyalty::class)->reserve($link->merchant_id, $data['reward_voucher_id'], $id);
            }
            app(SplitPayments::class)->event($id, 'awaiting_payment', 'Pesanan dibuat.');
            $order = DB::table('sales_orders')->where('id', $id)->firstOrFail();
            app(SplitPayments::class)->defaultPart($order);

            return response()->json(app(SplitPayments::class)->view($order), 201);
        }, 3);
    }

    public function mine(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = app(CustomerAccess::class)->requireCustomer($request, $link->merchant_id);
        $rows = DB::table('sales_orders')->where('merchant_id', $link->merchant_id)->where('customer_id', $customer->id)->orderByDesc('id')->paginate(PageSize::get());

        return response()->json($rows->through(fn ($o) => ['id' => $o->id, 'status' => $o->status, 'payment_status' => $o->payment_status, 'total_minor' => (int) $o->total_minor, 'table_name' => $o->table_name, 'created_at' => $o->created_at, 'tracking_url' => url('/customer-order/'.$token.'/'.$o->id)]));
    }

    public function detail(Request $request, string $token, int $order)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = app(CustomerAccess::class)->requireCustomer($request, $link->merchant_id);
        $record = DB::table('sales_orders')->where('merchant_id', $link->merchant_id)->where('customer_id', $customer->id)->where('id', $order)->firstOrFail();
        app(StockReservations::class)->expire($record->id);
        $record = DB::table('sales_orders')->where('id', $order)->firstOrFail();
        $view = app(SplitPayments::class)->view($record);
        $view['customer_authenticated'] = true;
        $view['lines'] = collect($view['lines'])->map(fn ($line) => [...$line, 'gallery_url' => '/api/v1/customer/'.$token.'/orders/'.$order.'/gallery/'.$line['product_id']])->all();
        $view['bill_url'] = $record->paid_at ? url('/customer-receipt/'.$token.'/'.$order) : null;

        return response()->json($view)->header('Cache-Control', 'private, no-store');
    }
}
