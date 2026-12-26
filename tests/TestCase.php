<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** actingAs intentionally supplies an authenticated identity, like a completed test login. */
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard=null)
    {
        parent::actingAs($user,$guard);
        if(($guard===null||$guard==='web')&&$user instanceof \App\Models\User){
            $store=$this->app['session.store']; $store->start(); $store->regenerate(true);
            $request=\Illuminate\Http\Request::create('/test-authentication'); $request->setLaravelSession($store);
            $current=\App\Models\User::find($user->getAuthIdentifier());
            if($current){
                if($current->isActive()) app(\App\Services\SessionRegistry::class)->admit($request,$current);
                else {
                    // Negative authorization tests model a pre-existing cookie after account deactivation.
                    // Production admission correctly refuses this identity; middleware must reject its request.
                    $reference=(string)\Illuminate\Support\Str::uuid();
                    \App\Models\AuthSession::create(['id'=>$reference,'user_id'=>$current->id,
                        'binding_digest'=>app(\App\Services\SessionRegistry::class)->digest($store->getId()),
                        'access_version'=>$current->access_version,'state'=>'restricted','auth_method'=>'unknown',
                        'last_seen_at'=>now(),'expires_at'=>now()->addMinutes(120),
                        ...\App\Support\SessionMetadata::fromRequest($request)]);
                    $store->put(\App\Services\SessionRegistry::KEY,$reference);
                }
                // Preserve existing test semantics: actingAs is not a fresh password verification
                // and must not silently upgrade an intentionally stale access-version fixture.
                if(!$store->has(\App\Http\Middleware\EnsureActiveSession::VERSION_KEY)) $store->put(\App\Http\Middleware\EnsureActiveSession::VERSION_KEY,0);
                $this->withCookie(config('session.cookie'),$store->getId());
                $this->withCredentials();
            }
        }
        return $this;
    }

    public function call($method, $uri, $parameters=[], $cookies=[], $files=[], $server=[], $content=null)
    {
        $response=parent::call($method,$uri,$parameters,$cookies,$files,$server,$content);
        foreach($response->headers->getCookies() as $cookie){
            if($cookie->getName()===config('session.cookie')){
                $this->withCookie(config('session.cookie'),$this->app['session.store']->getId()); $this->withCredentials();
            }
        }
        return $response;
    }
}
