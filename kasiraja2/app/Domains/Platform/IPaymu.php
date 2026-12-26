<?php

namespace App\Domains\Platform;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class IPaymu
{
    public const ACCOUNT = 'ipaymu-sandbox';

    public static function ready(): bool
    {
        return app()->environment('local', 'testing', 'staging') && config('gateway.mode') === 'test'
            && config('ipaymu.enabled') && filled(config('ipaymu.va')) && str_starts_with((string) config('ipaymu.key'), 'SANDBOX');
    }

    private function post(string $path, array $data): array
    {
        abort_unless(self::ready(), 503);
        $va = config('ipaymu.va');
        $key = config('ipaymu.key');
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $message = "POST:$va:".hash('sha256', $body).":$key";
        $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(15)->withHeaders([
            'va' => $va, 'timestamp' => now()->format('YmdHis'), 'signature' => hash_hmac('sha256', $message, $key),
        ])->withBody($body, 'application/json')->post('https://sandbox.ipaymu.com/api/v2/'.$path);
        if ($path !== 'transaction' && in_array($response->json('Status'), [400, 401, 403, 422], true) && ! $response->json('Data.SessionID') && ! $response->json('Data.SessionId')) {
            throw new \DomainException('iPaymu menolak pembuatan tagihan.');
        }
        abort_unless($response->ok() && $response->json('Status') === 200 && is_array($response->json('Data')), 503, 'iPaymu sandbox belum dapat memproses transaksi.');

        return $response->json('Data');
    }

    public function start(object $p, string $base)
    {
        abort_unless($p->amount_minor > 0 && $p->amount_minor % 100 === 0, 422);
        $amount = intdiv($p->amount_minor, 100);
        $return = "$base/payment-result/$p->id";
        $common = ['referenceId' => $p->id, 'notifyUrl' => $base.'/api/v1/gateway/ipaymu'];
        $snapshot = json_decode($p->snapshot, true);
        if ($p->purpose === 'order') {
            // Only synthetic buyer information leaves the sandbox.
            $data = $this->post('payment/direct', $common + [
                'name' => 'Demo Rejify', 'email' => 'demo@example.test', 'phone' => '081234567890',
                'amount' => $amount, 'paymentMethod' => 'qris', 'paymentChannel' => 'mpm', 'expired' => 15, 'expiredType' => 'minutes',
            ]);
            $url = '/api/v1/gateway/qr/'.$p->id;
            abort_unless(($data['ReferenceId'] ?? null) === $p->id && ($data['Via'] ?? null) === 'QRIS'
                && ($data['SubTotal'] ?? null) == $amount && ! empty($data['TransactionId'])
                && is_string($data['QrString'] ?? null) && (str_starts_with($data['QrString'], 'IPAYMU-SANDBOX') || str_starts_with($data['QrString'], '000201')), 502);
            $snapshot['qris'] = $data['QrString'];
            $snapshot['ipaymu_transaction'] = $data['TransactionId'];
        } else {
            $data = $this->post('payment', $common + [
                'product' => ['Langganan Rejify'], 'qty' => [1], 'price' => [$amount],
                'returnUrl' => $return, 'cancelUrl' => $return,
            ]);
            $url = $data['Url'] ?? '';
            abort_unless(str_starts_with($url, 'https://sandbox-payment.ipaymu.com/'), 502);
        }
        $session = $data['SessionID'] ?? $data['SessionId'] ?? null;
        abort_unless(is_string($session) && $session !== '', 502);
        DB::table('gateway_payments')->where('id', $p->id)->update([
            'provider_id' => $session, 'checkout_url' => $url, 'snapshot' => json_encode($snapshot),
            'status' => 'pending', 'updated_at' => now(),
        ]);

        return response()->json(DB::table('gateway_payments')->find($p->id));
    }

    public function qr(string $payment)
    {
        abort_unless(self::ready(), 404);
        $p = DB::table('gateway_payments')->where('business_id', self::ACCOUNT)->where('purpose', 'order')
            ->where('status', 'pending')->where('created_at', '>', now()->subMinutes(15))->where('id', $payment)->firstOrFail();
        $qr = json_decode($p->snapshot, true)['qris'];
        $svg = (new Writer(new ImageRenderer(new RendererStyle(450, 4), new SvgImageBackEnd)))->writeString($qr);

        return response($svg, 200, ['Content-Type'=>'image/svg+xml', 'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff']);
    }

    public function callback(Request $request)
    {
        abort_unless(self::ready(), 404);
        if ($request->isJson()) {
            $data = json_decode($request->getContent(), true);
            abort_unless(is_array($data), 400);
        } else {
            parse_str($request->getContent(), $data);
            foreach (['trx_id', 'status_code', 'transaction_status_code', 'paid_off'] as $key) {
                if (isset($data[$key])) {
                    $data[$key] = (int) $data[$key];
                }
            }
            if (isset($data['is_escrow'])) {
                $data['is_escrow'] = filter_var($data['is_escrow'], FILTER_VALIDATE_BOOLEAN);
            }
            if (($data['additional_info'] ?? '[]') === '[]') {
                $data['additional_info'] = [];
            }
        }
        $signature = $data['signature'] ?? $request->header('X-Signature');
        unset($data['signature']);
        ksort($data);
        abort_unless(is_string($signature) && hash_equals(hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('ipaymu.va')), $signature), 401);
        $p = DB::table('gateway_payments')->where('business_id', self::ACCOUNT)->where('id', $data['reference_id'] ?? '')->firstOrFail();
        abort_unless($p->provider_id && $p->provider_id === ($data['sid'] ?? null) && is_int($data['trx_id'] ?? null), 422);
        $this->verify($p, $data['trx_id']);

        return response()->json(['status' => 'success']);
    }

    public function verify(object $p, ?int $transaction = null)
    {
        $snapshot = json_decode($p->snapshot, true);
        $known = $snapshot['ipaymu_transaction'] ?? null;
        $transaction ??= $known;
        abort_unless($transaction && (! $known || (int) $known === $transaction), 409, 'Menunggu notifikasi transaksi iPaymu.');
        $data = $this->post('transaction', ['transactionId' => $transaction]);
        abort_unless(($data['ReferenceId'] ?? null) === $p->id && ($data['SessionId'] ?? null) === $p->provider_id
            && (int) ($data['TransactionId'] ?? 0) === $transaction
            && ($p->purpose !== 'order' || strtolower($data['PaymentMethod'] ?? '') === 'qris')
            && is_numeric($data['SubTotal'] ?? null) && $p->amount_minor == $data['SubTotal'] * 100, 422, 'Transaksi iPaymu tidak cocok.');
        $status = match ((string) ($data['Status'] ?? '')) {
            '1' => 'COMPLETED',
            // Sandbox escrow confirms customer payment separately from merchant settlement.
            '7' => $p->purpose === 'subscription' && ($data['PaidStatus'] ?? null) === 'paid'
                && filled($data['SuccessDate'] ?? null) ? 'COMPLETED' : 'PENDING',
            '-2' => 'EXPIRED',
            default => 'PENDING',
        };
        app(GatewayPayments::class)->apply($p,['status' => $status]);

        return response()->json(DB::table('gateway_payments')->find($p->id));
    }
}
