<?php

namespace App\Domains\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicSite
{
    public function page(Request $r)
    {
        $seo = app(PlatformSettings::class)->get('seo');
        $base = rtrim($seo['canonical_url'] ?: config('app.url'), '/');
        if (app()->isLocal()) { $seo['canonical_url']=''; }

        return response()->view('marketing', ['seo' => $seo, 'pricing' => $r->is('pricing'), 'canonical' => app()->isLocal() ? '' : $base.($r->is('pricing') ? '/pricing' : ''), 'plans' => \App\Domains\Subscription\StorePlanCatalog::query()->orderBy('price_minor')->get(), 'trial' => app(PlatformSettings::class)->get('trial')]);
    }

    public function sitemap()
    {
        if (app()->isLocal()) return response('<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>')->header('Content-Type','application/xml');
        $seo = app(PlatformSettings::class)->get('seo');
        $base = htmlspecialchars(rtrim($seo['canonical_url'] ?: config('app.url'), '/'), ENT_XML1);

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$base.'</loc></url><url><loc>'.$base.'/pricing</loc></url></urlset>')->header('Content-Type', 'application/xml');
    }

    public function robots()
    {
        if(app()->isLocal()) return response("User-agent: *\nDisallow: /\n")->header('Content-Type','text/plain');
        $seo = app(PlatformSettings::class)->get('seo');
        $base = rtrim($seo['canonical_url'] ?: config('app.url'), '/');

        return response("User-agent: *\nAllow: /$\nAllow: /pricing$\nDisallow: /api/\nDisallow: /platform\nDisallow: /menu/\nDisallow: /self-order/\nDisallow: /pay-part/\nDisallow: /customer\nDisallow: /payment-result/\nDisallow: /dashboard\nDisallow: /login\nDisallow: /register\nSitemap: ".$base.'/sitemap.xml')->header('Content-Type', 'text/plain');
    }
}
