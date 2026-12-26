<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Notification,Hash};
use Tests\TestCase;
final class PasswordPolicyTest extends TestCase {
 use RefreshDatabase;
 public function test_public_client_list_matches_all_server_entries_and_is_rejected_by_final_policy(): void {
  $data=json_decode(file_get_contents(resource_path('security/password-client-data.json')),true,flags:JSON_THROW_ON_ERROR);
  $hashes=array_map(fn($word)=>hash('sha256',$word),$data['words']);sort($hashes);
  $this->assertSame(\App\Support\PasswordBlocklist::SHA256,hash('sha256',implode("\n",$hashes)."\n"));
  $this->assertSame(70,count($data['words']));
  foreach($data['words'] as $word) $this->assertTrue(app(\App\Support\PasswordBlocklist::class)->rejects($word),'Public-list parity failed.');
 }
 public function test_server_failure_preserves_only_non_secret_creation_input(): void {
  Notification::fake();$admin=User::factory()->create(['role'=>'admin']);
  $this->actingAs($admin)->from('/users/create')->post('/users',['name'=>'Megőrzött név','email'=>'retained@example.test','role'=>'worker','password_delivery'=>'temporary','password'=>'123456789012345','password_confirmation'=>'123456789012345','memberships'=>[]])
   ->assertSessionHasErrors('password')->assertSessionHasInput('name','Megőrzött név')->assertSessionHasInput('email','retained@example.test');
  $this->assertNull(session('_old_input.password'));$this->assertNull(session('_old_input.password_confirmation'));
  $this->assertDatabaseMissing('users',['email'=>'retained@example.test']);
 }
 public function test_admin_temporary_password_below_fifteen_is_rejected_on_the_existing_http_route(): void {
  Notification::fake(); $admin=User::factory()->create(['role'=>'admin']);
  $candidate='short-test-123';
  $this->actingAs($admin)->post('/users',['name'=>'Policy próba','email'=>'policy-short@example.test','role'=>'worker','password_delivery'=>'temporary','password'=>$candidate,'password_confirmation'=>$candidate,'memberships'=>[]])->assertSessionHasErrors('password');
  $this->assertDatabaseMissing('users',['email'=>'policy-short@example.test']);
  $this->assertNull(session('_old_input.password')); Notification::assertNothingSent();
 }
 public function test_link_mode_ignores_injected_password_and_still_requires_activation(): void {
  Notification::fake(); $admin=User::factory()->create(['role'=>'admin']);
  $this->actingAs($admin)->post('/users',['name'=>'Policy próba','email'=>'policy-link@example.test','role'=>'worker','password_delivery'=>'link','password'=>'short','password_confirmation'=>'short','memberships'=>[]])->assertRedirect(route('users.index'));
  $user=User::where('email','policy-link@example.test')->sole();
  $this->assertTrue($user->password_change_required); $this->assertNull($user->email_verified_at);
  $this->assertFalse(Hash::check('short',$user->password));
 }
 public function test_unicode_boundaries_spaces_and_whole_value_checks_use_code_points(): void {
  $valid15=mb_substr('egyedi jelmondat',0,15); $this->assertSame(15,mb_strlen($valid15));
  $long=str_repeat('😀',1020).'x áz';
  foreach([[$valid15,true],[mb_substr($valid15,0,14),false],[$long,true],[$long.'x',false],['  egy saját hosszú jelmondat  ',true],['árvíz tükör körte',true],[str_repeat('😀',14),false]] as [$value,$expected]) {
   $validator=\Illuminate\Support\Facades\Validator::make(['password'=>$value],['password'=>\App\Support\PasswordPolicy::rules(false)]);
   $this->assertSame($expected,$validator->passes(),'Unicode length/policy outcome differs.');
  }
  $this->assertTrue(\Illuminate\Support\Facades\Validator::make(['password'=>'a kertben alszik a macska'],['password'=>\App\Support\PasswordPolicy::rules(false)])->passes());
 }
 public function test_whole_password_blocklist_does_not_reject_an_embedded_word(): void {
  foreach(['password123456789','készletkezelő2026','1234567890123456789','abababababababab','qwertyuiopasdfghjkl'] as $value) {
   $v=\Illuminate\Support\Facades\Validator::make(['password'=>$value],['password'=>\App\Support\PasswordPolicy::rules(false)]);
   $this->assertTrue($v->fails());
   $this->assertStringContainsString('túl gyakori',$v->errors()->first('password'));
  }
  $this->assertTrue(\Illuminate\Support\Facades\Validator::make(['password'=>'a password szó szerepel egy hosszú egyedi mondatban'],['password'=>\App\Support\PasswordPolicy::rules(false)])->passes());
 }
 public function test_missing_and_corrupt_list_fail_new_passwords_but_legacy_login_still_works(): void {
  $path=tempnam(sys_get_temp_dir(),'inventory-policy-');
  try {
   file_put_contents($path,'invalid-checksum');
   foreach([$path,$path.'-missing'] as $file) {
    app()->instance(\App\Support\PasswordBlocklist::class,new \App\Support\PasswordBlocklist($file));
    $v=\Illuminate\Support\Facades\Validator::make(['password'=>'egy új hosszú egyedi jelmondat'],['password'=>\App\Support\PasswordPolicy::rules(false)]);
    $this->assertTrue($v->fails());$this->assertStringContainsString('jelenleg nem érhető el',$v->errors()->first('password'));
    $user=User::factory()->create(['password'=>Hash::make('short')]);
    $this->post('/login',['email'=>$user->email,'password'=>'short'])->assertRedirect(route('dashboard'));$this->post('/logout');
   }
  } finally {unlink($path);}
 }
 public function test_spaces_and_unicode_normalization_are_preserved_by_the_actual_http_password_update(): void {
  $user=User::factory()->create();$password='  árvíztűrő egyedi jelmondat  ';
  $this->actingAs($user)->put('/password',['current_password'=>'password','password'=>$password,'password_confirmation'=>$password])->assertSessionHasNoErrors();
  $this->assertTrue(Hash::check($password,$user->fresh()->password));
  $this->assertFalse(Hash::check(trim($password),$user->fresh()->password));
  $decomposed=\Normalizer::normalize($password,\Normalizer::FORM_D);
  $this->assertFalse(Hash::check($decomposed,$user->fresh()->password));
  $this->assertSame('argon2id',password_get_info($user->fresh()->password)['algoName']);
 }
 public function test_weak_token_submission_does_not_consume_or_revoke_the_link(): void {
  Notification::fake();$user=User::factory()->unverified()->create(['password_change_required'=>true]);
  \Illuminate\Support\Facades\DB::transaction(fn()=>app(\App\Services\AccountActions::class)->issue($user,'invite'));
  $token=null; Notification::assertSentOnDemand(\App\Notifications\AccountActionLink::class,function($mail)use(&$token){$token=basename(parse_url($mail->toMail(null)->actionUrl,PHP_URL_PATH));return true;});
  $this->post('/fiokmuvelet/'.$token,['password'=>'aaaaaaaaaaaaaaaa','password_confirmation'=>'aaaaaaaaaaaaaaaa'])->assertSessionHasErrors('password');
  $this->assertNull(\Illuminate\Support\Facades\DB::table('account_actions')->sole()->consumed_at);
  $this->post('/fiokmuvelet/'.$token,['password'=>'egy egyedi hosszú kerti jelmondat','password_confirmation'=>'egy egyedi hosszú kerti jelmondat'])->assertRedirect(route('login'));
 }
 public function test_broker_profile_and_service_paths_reject_weak_new_secrets(): void {
  Notification::fake();$user=User::factory()->create();
  $this->post('/forgot-password',['email'=>$user->email]);
  $token=null; Notification::assertSentTo($user,\Illuminate\Auth\Notifications\ResetPassword::class,function($mail)use(&$token){$token=$mail->token;return true;});
  $this->post('/reset-password',['email'=>$user->email,'token'=>$token,'password'=>'aaaaaaaaaaaaaaaa','password_confirmation'=>'aaaaaaaaaaaaaaaa'])->assertSessionHasErrors('password');
  $this->actingAs($user)->put('/password',['current_password'=>'password','password'=>'aaaaaaaaaaaaaaaa','password_confirmation'=>'aaaaaaaaaaaaaaaa'])->assertSessionHasErrors('password',errorBag:'updatePassword');
  $this->putJson('/password',['current_password'=>['bad'],'password'=>'egy másik hosszú egyedi jelmondat','password_confirmation'=>'egy másik hosszú egyedi jelmondat'])->assertUnprocessable();
  $this->assertTrue(Hash::check('password',$user->fresh()->password));
 }
 public function test_legacy_bcrypt_long_suffixes_are_not_silently_rehashed_but_short_credentials_are(): void {
  $prefix=str_repeat('a',72); $hash=password_hash($prefix,PASSWORD_BCRYPT,['cost'=>4]);
  $user=User::factory()->create(); \Illuminate\Support\Facades\DB::table('users')->where('id',$user->id)->update(['password'=>$hash]);
  $this->post('/login',['email'=>$user->email,'password'=>$prefix.'-first'])->assertRedirect(route('dashboard'));
  $this->assertSame($hash,$user->fresh()->password);$this->post('/logout');
  $this->post('/login',['email'=>$user->email,'password'=>$prefix.'-other'])->assertRedirect(route('dashboard'));
  $this->assertSame($hash,$user->fresh()->password);$this->post('/logout');
  $short=User::factory()->create(); \Illuminate\Support\Facades\DB::table('users')->where('id',$short->id)->update(['password'=>password_hash('short',PASSWORD_BCRYPT,['cost'=>4])]);
  $this->post('/login',['email'=>$short->email,'password'=>'short'])->assertRedirect(route('dashboard'));
  $this->assertSame('argon2id',password_get_info($short->fresh()->password)['algoName']);
 }
 public function test_cli_bootstrap_uses_the_same_weak_password_policy(): void {
  $this->artisan('inventory:create-admin',['name'=>'Policy admin','email'=>'policy-admin@example.test'])->expectsQuestion('Az adminisztrátor jelszava','aaaaaaaaaaaaaaaa')->expectsQuestion('Jelszó megerősítése','aaaaaaaaaaaaaaaa')->assertExitCode(1);
  $this->assertDatabaseCount('users',0);
  $this->artisan('inventory:password-policy-check')->assertExitCode(0);
 }
 public function test_current_password_fields_do_not_advertise_new_password_requirements(): void {
  $this->get('/login')->assertDontSee('data-password-requirements',false)->assertSee('data-password-field',false);
  $user=User::factory()->create(['role'=>'admin']);
  $this->actingAs($user)->get('/confirm-password')->assertDontSee('data-password-requirements',false);
  $this->get('/users/create')->assertSee('data-password-requirements',false)->assertSee('Jelszó generálása')->assertSee('E-mailes aktiválás – ajánlott');
 }
 public function test_email_context_changes_copy_without_changing_token_purpose(): void {
  foreach(['invite','forced_password'] as $purpose) {
   $first=\App\Support\SecurityMessage::mail($purpose,'http://localhost/test-only-link',60,'initial');
   $continuation=\App\Support\SecurityMessage::mail($purpose,'http://localhost/test-only-link',60,'continuation');
   $this->assertNotSame($first->subject,$continuation->subject);
   $this->assertStringContainsString('folytatása',$continuation->subject);
   foreach([$first,$continuation] as $mail) foreach(['html','text'] as $view) {
    $rendered=view($mail->view[$view],$mail->viewData)->render();
    $this->assertStringContainsString('60 percig',$rendered);$this->assertStringNotContainsString('Laravel',$rendered);
   }
  }
 }

 public function test_forced_password_validation_uses_the_same_rule_without_consuming_the_token(): void {
  Notification::fake();$user=User::factory()->create(['password_reset_required'=>true,'password_change_required'=>true]);
  \Illuminate\Support\Facades\DB::transaction(fn()=>app(\App\Services\AccountActions::class)->issue($user,'forced_password'));
  $token=null;Notification::assertSentOnDemand(\App\Notifications\AccountActionLink::class,function($mail)use(&$token){$token=basename(parse_url($mail->toMail(null)->actionUrl,PHP_URL_PATH));return true;});
  $this->post('/fiokmuvelet/'.$token,['password'=>'aaaaaaaaaaaaaaaa','password_confirmation'=>'aaaaaaaaaaaaaaaa'])->assertSessionHasErrors('password');
  $this->assertTrue($user->fresh()->password_reset_required);$this->assertNull(\Illuminate\Support\Facades\DB::table('account_actions')->sole()->consumed_at);
 }
 public function test_hash_looking_plaintext_is_still_hashed_as_the_complete_new_password(): void {
  $user=User::factory()->create();$candidate=Hash::make('a test-only internal value');
  $this->actingAs($user)->put('/password',['current_password'=>'password','password'=>$candidate,'password_confirmation'=>$candidate])->assertSessionHasNoErrors();
  $this->assertNotSame($candidate,$user->fresh()->password);$this->assertTrue(Hash::check($candidate,$user->fresh()->password));
 }
 public function test_comparison_nfc_does_not_change_storage_but_catches_decomposed_obvious_defaults(): void {
  $candidate=\Normalizer::normalize('készletkezelő2026',\Normalizer::FORM_D);
  $v=\Illuminate\Support\Facades\Validator::make(['password'=>$candidate],['password'=>\App\Support\PasswordPolicy::rules(false)]);
  $this->assertTrue($v->fails());
 }
 public function test_cli_accepts_a_valid_new_password_and_never_marks_email_verified(): void {
  $this->artisan('inventory:create-admin',['name'=>'Policy admin','email'=>'policy-admin@example.test'])->expectsQuestion('Az adminisztrátor jelszava','egy egyedi rendszergazdai jelmondat')->expectsQuestion('Jelszó megerősítése','egy egyedi rendszergazdai jelmondat')->assertExitCode(0);
  $user=User::sole();$this->assertNull($user->email_verified_at);$this->assertTrue(Hash::check('egy egyedi rendszergazdai jelmondat',$user->password));
 }

 public function test_verification_resend_never_uses_a_previous_json_endpoint_as_the_browser_target(): void {
  Notification::fake();$user=User::factory()->unverified()->create();
  $this->actingAs($user)->withSession(['_previous.url'=>url('/read-access'),'url.intended'=>'/dashboard'])->post('/email/verification-notification')->assertRedirect(route('verification.notice'));
  $this->assertSame('/dashboard',session('url.intended'));
 }

 public function test_cli_hidden_question_does_not_trim_and_cli_keeps_leading_and_trailing_spaces(): void {
  $question=\App\Support\PasswordPolicy::secretQuestion('Jelszó');$this->assertFalse($question->isTrimmable());$this->assertTrue($question->isHidden());$this->assertFalse($question->isHiddenFallback());
  $candidate='  egy egyedi parancssori jelmondat  ';
  $this->artisan('inventory:create-admin',['name'=>'Policy admin','email'=>'policy-spaces@example.test'])->expectsQuestion('Az adminisztrátor jelszava',$candidate)->expectsQuestion('Jelszó megerősítése',$candidate)->assertExitCode(0);
  $this->assertTrue(Hash::check($candidate,User::sole()->password));$this->assertFalse(Hash::check(trim($candidate),User::sole()->password));
 }

}
