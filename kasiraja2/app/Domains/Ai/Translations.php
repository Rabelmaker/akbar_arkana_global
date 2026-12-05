<?php

namespace App\Domains\Ai;

use App\Domains\Operations\PublicMenus;
use App\Domains\Operations\SaleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Translations
{
    public function translate(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $qwen = app(Qwen::class);
        $data = $request->validate(['product_ids' => ['required', 'array', 'max:48'], 'product_ids.*' => ['integer', 'min:1'], 'locale' => ['required', 'in:id,en']]);
        $rows = app(SaleCatalog::class)->available($link->tenant_id, $link->merchant_id)->whereIn('products.id', $data['product_ids'])->get();
        $texts = [];
        foreach ($rows as $row) {
            foreach (['name', 'description'] as $field) {
                $text = mb_substr($row->$field ?? '', 0, 5000);
                if ($text !== '') {
                    $texts[$row->id.'.'.$field] = $text;
                }
            }
        }
        foreach ($rows as $row) {
            foreach (json_decode($row->custom_tags ?? '[]', true) as $index => $tag) {
                $texts['tag.'.$row->id.'.'.$index] = $tag;
            }
        }
        foreach (DB::table('product_variants')->whereIn('product_id', $rows->pluck('id'))->where('is_active', true)->get(['id', 'name']) as $variant) {
            $texts['variant.'.$variant->id] = $variant->name;
        }
        $groups = DB::table('product_addon_groups')->whereIn('product_id', $rows->pluck('id'))->pluck('group_id');
        foreach (DB::table('addon_groups')->whereIn('id', $groups)->where('is_active', true)->get(['id', 'name']) as $g) {
            $texts['group.'.$g->id] = $g->name;
        }
        foreach (DB::table('addon_options')->whereIn('group_id', $groups)->where('is_active', true)->whereNull('deleted_at')->get(['id', 'name']) as $o) {
            $texts['option.'.$o->id] = $o->name;
        }
        foreach (DB::table('product_categories')->where('tenant_id', $link->tenant_id)->whereNull('archived_at')->get(['id', 'name']) as $c) {
            $texts['category.'.$c->id] = $c->name;
        }
        $cache = app(CatalogTranslations::class)->lookup($link->tenant_id, array_values($texts), $data['locale']);
        $output = [];
        foreach ($texts as $key => $text) {
            $output[$key] = $data['locale'] === 'id' ? $text : ($cache[hash('sha256', $text)] ?? $text);
        }

        return response()->json(['translations' => $output, 'texts' => collect($texts)->mapWithKeys(fn ($text, $key) => [$text => $output[$key]])])->header('Cache-Control', 'no-store');
    }
}
