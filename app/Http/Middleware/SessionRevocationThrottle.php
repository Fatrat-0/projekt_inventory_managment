<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

/** Serialize admission to the EXISTING named MFA limiter; no new counters or credential grant. */
final class SessionRevocationThrottle
{
    public function handle(Request $request, Closure $next)
    {
        $allowed=false;
        $admission=DB::transaction(function()use($request,&$allowed){
            $allowed=false;
            User::whereKey($request->user()?->id)->lockForUpdate()->firstOrFail();
            try {
                return app(ThrottleRequests::class)->handle($request,function()use(&$allowed){$allowed=true;return response('',204);},'mfa-sensitive');
            } catch (HttpResponseException|ThrottleRequestsException $exception) {
                // Commit limiter accounting/audit even for a rejected request. No business command ran here.
                return $exception;
            }
        },3);
        if($admission instanceof \Throwable)throw $admission;
        // A named limiter may short-circuit with ANY response, including 204. Only its
        // continuation callback proves admission; an HTTP status alone is not permission.
        if(!$allowed)return $admission;
        $response=$next($request);
        foreach($admission->headers->all() as $name=>$values)if(str_starts_with(strtolower($name),'x-ratelimit-'))$response->headers->set($name,$values);
        return $response;
    }
}
