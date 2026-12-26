<?php

namespace App\Support;

use Illuminate\Http\Request;

final class SessionMetadata
{
    public static function fromRequest(Request $request): array
    {
        $agent=substr((string)$request->userAgent(),0,512);
        $agent=preg_replace('/[\x00-\x1f\x7f]/','',$agent);
        $browser='Ismeretlen'; $platform='Ismeretlen'; $device='unknown';
        foreach(['Edg/'=>'Edge','Firefox/'=>'Firefox','Chrome/'=>'Chrome','Version/'=>'Safari'] as $match=>$name){
            if(str_contains($agent,$match)){ $browser=$name; break; }
        }
        foreach(['Android'=>'Android','iPhone'=>'iOS','iPad'=>'iPadOS','Windows NT'=>'Windows','Macintosh'=>'macOS','Linux'=>'Linux'] as $match=>$name){
            if(str_contains($agent,$match)){ $platform=$name; break; }
        }
        if(str_contains($agent,'iPad') || (str_contains($agent,'Android')&&!str_contains($agent,'Mobile'))) $device='tablet';
        elseif(str_contains($agent,'Mobile')||str_contains($agent,'iPhone')) $device='mobile';
        elseif(in_array($platform,['Windows','macOS','Linux'],true)) $device='desktop';
        return ['browser'=>$browser,'platform'=>$platform,'device_type'=>$device,'masked_ip'=>self::maskIp($request->ip())];
    }

    public static function maskIp(?string $ip): ?string
    {
        if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) return implode('.',array_slice(explode('.',$ip),0,3)).'.0/24';
        if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6)) return inet_ntop(substr(inet_pton($ip),0,6).str_repeat("\0",10)).'/48';
        return null;
    }
}
