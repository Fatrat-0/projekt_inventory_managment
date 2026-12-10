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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
            $url = rtrim(config('app.url'), '/')
                .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false);
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject('Jelszóbeállítás a Készletkezelőben')
                ->greeting('Üdvözlünk!')
                ->line('Saját jelszavadat az alábbi hivatkozáson állíthatod be.')
                ->action('Jelszó beállítása', $url)
                ->line('A hivatkozás egyszer használható, és '.$minutes.' percig érvényes.')
                ->salutation('Készletkezelő');
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put(EnsureActiveSession::VERSION_KEY, (int) $event->user->access_version);
            }
        });
    }
}
