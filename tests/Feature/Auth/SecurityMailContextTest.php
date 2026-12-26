<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use App\Services\{UserAccess,AccountActions,PasswordLinks};
use App\Notifications\AccountActionLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Notification};
use Tests\TestCase;
final class SecurityMailContextTest extends TestCase {
 use RefreshDatabase;
 public function test_recovery_mail_can_be_created_by_console_without_a_web_route_collection(): void {
  $router=app('router');$routes=$router->getRoutes();
  try {
   $router->setRoutes(new \Illuminate\Routing\RouteCollection());
   $mail=\App\Support\SecurityMessage::mail('invite','https://example.test/action/synthetic',60,'initial');
   $this->assertSame(\App\Support\AuthOrigin::url('/forgot-password'),$mail->viewData['recovery']['url']);
   foreach(['html','text'] as $type) $this->assertStringContainsString('Lejárt a hivatkozás?',view($mail->view[$type],$mail->viewData)->render());
  } finally { $router->setRoutes($routes); }
 }
 public function test_expired_link_help_is_purpose_specific_trusted_and_contains_no_token_or_identity(): void {
  config(['app.url'=>'https://trusted.example.test']);
  foreach(['invite','forced_password','password_reset','admin_password','verify','email_change'] as $purpose) {
   foreach(['initial','continuation'] as $context) {
    $mail=\App\Support\SecurityMessage::mail($purpose,'https://trusted.example.test/action/synthetic-test-token',60,$context);
    $help=$mail->viewData['recovery'];
    $this->assertSame('trusted.example.test',parse_url($help['url'],PHP_URL_HOST));
    $this->assertNull(parse_url($help['url'],PHP_URL_QUERY));
    $this->assertStringNotContainsString('synthetic-test-token',$help['url']);
    $path=match($purpose){'verify'=>'/login','email_change'=>'/profile',default=>'/forgot-password'};
    $this->assertSame($path,parse_url($help['url'],PHP_URL_PATH));
    foreach(['html','text'] as $type) {
     $body=view($mail->view[$type],$mail->viewData)->render();
     $this->assertStringContainsString('Lejárt a hivatkozás?',$body);
     $this->assertStringContainsString($help['url'],$body);
     $this->assertStringContainsString('60 percig',$body);
     $this->assertStringContainsString($mail->viewData['url'],$body);
     $this->assertStringContainsString('rendszergazd',$body);
    }
   }
  }
 }
 private function assertMail(string $title,string $purpose): void {
  Notification::assertSentOnDemand(AccountActionLink::class,function($notification)use($title){
   $mail=$notification->toMail(null);$this->assertSame($title.' – Készletkezelő',$mail->subject);
   foreach(['html','text'] as $type){$body=view($mail->view[$type],$mail->viewData)->render();$this->assertStringContainsString($title,$body);$this->assertStringContainsString('60 percig',$body);$this->assertStringNotContainsString('Laravel',$body);}
   return true;
  });
  $this->assertSame($purpose,DB::table('account_actions')->latest('id')->value('purpose'));
 }
 public function test_new_invitation_admin_resend_and_public_continuation_use_server_context(): void {
  Notification::fake();$admin=User::factory()->create(['role'=>'admin']);
  $this->actingAs($admin)->post('/users',['name'=>'Meghívó próba','email'=>'context-invite@example.test','role'=>'worker','password_delivery'=>'link','context'=>'continuation','memberships'=>[]])->assertRedirect();
  $user=User::where('email','context-invite@example.test')->sole();$this->assertMail('Új fiók aktiválása','invite');
  Notification::fake();app(UserAccess::class)->sendPasswordLink($admin,$user,$user->fresh()->lock_version);$this->assertMail('Fiókaktiválás folytatása','invite');
  Notification::fake();DB::table('account_actions')->whereNull('consumed_at')->update(['expires_at'=>now()->subMinute()]);
  DB::transaction(fn()=>app(PasswordLinks::class)->requestPublic($user->fresh()));$this->assertMail('Fiókaktiválás folytatása','invite');
 }
 public function test_new_force_and_both_resends_keep_the_forced_purpose(): void {
  Notification::fake();$admin=User::factory()->create(['role'=>'admin']);$target=User::factory()->create();
  app(UserAccess::class)->forcePassword($admin,$target,$target->fresh()->lock_version,'compromised');$this->assertMail('Kötelező biztonsági jelszóváltoztatás','forced_password');
  Notification::fake();app(UserAccess::class)->sendPasswordLink($admin,$target,$target->fresh()->lock_version);$this->assertMail('Biztonsági jelszóbeállítás folytatása','forced_password');
  Notification::fake();DB::table('account_actions')->whereNull('consumed_at')->update(['expires_at'=>now()->subMinute()]);
  DB::transaction(fn()=>app(PasswordLinks::class)->requestPublic($target->fresh()));$this->assertMail('Biztonsági jelszóbeállítás folytatása','forced_password');
  $this->assertSame(1,$target->accessEvents()->where('action','force_password')->count());
 }
 public function test_verification_and_email_change_use_their_own_purpose(): void {
  Notification::fake();$user=User::factory()->create();DB::transaction(fn()=>app(AccountActions::class)->issue($user,'verify'));$this->assertMail('E-mail-cím megerősítése','verify');
  Notification::fake();DB::transaction(fn()=>app(AccountActions::class)->issue($user,'email_change','new-context@example.test'));$this->assertMail('Új e-mail-cím megerősítése','email_change');
 }
 public function test_broker_reset_and_admin_help_reuse_the_common_html_and_text_template(): void {
  Notification::fake();$admin=User::factory()->create(['role'=>'admin']);$user=User::factory()->create();
  DB::transaction(fn()=>app(PasswordLinks::class)->send($user->fresh()));
  Notification::assertSentTo($user,\Illuminate\Auth\Notifications\ResetPassword::class,function($mail)use($user){$message=$mail->toMail($user);$this->assertSame('Jelszó visszaállítása – Készletkezelő',$message->subject);foreach(['html','text'] as $type)$this->assertStringContainsString('Jelszó visszaállítása',view($message->view[$type],$message->viewData)->render());return true;});
  Notification::fake();$second=User::factory()->create();app(UserAccess::class)->sendPasswordLink($admin,$second,$second->fresh()->lock_version);
  Notification::assertSentOnDemand(AccountActionLink::class,function($mail){$message=$mail->toMail(null);$this->assertSame('Jelszóbeállító hivatkozás – Készletkezelő',$message->subject);return true;});
 }
}
