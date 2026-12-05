<?php

namespace App\Domains\Ai;

use App\Jobs\TranslateCatalog;
use Illuminate\Support\Facades\DB;

class CatalogTranslations
{
    public function sync(int $tenant): void
    {
        $texts = [];
        foreach (['products' => ['name', 'description'], 'product_variants' => ['name'], 'product_categories' => ['name'], 'addon_groups' => ['name'], 'addon_options' => ['name']] as $table => $fields) {
            foreach (DB::table($table)->where('tenant_id', $tenant)->get() as $row) {
                foreach ($fields as $field) {
                    if (trim($row->$field ?? '') !== '') {
                        $texts[] = $row->$field;
                    }
                }if ($table === 'products') {
                    foreach (json_decode($row->custom_tags ?? '[]', true) as $tag) {
                        $texts[] = $tag;
                    }
                }
            }
        }
        foreach (DB::table('inventory_items')->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->select('id'))->get(['name']) as $i) {
            $texts[] = $i->name;
        }
        $sources = [];
        foreach (array_unique($texts) as $text) {
            $text = mb_substr($text, 0, 5000);
            $sources[hash('sha256', $text)] = $text;
        }
        $existing = DB::table('catalog_translations')->where('tenant_id', $tenant)->where('target_locale', 'en')->whereIn('source_hash', array_keys($sources))->pluck('source_hash')->flip()->all();
        $missing = array_diff_key($sources, $existing);
        if (! $missing) {
            return;
        }
        $legacy = DB::table('ai_translations')->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->select('id'))->whereIn('source_hash', array_keys($missing))->where('target_locale', 'en')->pluck('translated_text', 'source_hash');
        $inserts = [];
        foreach ($missing as $hash => $text) {
            $inserts[] = ['tenant_id' => $tenant, 'source_hash' => $hash, 'source_text' => $text, 'target_locale' => 'en', 'status' => $legacy->has($hash) ? 'success' : 'queued', 'translated_text' => $legacy->get($hash), 'created_at' => now(), 'updated_at' => now()];
        }
        $added = 0;
        foreach (array_chunk($inserts, 300) as $batch) {
            $added += DB::table('catalog_translations')->insertOrIgnore($batch);
        }
        if ($added > 0) {
            TranslateCatalog::dispatch($tenant)->onConnection(config('queue.default') === 'sync' ? 'database' : config('queue.default'))->afterCommit();
        }
    }

    public function lookup(int $tenant, array $texts, string $locale = 'en'): array
    {
        if ($locale !== 'en') {
            return [];
        }

        return DB::table('catalog_translations')->where('tenant_id', $tenant)->where('target_locale', $locale)->where('status', 'success')->whereIn('source_hash', array_map(fn ($s) => hash('sha256', $s), $texts))->pluck('translated_text', 'source_hash')->all();
    }
}
