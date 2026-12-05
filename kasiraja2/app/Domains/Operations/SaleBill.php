<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SaleBill
{
    public function snapshot(int $merchant): array
    {
        $branch = DB::table('merchants')->where('id', $merchant)->firstOrFail();
        $data = [];
        foreach (['name', 'address', 'city', 'province', 'postal_code', 'phone', 'whatsapp', 'website', 'email', 'timezone', 'receipt_width'] as $field) {
            $data[$field] = $branch->$field;
        }
        $data['logo'] = null;
        if ($branch->logo_key) {
            foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
                $source = 'branch-logo/'.$merchant.'/'.$branch->logo_key.'.'.$ext;
                if (Storage::disk('local')->exists($source)) {
                    $target = 'bill-logos/'.$merchant.'/'.$branch->logo_key.'.'.$ext;
                    if (! Storage::disk('local')->exists($target)) {
                        Storage::disk('local')->copy($source, $target);
                    }
                    $data['logo'] = $target;
                    break;
                }
            }
        }

        return $data;
    }

    public function show(Request $request, int $merchant, int $order)
    {
        app(CashAccess::class)->merchant($request, $merchant);

        return $this->render(DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail(), $request);
    }

    public function publicShow(Request $request, string $token)
    {
        $record = DB::table('customer_order_requests')->where('tracking_hash', hash('sha256', $token))->firstOrFail();

        return $this->render(DB::table('sales_orders')->where('merchant_id', $record->merchant_id)->where('id', $record->order_id)->firstOrFail(), $request);
    }

    public function selfShow(Request $request, string $token)
    {
        return $this->render(app(SplitPayments::class)->resolve($token), $request);
    }

    public function accountShow(Request $request, string $token, int $order)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = app(CustomerAccess::class)->requireCustomer($request, $link->merchant_id);

        return $this->render(DB::table('sales_orders')->where('merchant_id', $link->merchant_id)->where('customer_id', $customer->id)->where('id', $order)->firstOrFail(), $request);
    }

    private function render(object $order, Request $request)
    {
        abort_unless($order->paid_at, 404);
        $request->validate(['width' => ['nullable', 'in:58,80'], 'format' => ['sometimes', 'in:html,png,pdf'], 'download' => ['sometimes', 'boolean']]);
        $branch = $order->bill_snapshot ? json_decode($order->bill_snapshot, true, flags: JSON_THROW_ON_ERROR) : ['name' => 'Toko', 'timezone' => 'Asia/Jakarta', 'receipt_width' => 80];
        $logo = null;
        if (! empty($branch['logo']) && Storage::disk('local')->exists($branch['logo'])) {
            $logo = 'data:'.Storage::disk('local')->mimeType($branch['logo']).';base64,'.base64_encode(Storage::disk('local')->get($branch['logo']));
        }
        $lines = DB::table('sales_order_lines')->where('order_id', $order->id)->orderBy('id')->get();
        $loyaltyEnabled = app(Loyalty::class)->rule($order->merchant_id)['enabled'];
        $points = (int) DB::table('loyalty_entries')->where('event_key', 'earn:'.$order->id)->value('delta');
        $parts = DB::table('order_payment_parts')->where('order_id', $order->id)->whereNotNull('paid_at')->orderBy('position')->get();
        $width = (int) $request->input('width', app(ReceiptPaper::class)->width((int) $order->merchant_id));

        if (in_array($request->input('format'), ['png', 'pdf'], true)) {
            return app(DigitalReceipt::class)->render($order, $branch, $logo, $lines, $parts, $loyaltyEnabled, $points, $request->input('format'), $request->boolean('download'));
        }

        return response()->view('bill', compact('order', 'branch', 'logo', 'lines', 'points', 'width', 'parts', 'loyaltyEnabled'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
