<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MfaState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProfileVisualTest extends TestCase
{
    use RefreshDatabase;
    private function document(string $html): \DOMXPath
    {
        $dom=new \DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html); return new \DOMXPath($dom);
    }
    public static function counts(): array { return array_map(fn($count)=>[$count], [10,9,6,4,3,2,1,0]); }

    #[DataProvider('counts')]
    public function test_code_stock_is_exact_accessible_and_contains_no_code_values(int $remaining): void
    {
        $user=User::factory()->create(['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now(),'mfa_version'=>1]);
        $this->actingAs($user)->get(route('mfa.setup')); MfaState::prove(request(),$user); session()->save();
        for($index=0;$index<10;$index++) DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>1,'code_hash'=>hash('sha256','dummy-'.$index),'used_at'=>$index<$remaining?null:now()]);
        DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>0,'code_hash'=>hash('sha256','old-version')]);
        $response=$this->get(route('profile.security')); $this->assertSame(200,$response->status()); $html=$response->getContent(); $xpath=$this->document($html);
        $meter=$xpath->query('//*[@data-code-stock]')->item(0);
        $this->assertSame((string)$remaining,$meter->getAttribute('aria-valuenow'));
        $this->assertSame('10',$meter->getAttribute('aria-valuemax'));
        $this->assertSame($remaining.' megmaradt helyreállítási kód a 10-ből.',$meter->getAttribute('aria-valuetext'));
        $this->assertSame($remaining,$xpath->query('//*[@data-code-stock]//*[@data-filled="true"]')->length);
        $this->assertSame(10,$xpath->query('//*[@data-code-stock]//*[@data-filled]')->length);
        $this->assertSame($remaining===0?'empty':($remaining<=3?'low':'normal'),$xpath->query('//*[@data-code-stock]//*[@data-level]')->item(0)->getAttribute('data-level'));
        $this->assertFalse(str_contains($html,$user->mfa_secret));
        $this->assertFalse(str_contains($html,hash('sha256','dummy-0')));
        $this->assertTrue(str_contains($html,$remaining===0?'Nincs megmaradt helyreállítási kód.':($remaining<=3?'Kevés helyreállítási kód maradt.':'A korábbi kódokat nem tudjuk újra megmutatni.')));
    }

    public function test_account_summary_uses_saved_own_data_and_shared_role_labels(): void
    {
        foreach(User::ROLES as $role=>$label){
            $user=User::factory()->create(['role'=>$role,'name'=>'Árvíztűrő Munkatárs']);
            $response=$this->actingAs($user)->get(route('profile.edit')); $this->assertSame(200,$response->status()); $xpath=$this->document($response->getContent());
            $this->assertSame($user->name,trim($xpath->query('//*[@data-profile-saved-name]')->item(0)->textContent));
            $this->assertSame($user->email,trim($xpath->query('//*[@data-profile-saved-email]')->item(0)->textContent));
            $this->assertSame($label,trim($xpath->query('//*[@data-profile-role]')->item(0)->textContent));
            $this->assertSame(1,$xpath->query('//*[@data-profile-account]//*[@data-profile-inactivation]')->length);
            $this->assertSame(1,substr_count($response->getContent(),'A fiók inaktiválását a rendszergazdától kérheted.'));
            $this->assertSame(0,$xpath->query('//*[@id="profile-management-title"]')->length);
            $this->assertSame(0,$xpath->query('//*[@data-profile-inactivation]//button | //*[@data-profile-inactivation]//a | //*[@data-profile-inactivation]//form')->length);
        }
    }

    public function test_invalid_name_or_email_is_not_rendered_as_saved_summary_and_success_is_fresh(): void
    {
        $user=User::factory()->create(['name'=>'Mentett név']);
        $this->actingAs($user)->from(route('profile.edit'))->patch(route('profile.update'),['name'=>'Még nem mentett név','email'=>'invalid'])->assertSessionHasErrors('email');
        $xpath=$this->document($this->get(route('profile.edit'))->getContent());
        $this->assertSame('Mentett név',trim($xpath->query('//*[@data-profile-saved-name]')->item(0)->textContent));
        $this->patch(route('profile.update'),['name'=>'Új mentett név','email'=>$user->email])->assertRedirect(route('profile.edit'));
        $xpath=$this->document($this->get(route('profile.edit'))->getContent());
        $this->assertSame('Új mentett név',trim($xpath->query('//*[@data-profile-saved-name]')->item(0)->textContent));
    }

    public function test_unverified_summary_and_pending_email_remain_distinct_from_current_address(): void
    {
        config(['account_security.email_policy'=>'transition']);
        $user=User::factory()->create(['email_verified_at'=>null,'email_verification_required'=>false]);
        $html=$this->actingAs($user)->get(route('profile.edit'))->getContent();
        $this->assertTrue(str_contains($html,'Nincs hitelesítve'));
        app(\App\Services\AccountActions::class)->issue($user,'email_change','pending@example.test');
        $xpath=$this->document($this->get(route('profile.edit'))->getContent());
        $this->assertSame($user->email,trim($xpath->query('//*[@data-profile-saved-email]')->item(0)->textContent));
        $this->assertTrue(str_contains($xpath->document->textContent,'pending@example.test'));
    }

    public function test_summary_badges_follow_shared_account_and_mfa_states(): void
    {
        // Component-level cases also cover states whose accounts cannot pass the profile access gates.
        $cases=[
            [[], 'bg-green-50','bg-green-50','bg-gray-100'],
            [['deactivated_at'=>now()], 'bg-amber-50','bg-green-50','bg-gray-100'],
            [['email_verified_at'=>null,'email_verification_required'=>true], 'bg-amber-50','bg-amber-50','bg-gray-100'],
            [['mfa_secret'=>\OTPHP\TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()], 'bg-green-50','bg-green-50','bg-green-50'],
            [['mfa_recovery_required'=>true], 'bg-amber-50','bg-green-50','bg-amber-50'],
        ];
        foreach($cases as [$attributes,$accountTone,$emailTone,$mfaTone]){
            $current=User::factory()->create($attributes)->fresh();
            $html=\Illuminate\Support\Facades\Blade::render('<x-profile-account-summary :user="$user" />',['user'=>$current]);
            $xpath=$this->document($html);
            foreach(['account'=>$accountTone,'email'=>$emailTone,'mfa'=>$mfaTone] as $key=>$tone) $this->assertTrue(str_contains($xpath->query('//*[@data-profile-'.$key.'-state]')->item(0)->getAttribute('class'),$tone));
            $this->assertSame(\App\Support\AccountState::label($current),trim($xpath->query('//*[@data-profile-account-state]')->item(0)->textContent));
            $this->assertSame(MfaState::label($current),trim($xpath->query('//*[@data-profile-mfa-state]')->item(0)->textContent));
        }
    }

    public function test_password_guide_uses_the_existing_policy_and_keeps_dynamic_feedback_on_the_form(): void
    {
        $html=$this->actingAs(User::factory()->create())->get(route('profile.password'))->getContent(); $xpath=$this->document($html);
        $guide=$xpath->query('//*[@aria-labelledby="profile-password-guide"]')->item(0);
        $this->assertStringContainsString('Legalább '.\App\Support\PasswordPolicy::MIN.' karaktert',$guide->textContent);
        $this->assertSame(1,$xpath->query('//*[@data-profile-form]//*[@data-password-strength]')->length);
        $this->assertSame(0,$xpath->query('//*[@aria-labelledby="profile-password-guide"]//*[@data-password-strength]')->length);
    }
}
