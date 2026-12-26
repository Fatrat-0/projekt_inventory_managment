<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActiveSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Support\PasswordBlocklist::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Technical storage/cookie retention covers the longest allowed login. The
        // registry still enforces role-specific idle and absolute deadlines.
        $absoluteLimits=array_column(config('session_security.roles',[]),'absolute_seconds');
        $maximum=$absoluteLimits?max($absoluteLimits):0;
        config(['session.lifetime'=>max((int)config('session.lifetime'),(int)ceil($maximum/60)+1)]);
        foreach (['factor', 'setup', 'sensitive', 'admin'] as $action) {
            \Illuminate\Support\Facades\RateLimiter::for('mfa-'.$action, function ($request) use ($action) {
                $id = $request->user()?->id ?? $request->session()->get('mfa.pending.user', 'guest');
                $respond = function ($request, $headers) use ($id, $action) {
                    if (is_numeric($id) && \Illuminate\Support\Facades\Cache::add('mfa-limited:'.$id, true, 60)) {
                        \App\Models\User::find($id)?->accessEvents()->create(['actor_id' => (int) $id,
                            'action' => 'mfa_throttled', 'changes' => ['operation' => $action], 'occurred_at' => now()]);
                    }
                    return $request->expectsJson()
                        ? response()->json(['message' => 'Túl sok hitelesítési próbálkozás. Várj egy percet.'], 429, $headers)
                        : response()->view('auth.rate-limited', ['message' => 'Túl sok hitelesítési próbálkozás. Várj egy percet.'], 429, $headers)->header('Cache-Control', 'private, no-store');
                };
                $max = max(1, (int) config('mfa.limits.'.$action, 5));
                return [
                    \Illuminate\Cache\RateLimiting\Limit::perMinute($max)->by('mfa-account:'.$action.':'.$id)->response($respond),
                    \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1, (int) config('mfa.limits.factor', 5)))->by('mfa-all-factors:'.$id)->response($respond),
                    \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('mfa-session:'.hash('sha256', $request->session()->getId()))->response($respond),
                    \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1, (int) config('mfa.limits.source', 120)))->by('mfa-source:'.hash('sha256', $request->ip()))->response($respond),
                ];
            });
        }
        \Illuminate\Support\Facades\Auth::provider('inventory-users', fn ($app, array $config) => new \App\Auth\InventoryUserProvider($app['hash'], $config['model']));
        \Illuminate\Support\Facades\Auth::extend('inventory-session', function($app,$name,array $config){
            $guard=new \App\Auth\InventorySessionGuard($name,\Illuminate\Support\Facades\Auth::createUserProvider($config['provider']),$app['session.store'],
                rehashOnLogin:$app['config']->get('hashing.rehash_on_login',true),
                timeboxDuration:$app['config']->get('auth.timebox_duration',200000),hashKey:$app['config']->get('app.key'));
            $guard->setCookieJar($app['cookie']); $guard->setDispatcher($app['events']);
            $guard->setRequest($app->refresh('request',$guard,'setRequest'));
            return $guard;
        });
        foreach (['reset-request' => 6, 'reset-redeem' => 12, 'verify-send' => 6, 'verify-redeem' => 6,
            'confirm-password' => 12, 'change-password' => 12, 'admin-password' => 6, 'force-password' => 6,
            'account-action' => 12, 'profile-change' => 20, 'login-source' => 120] as $name => $maximum) {
            \Illuminate\Support\Facades\RateLimiter::for($name, function ($request) use ($name, $maximum) {
                $maximum = max(1, (int) config('account_security.limits.'.$name, $maximum));
                $identity = $request->user()?->id ?? hash_hmac('sha256', (string) $request->ip(), config('app.key'));
                $respond = fn ($request, $headers) => $request->expectsJson()
                        ? response()->json(['message' => 'Túl sok kérés. Próbáld újra egy perc múlva.'], 429, $headers)
                        : response()->view('auth.rate-limited', ['message' => 'Túl sok kérés. Próbáld újra egy perc múlva.'], 429, $headers)->header('Cache-Control', 'private, no-store');
                if ($name === 'reset-request') {
                    $key = hash_hmac('sha256', \Illuminate\Support\Str::lower(trim(is_string($request->input('email')) ? $request->input('email') : '')), config('app.key'));
                    return [
                        \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1, (int) config('account_security.limits.recovery_source', 60)))->by('recovery-source:'.$identity)->response($respond),
                        \Illuminate\Cache\RateLimiting\Limit::perMinute($maximum)->by('recovery-email:'.$key)->response($respond),
                        \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1, (int) config('account_security.limits.recovery_global', 300)))->by('recovery-global')->response($respond),
                    ];
                }
                $limit = \Illuminate\Cache\RateLimiting\Limit::perMinute($maximum)->by($name.':'.$identity)->response($respond);
                return $name === 'login-source'
                    ? [$limit, \Illuminate\Cache\RateLimiting\Limit::perMinute(max(1, (int) config('account_security.login_global', 1000)))->by('login-global')->response($respond)]
                    : $limit;
            });
        }
        \Illuminate\Support\Facades\View::composer('*', function ($view) {
            if ($access = \App\Support\BusinessReadAccess::current()) {
                foreach ($view->getData() as $key => $value) $view->with($key, \App\Support\BusinessReadProjection::data($value, $access));
                $view->with('readAccess', $access);
            }
        });
        \Illuminate\Support\Facades\Gate::define('manage-master-data', fn ($user) => app(\App\Policies\BusinessWritePolicy::class)->master($user));
        \Illuminate\Support\Facades\Gate::define('configure-warehouse', fn ($user, $warehouse) => app(\App\Policies\BusinessWritePolicy::class)->configuration($user, (int) ($warehouse instanceof \Illuminate\Database\Eloquent\Model ? $warehouse->getKey() : $warehouse)));
        \Illuminate\Support\Facades\Gate::define('receive-stock', fn ($user, $warehouse) => app(\App\Policies\BusinessWritePolicy::class)->capability($user, 'receive', (int) $warehouse));
        \Illuminate\Support\Facades\Gate::define('quality-stock', fn ($user, $warehouse) => app(\App\Policies\BusinessWritePolicy::class)->capability($user, 'supervise', (int) $warehouse));
        \Illuminate\Support\Facades\Gate::define('return-stock', fn ($user, $movement) => app(\App\Policies\BusinessWritePolicy::class)->capability($user, $movement->type === 'out' ? 'receive' : 'pick', (int) $movement->warehouse_id));
        \Illuminate\Pagination\Paginator::useTailwind();

        ResetPassword::toMailUsing(function ($user, string $token): MailMessage {
            $url = \App\Support\AuthOrigin::url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false));
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return \App\Support\SecurityMessage::mail('password_reset', $url, (int) $minutes);
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put(EnsureActiveSession::VERSION_KEY, (int) $event->user->access_version);
            }
        });
    }
}
