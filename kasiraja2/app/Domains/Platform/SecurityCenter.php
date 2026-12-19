<?php

namespace App\Domains\Platform;

use App\Events\SecurityAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class SecurityCenter
{
    public function __construct(private PlatformSettings $settings) {}

    private function key(string $s): string
    {
        return hash_hmac('sha256', $s, config('app.key'));
    }

    public function handle(Request $r, \Closure $next)
    {

        $login = $r->isMethod('post') && $r->is('login', 'two-factor-challenge');

        $ip = $this->key((string) $r->ip());

        if ($login && Schema::hasTable('security_ip_blocks') && DB::table('security_ip_blocks')->where('ip_key', $ip)->where('expires_at', '>', now('UTC'))->exists()) {
            return response()->json(['message' => 'Akses masuk dibatasi sementara.'], 429);
        }

        $response = $next($r);

        $status = $response->getStatusCode();
        if ($login && $r->is('login') && $r->hasSession() && $r->session()->has('login.id') && $status < 400 && ! $r->user()) {
            return $response;
        }

        if (! $login && ! in_array($status, [403, 429])) {
            return $response;
        }

        try {

            if (! Schema::hasTable('security_events')) {
                return $response;
            }

            $account = $login && is_string($r->input('email')) ? $this->key(strtolower(trim($r->input('email')))) : null;

            $recent = DB::table('security_events')->where('ip_key', $ip)->where('created_at', '>=', now('UTC')->subMinutes(10));

            $failed = $login && ($status >= 400 || ! $r->user());

            $kind = $login ? ($failed ? 'login_failed' : 'login_success') : 'access_denied';

            if ($status === 429) {
                $kind = 'rate_limited';
            }

            $risk = $status === 429 ? 'warning' : 'info';

            if ($failed && $account && (clone $recent)->where('kind', 'login_failed')->where('account_key', '!=', $account)->distinct()->count('account_key') >= 4) {
                $risk = 'high';
                $kind = 'multiple_accounts';
            } elseif ($failed && $account && (clone $recent)->where('kind','login_failed')->where('account_key',$account)->count() >= 2) {
                $risk = 'high';
            } elseif ($login && ! $failed && (clone $recent)->where('kind', 'login_failed')->where('account_key', $account)->count() >= 3) {
                $kind = 'login_after_failures';
                $risk = 'high';
            } elseif ($status === 403 && ($r->is('api/v1/platform/*') || (clone $recent)->where('status', 403)->count() >= 2)) {
                $risk = 'high';
            }

            $ua = (string) $r->userAgent();

            preg_match('~(Edg|Firefox|Chrome|CriOS|Version)/[0-9.]+~', $ua, $browser);

            preg_match('~Android|iPhone|iPad|Windows|Macintosh|Linux~', $ua, $os);

            $gps = null;

            if ($login && $r->boolean('share_location') && Validator::make($r->all(), ['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180', 'accuracy' => 'required|numeric|min:0'])->passes()) {
                $gps = Crypt::encryptString(json_encode($r->only('lat', 'lng', 'accuracy')));
            }

            DB::transaction(function () use ($r, $ip, $kind, $risk, $account, $browser, $os, $gps, $status) {

                $now = now('UTC');

                $id = DB::table('security_events')->insertGetId(['kind' => $kind, 'risk' => $risk, 'ip_key' => $ip, 'ip' => Crypt::encryptString((string) $r->ip()), 'account_key' => $account, 'user_id' => $r->user()?->id, 'device' => ($os[0] ?? '—').' · '.($browser[0] ?? '—'), 'location' => $gps, 'route' => $r->method().' '.($r->route()?->uri() ?? '—'), 'status' => $status, 'created_at' => $now]);

                if ($risk === 'info') {
                    return;
                }

                $key = $this->key($ip.'|'.$kind.'|'.intdiv($now->timestamp, 600));

                $created = DB::table('security_incidents')->insertOrIgnore(['fingerprint' => $key, 'event_id' => $id, 'updated_at' => $now]);

                if ($created && $risk === 'high') {
                    SecurityAlert::dispatch($id);
                }
                DB::table('security_incidents')->where('fingerprint', $key)->increment('hits', 1, ['updated_at' => $now, 'event_id' => $id, 'state' => 'open']);

            });

        } catch (\Throwable $e) {
            logger()->warning('Security log unavailable', ['type' => $e::class]);
        }

        return $response;

    }

    public function index(Request $r)
    {

        $this->settings->authorize($r);

        $q = DB::table('security_events as e')->leftJoin('security_incidents as i', 'i.event_id', '=', 'e.id')->leftJoin('security_ip_blocks as b', 'b.ip_key', '=', 'e.ip_key')->select('e.id', 'e.kind', 'e.risk', 'e.device', 'e.created_at', 'e.status', 'i.hits', 'i.state', 'b.expires_at');

        $filters = $r->validate(['risk'=>'nullable|in:high,warning,info','state'=>'nullable|in:open,reviewed,false_positive','date'=>'nullable|date_format:Y-m-d','ip'=>'nullable|ip','email'=>'nullable|email|max:254']);
        if (!empty($filters['risk'])) $q->where('e.risk',$filters['risk']);
        if (!empty($filters['state'])) $q->where('i.state',$filters['state']);
        if (!empty($filters['date'])) {
            $start = \Illuminate\Support\Carbon::parse($filters['date'],'Asia/Jakarta')->utc();
            $q->where('e.created_at','>=',$start)->where('e.created_at','<',$start->copy()->addDay());
        }
        if (!empty($filters['ip'])) $q->where('e.ip_key',$this->key($filters['ip']));
        if (!empty($filters['email'])) $q->where('e.account_key',$this->key(strtolower(trim($filters['email']))));

        if ($r->query('tab') === 'incidents') {
            $q->whereNotNull('i.id');
        } elseif ($r->query('tab') === 'blocks') {
            $q->where('b.expires_at', '>', now('UTC'))->whereIn('e.id', DB::table('security_events')->selectRaw('MAX(id)')->groupBy('ip_key'));
        } else {
            $q->whereIn('e.route', ['POST login','POST two-factor-challenge']);
        }

        return $q->orderByDesc('e.id')->paginate(20);

    }

    public function detail(Request $r, int $event)
    {

        $this->settings->authorize($r);

        $e = DB::table('security_events')->find($event) ?? abort(404);

        $this->settings->audit($r->user()->id, 'security.view', ['event' => $event]);

        $ip = Crypt::decryptString($e->ip);

        $location = $e->location ? json_decode(Crypt::decryptString($e->location), true) : null;

        $geo = IpLocation::lookup($ip);

        return response()->json(['ip' => $ip, 'location' => $location, 'geo' => $geo, 'route' => $e->route, 'user_id' => $e->user_id, 'note' => DB::table('security_incidents')->where('event_id', $event)->value('note'), 'blocked' => DB::table('security_ip_blocks')->where('ip_key', $e->ip_key)->where('expires_at', '>', now('UTC'))->exists()])->header('Cache-Control', 'no-store');

    }

    public function act(Request $r, int $event)
    {

        $this->settings->authorize($r);

        $data = $r->validate(['action' => 'required|in:reviewed,false_positive,block,unblock,revoke', 'note' => 'required|string|max:300', 'minutes' => 'required_if:action,block|integer|in:15,60,1440']);

        return DB::transaction(function () use ($r, $data, $event) {

            $e = DB::table('security_events')->where('id', $event)->lockForUpdate()->firstOrFail();

            $action = $data['action'];

            if ($action === 'block') {

                abort_if($e->ip_key === $this->key((string) $r->ip()), 409, 'IP Anda sendiri tidak dapat diblokir.');

                DB::table('security_ip_blocks')->updateOrInsert(['ip_key' => $e->ip_key], ['expires_at' => now('UTC')->addMinutes((int) $data['minutes'])]);

            } elseif ($action === 'unblock') {
                DB::table('security_ip_blocks')->where('ip_key', $e->ip_key)->delete();
            } elseif ($action === 'revoke') {

                abort_unless($e->user_id && $e->user_id != $r->user()->id && config('session.driver') === 'database', 409);

                DB::table(config('session.table', 'sessions'))->where('user_id', $e->user_id)->delete();

                DB::table('users')->where('id', $e->user_id)->update(['remember_token' => null]);

            } else {
                abort_unless(DB::table('security_incidents')->where('event_id', $event)->update(['state' => $action, 'note' => $data['note']]), 409);
            }

            $this->settings->audit($r->user()->id,'security.'.$action,['event' => $event, ...$data]);

            return response()->json(['ok' => true]);

        });

    }
}
