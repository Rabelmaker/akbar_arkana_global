<?php

namespace App\Domains\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdministrativeRegions
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['parent_code' => ['nullable', 'string', Rule::exists('administrative_regions', 'code')->whereIn('level', ['province', 'city'])]]);

        return response()->json(DB::table('administrative_regions')->when($data['parent_code'] ?? null,
            fn ($query, $code) => $query->where('parent_code', $code), fn ($query) => $query->where('level', 'province'))
            ->orderBy('name')->get(['code', 'name', 'parent_code']))->header('Cache-Control', 'private, max-age=3600');
    }
}
