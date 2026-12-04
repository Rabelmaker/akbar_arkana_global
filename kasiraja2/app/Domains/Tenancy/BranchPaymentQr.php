<?php

namespace App\Domains\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BranchPaymentQr
{
    protected const INPUT = 'qr';

    protected const FIELD = 'payment_qr_key';

    protected const DIRECTORY = 'branch-payment-qr';

    protected const MIN_SIZE = 128;

    protected const MANAGE_READ = true;

    public function __construct(private MerchantContext $context, private MerchantProfile $profile) {}

    private function branch(Request $request, int $merchant, bool $manage = true): object
    {
        $active = $this->context->active($request);
        abort_unless($active && (int) $active->id === $merchant, 404);
        if ($manage) {
            $this->profile->authorize($request, $merchant);
        }

        return DB::table('merchants')->where('id', $merchant)->whereNull('archived_at')->firstOrFail();
    }

    public function store(Request $request, int $merchant)
    {
        $this->branch($request, $merchant);
        $request->validate([static::INPUT => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:3072', 'dimensions:min_width='.static::MIN_SIZE.',min_height='.static::MIN_SIZE.',max_width=4096,max_height=4096']], [static::INPUT.'.dimensions' => 'Lebar dan tinggi gambar harus antara '.static::MIN_SIZE.' dan 4096 piksel.']);
        $key = (string) Str::uuid();
        $file = $request->file(static::INPUT);
        $extension = $file->extension();
        $path = static::DIRECTORY.'/'.$merchant.'/'.$key.'.'.$extension;
        abort_unless(Storage::disk('local')->putFileAs(static::DIRECTORY.'/'.$merchant, $file, $key.'.'.$extension), 500, 'Gambar gagal disimpan.');
        try {
            $old = DB::transaction(function () use ($request, $merchant, $key) {
                DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
                $old = $this->branch($request, $merchant)->{static::FIELD};
                DB::table('merchants')->where('id', $merchant)->update([static::FIELD => $key, 'updated_at' => now()]);

                return $old;
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        $this->removeFiles($merchant, $old);

        return $this->profile->show($request);
    }

    public function destroy(Request $request, int $merchant)
    {
        $this->branch($request, $merchant);
        $old = DB::transaction(function () use ($request, $merchant) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $old = $this->branch($request, $merchant)->{static::FIELD};
            DB::table('merchants')->where('id', $merchant)->update([static::FIELD => null, 'updated_at' => now()]);

            return $old;
        }, 3);
        $this->removeFiles($merchant, $old);

        return $this->profile->show($request);
    }

    public function show(Request $request, int $merchant, string $key)
    {
        $branch = $this->branch($request, $merchant, static::MANAGE_READ);
        abort_unless($branch->{static::FIELD} === $key, 404);
        foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
            $path = static::DIRECTORY.'/'.$merchant.'/'.$key.'.'.$extension;
            if (Storage::disk('local')->exists($path)) {
                return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
            }
        }
        abort(404);
    }

    private function removeFiles(int $merchant, ?string $key): void
    {
        if ($key) {
            Storage::disk('local')->delete(array_map(fn ($extension) => static::DIRECTORY.'/'.$merchant.'/'.$key.'.'.$extension, ['png', 'jpg', 'jpeg', 'webp']));
        }
    }
}
