<?php

namespace App\Http\Middleware;

use App\Domains\Ai\CatalogTranslations;
use App\Domains\Tenancy\MerchantContext;
use Closure;
use Illuminate\Http\Request;

class CatalogTranslationSync
{
    public function handle(Request $r, Closure $next)
    {
        $response = $next($r);
        if ($response->getStatusCode() < 300 && ! in_array($r->method(), ['GET', 'HEAD']) && $r->user() && $r->is('api/v1/catalog/*', 'api/v1/ingredients/*', 'api/v1/assets/*', 'api/v1/operations/*/ingredients*', 'api/v1/operations/*/packaging*')) {
            try {
                $m = app(MerchantContext::class)->active($r);
                if ($m) {
                    app(CatalogTranslations::class)->sync($m->tenant_id);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $response;
    }
}
