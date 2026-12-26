<?php

namespace App\Support;

use App\Models\{AuthSession, User};
use Illuminate\Http\Request;

/** Derived from existing immutable login history. No client time or new authentication grant. */
final class SessionTimeouts
{
    public static function policy(User $user): ?array
    {
        $policy=config('session_security.roles.'.$user->role);
        return is_array($policy)&&($policy['idle_seconds']??0)>0&&($policy['absolute_seconds']??0)>0?$policy:null;
    }

    public static function deadlines(AuthSession $row, User $user): array
    {
        $policy=self::policy($user);
        if(!$policy)return ['idle'=>0,'absolute'=>0,'effective'=>0];
        if($row->state!=='authenticated'){
            if($row->authenticated_at?->gt(now()))return ['idle'=>0,'absolute'=>0,'effective'=>0];
            $ceiling=$row->authenticated_at?$row->authenticated_at->timestamp+(int)$policy['absolute_seconds']:$row->expires_at->timestamp;
            if($row->state==='mfa_pending')return ['idle'=>$row->expires_at->timestamp,'absolute'=>$ceiling,'effective'=>min($row->expires_at->timestamp,$ceiling)];
            $origin=($row->login_at??$row->last_activity_at)?->timestamp;
            $end=$origin===null||$origin>now()->timestamp?0:min($row->expires_at->timestamp,$origin+(int)config('session_security.restricted_seconds'));
            return ['idle'=>$end,'absolute'=>$ceiling,'effective'=>min($end,$ceiling)];
        }
        $origin=$row->authenticated_at?->timestamp;
        $activity=$row->last_activity_at?->timestamp;
        if($origin===null||$activity===null||$origin>now()->timestamp||$activity>now()->timestamp)return ['idle'=>0,'absolute'=>0,'effective'=>0];
        $idle=$activity+(int)$policy['idle_seconds'];
        $absolute=$origin+(int)$policy['absolute_seconds'];
        return ['idle'=>$idle,'absolute'=>$absolute,'effective'=>min($idle,$absolute,$row->expires_at->timestamp)];
    }

    public static function expiredReason(AuthSession $row, User $user): ?string
    {
        $d=self::deadlines($row,$user);
        if($d['effective']>now()->timestamp)return null;
        if($d['effective']===0||!self::policy($user))return 'expired';
        if($row->state==='mfa_pending')return $row->authenticated_at&&$d['absolute']<=now()->timestamp&&$d['absolute']<=$d['idle']?'absolute_timeout':'mfa_timeout';
        if(!$row->authenticated_at||!self::policy($user))return 'expired';
        if($d['absolute']<=now()->timestamp&&$d['absolute']<=$d['idle'])return 'absolute_timeout';
        return $d['idle']<=now()->timestamp?'idle_timeout':'expired';
    }

    public static function meaningful(Request $request): bool
    {
        if($request->routeIs('session-timeout.*','business-read.status','mfa.*','login','logout'))return false;
        if($request->isMethod('GET')&&in_array($request->header('Sec-Fetch-Dest'),['empty','iframe','object','embed'],true))return false;
        if($request->isMethod('GET')&&$request->routeIs('export.*','reports.*')&&$request->header('Sec-Fetch-User')!=='?1')return false;
        // JSON fetches and previews may be automatic. Their real user interaction is
        // reported separately by the shared, throttled activity client.
        return !$request->isMethod('GET') || (!$request->expectsJson()&&$request->header('Sec-Fetch-Dest')!=='iframe');
    }

    public static function activeQuery($query, User $user)
    {
        $policy=self::policy($user);
        if(!$policy)return $query->whereRaw('1 = 0');
        return $query->whereNotNull('authenticated_at')->where('authenticated_at','>',now()->subSeconds($policy['absolute_seconds']))
            ->where('authenticated_at','<=',now())->where('last_activity_at','>',now()->subSeconds($policy['idle_seconds']))->where('last_activity_at','<=',now());
    }

    public static function message(string $reason): string
    {
        return match($reason){
            'idle_timeout'=>'Biztonsági okokból inaktivitás miatt kijelentkeztettünk. Kérjük, jelentkezz be újra.',
            'absolute_timeout'=>'A munkameneted elérte a maximális élettartamát. Kérjük, jelentkezz be újra.',
            'mfa_timeout'=>'A hitelesítésre rendelkezésre álló idő lejárt. Kérjük, jelentkezz be újra.',
            'security_change'=>'A fiókod biztonsági állapota megváltozott. Új bejelentkezés szükséges.',
            default=>'A munkameneted megszűnt. Kérjük, jelentkezz be újra.',
        };
    }
}
