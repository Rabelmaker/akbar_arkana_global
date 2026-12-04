<?php

namespace App\Domains\Tenancy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MerchantProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('province_code') || $this->filled('city_code') || $this->filled('district_code')) {
            $names = [];
            foreach (['province', 'city', 'district'] as $level) {
                $code = $this->input($level.'_code');
                $names[$level] = is_string($code) && $code !== '' ? DB::table('administrative_regions')->where('code', $code)->value('name') : null;
            }
            $this->merge($names);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty() || $this->filled('province_code') || $this->filled('city_code') || $this->filled('district_code')) {
                return;
            }
            $current = DB::table('merchants')->where('id', $this->route('merchant'))->first();
            foreach (['province', 'city', 'district'] as $field) {
                if ($this->filled($field) && $this->input($field) !== ($current?->$field)) {
                    $validator->errors()->add($field, 'Pilih wilayah dari daftar yang tersedia.');
                }
            }
        });
    }

    public function attributes(): array
    {
        return ['name' => 'nama toko', 'timezone' => 'zona waktu', 'address' => 'alamat', 'province' => 'provinsi', 'city' => 'kota atau kabupaten', 'district' => 'kecamatan',
            'province_code' => 'provinsi', 'city_code' => 'kota atau kabupaten', 'district_code' => 'kecamatan',
            'postal_code' => 'kode pos', 'phone' => 'telepon', 'whatsapp' => 'WhatsApp', 'email' => 'email toko', 'website' => 'situs web',
            'bank_name' => 'nama bank', 'bank_account_name' => 'nama pemilik rekening', 'bank_account_number' => 'nomor rekening'];
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'required_with' => ':attribute wajib diisi bersama informasi rekening lainnya.',
            'province_code.required_with' => 'Pilih provinsi terlebih dahulu.', 'city_code.required_with' => 'Pilih kota atau kabupaten terlebih dahulu.',
            'exists' => 'Pilihan :attribute tidak valid atau tidak sesuai wilayah induknya.', 'size' => 'Kode :attribute tidak valid.',
            'max' => ':attribute maksimal :max karakter.', 'string' => ':attribute harus berupa teks.', 'email' => 'Alamat email toko tidak valid.',
            'website.url' => 'Situs web harus menggunakan alamat http:// atau https:// yang valid.', 'timezone' => 'Zona waktu tidak valid.',
            'bank_account_number.regex' => 'Nomor rekening hanya boleh berisi angka, spasi, atau tanda hubung.', 'phone.regex' => 'Format telepon tidak valid.', 'whatsapp.regex' => 'Format WhatsApp tidak valid.'];
    }

    public function rules(): array
    {
        return [
            'province_code' => ['bail', 'nullable', 'string', 'size:2', 'required_with:city_code,district_code', Rule::exists('administrative_regions', 'code')->where('level', 'province')],
            'city_code' => ['bail', 'nullable', 'string', 'size:5', 'required_with:district_code', Rule::exists('administrative_regions', 'code')->where('level', 'city')->where('parent_code', is_string($this->input('province_code')) ? $this->input('province_code') : '')],
            'district_code' => ['bail', 'nullable', 'string', 'size:8', Rule::exists('administrative_regions', 'code')->where('level', 'district')->where('parent_code', is_string($this->input('city_code')) ? $this->input('city_code') : '')],
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'address' => ['nullable', 'string', 'max:500'],
            'province' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]+$/D'],
            'whatsapp' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]+$/D'],
            'email' => ['nullable', 'email', 'max:254'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:100', 'required_with:bank_account_name,bank_account_number'],
            'bank_account_name' => ['nullable', 'string', 'max:120', 'required_with:bank_name,bank_account_number'],
            'bank_account_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 -]+$/D', 'required_with:bank_name,bank_account_name'],
        ];
    }
}
