<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
class SessionRestorationTest extends TestCase
{
    use RefreshDatabase;
    public function test_remember_cookie_with_missing_session_and_revoked_account_reaches_login(): void
    {
        $u=User::factory()->create(['role'=>'admin','remember_token'=>'isolated-test-token']);
        $guard=Auth::guard('web');$name=$guard->getRecallerName();
        $value=$u->id.'|'.$u->remember_token.'|'.$guard->hashPasswordForCookie($u->password);
        User::whereKey($u->id)->update(['deactivated_at'=>now()]);Auth::forgetGuards();
        $this->withCookie($name,$value)->followingRedirects()->get('/stock/statistics')->assertOk()->assertSee('Bejelentkezés');
    }
    public function test_old_remember_cookie_cannot_restore_an_active_versioned_account(): void
    {
        $u=User::factory()->create(['role'=>'admin','remember_token'=>'isolated-test-token','access_version'=>3]);
        $g=Auth::guard('web');$name=$g->getRecallerName();$value=$u->id.'|'.$u->remember_token.'|'.$g->hashPasswordForCookie($u->password);Auth::forgetGuards();
        $this->withCookie($name,$value)->get('/stock/statistics')->assertRedirect(route('login'));
    }
    public function test_expired_session_redirects_to_login_and_returns_to_original_query(): void
    {
        $u=User::factory()->create(['role'=>'admin']);
        $this->get('/stock/statistics?metric=physical')->assertRedirect(route('login'));
        $this->post('/login',['email'=>$u->email,'password'=>'password'])->assertRedirect('/stock/statistics?metric=physical');
    }
    public function test_guest_navigation_and_json_use_distinct_finite_responses(): void
    {
        foreach(['/dashboard','/stock','/stock/statistics','/stock/shortages','/products/statistics','/products/abc','/categories/statistics','/warehouses/statistics','/partners/statistics','/users','/raktari-feladatok','/atmozgatasok','/profile','/riportok/termekstatisztika.pdf'] as $url){$this->get($url)->assertRedirect(route('login'));$this->getJson($url)->assertUnauthorized();}
        $this->get('/login')->assertOk()->assertDontSee('A munkameneted lejárt.');
    }
    public static function databaseStates(): array { return [['valid'],['expired'],['missing']]; }
    #[\PHPUnit\Framework\Attributes\DataProvider('databaseStates')]
    public function test_database_sessions_remain_valid_or_expire_without_a_redirect_loop(string $state): void
    {
        config(['session.driver'=>'database']);app('session')->forgetDrivers();app()->forgetInstance('session.store');Auth::forgetGuards();
        $u=User::factory()->create(['role'=>'admin']);$id=\Illuminate\Support\Str::random(40);
        if($state!=='missing')\Illuminate\Support\Facades\DB::table('sessions')->insert(['id'=>$id,'user_id'=>$u->id,'payload'=>base64_encode(serialize([Auth::guard('web')->getName()=>$u->id,'account_access_version'=>0,'_token'=>\Illuminate\Support\Str::random(40)])),'last_activity'=>time()-($state==='expired'?86400:0)]);
        $response=$this->withCookie(config('session.cookie'),$id)->get('/stock/statistics?metric=physical');
        // A legacy payload is not an authenticated registry admission, even while its storage TTL is valid.
        $response->assertRedirect(route('login'));
    }
}
