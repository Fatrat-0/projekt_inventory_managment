<?php

namespace App\Services;

use App\Models\{AuthSession, User};
use App\Support\{AccountState, MfaState, SessionMetadata, SessionTimeouts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Lock order: users (existing actor lock), then auth_sessions. Never recreate an unknown binding. */
final class SessionRegistry
{
    public const KEY='auth_session_reference';
    public const REASONS=['logout','user_request','all_sessions','password_changed','password_reset','forced_password',
        'mfa_enabled','mfa_replaced','mfa_disabled','mfa_codes_regenerated','mfa_recovery','account_deactivated',
        'permissions_changed','email_verified','email_changed','security_change','expired','idle_timeout','absolute_timeout','mfa_timeout'];

    public function digest(#[\SensitiveParameter] string $id): string
    {
        return hash_hmac('sha256','auth-session:'.$id,(string)config('app.key'));
    }

    /** Only after actual credential verification; restricted accounts remain restricted. */
    public function admit(Request $request, User $expected, string $method='unknown', bool $pendingMfa=false): AuthSession
    {
        abort_unless(in_array($method,['password','password_totp','password_recovery','unknown'],true),500);
        return DB::transaction(function()use($request,$expected,$method,$pendingMfa){
            $user=User::whereKey($expected->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive() && (int)$user->access_version===(int)$expected->access_version,403,'A hozzáférés megváltozott. Jelentkezz be újra.');
            $full=!$pendingMfa&&AccountState::usable($user)&&MfaState::valid($request,$user);
            $session=AuthSession::create([
                'id'=>(string)Str::uuid(),'user_id'=>$user->id,'binding_digest'=>$this->digest($request->session()->getId()),
                'access_version'=>$user->access_version,'state'=>$pendingMfa?'mfa_pending':($full?'authenticated':'restricted'),'auth_method'=>$method,
                'login_at'=>$method==='unknown'?null:now(),'authenticated_at'=>$full?now():null,
                'mfa_at'=>in_array($method,['password_totp','password_recovery'],true)?now():null,
                'mfa_version'=>$full?(int)$user->mfa_version:null,'mfa_policy'=>$full?MfaState::policy():null,
                'last_seen_at'=>now(),'last_activity_at'=>now(),'expires_at'=>$this->expiry($pendingMfa),
                ...SessionMetadata::fromRequest($request),
            ]);
            $request->session()->put(self::KEY,$session->id);
            return $session;
        },3);
    }

    public function find(Request $request, User $user, bool $locked=false, ?string $binding=null): ?AuthSession
    {
        $reference=$request->session()->get(self::KEY);
        if(!is_string($reference)||!Str::isUuid($reference)) return null;
        $query=AuthSession::whereKey($reference)->where('user_id',$user->id);
        $session=($locked?$query->sharedLock():$query)->first();
        if(!$session||$session->revoked_at||SessionTimeouts::expiredReason($session,$user)!==null
            ||$session->access_version!==(int)$user->access_version
            ||!hash_equals($session->binding_digest,$this->digest($binding??$request->session()->getId()))) return null;
        return $session;
    }

    public function assertCurrent(Request $request, User $user, bool $locked=false, ?string $binding=null): AuthSession
    {
        $record=$this->find($request,$user,$locked,$binding);
        abort_unless($record,403,'A munkamenet érvényét vesztette. Jelentkezz be újra.');
        return $record;
    }

    /** Rotate a previously verified binding; a revoked/missing row is never restored. */
    public function rotate(Request $request, User $expected, #[\SensitiveParameter] string $previousId, ?string $method=null, bool $pendingMfa=false): void
    {
        DB::transaction(function()use($request,$expected,$previousId,$method,$pendingMfa){
            $user=User::whereKey($expected->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive()&&(int)$user->access_version===(int)$expected->access_version,403,'A hozzáférés megváltozott.');
            $record=$this->assertCurrent($request,$user,true,$previousId);
            $record->binding_digest=$this->digest($request->session()->getId());
            if($method!==null){
                abort_unless(in_array($method,['password','password_totp','password_recovery','unknown'],true),500);
                $record->auth_method=$method;
                if(in_array($method,['password_totp','password_recovery'],true)) $record->mfa_at=now();
            }
            $record->state=$pendingMfa?'mfa_pending':(AccountState::usable($user)&&MfaState::valid($request,$user)?'authenticated':'restricted');
            $record->expires_at=$this->expiry($pendingMfa);
            if($record->state==='authenticated'){
                $record->mfa_version=(int)$user->mfa_version; $record->mfa_policy=MfaState::policy();
                if(MfaState::active($user)) $record->mfa_at=\Illuminate\Support\Carbon::createFromTimestamp($request->session()->get('mfa.proof.at'));
            }
            if($record->state==='authenticated'&&!$record->authenticated_at){$record->authenticated_at=now();$record->last_activity_at=now();}
            $record->save();
        },3);
    }

    private function expiry(bool $pendingMfa=false): \Illuminate\Support\Carbon
    {
        // Storage's existing TTL remains authoritative. Sampling must not shorten it.
        $storage=now()->addMinutes((int)config('session.lifetime',120))->addSeconds(60);
        return $pendingMfa ? $storage->min(now()->addSeconds((int)config('mfa.challenge_seconds'))) : $storage;
    }

    public function touch(Request $request, User $user, ?AuthSession $record=null): void
    {
        $record??=$this->find($request,$user);
        if(!$record||SessionTimeouts::expiredReason($record,$user)!==null)return;
        if($request->routeIs('session-timeout.*')&&$record->state!=='authenticated')return;
        $renew=AccountState::usable($user)&&MfaState::valid($request,$user)
            &&(SessionTimeouts::meaningful($request)||!$record->authenticated_at);
        if($renew){
            DB::transaction(function()use($request,$user,$record){
                // Admission is checked AFTER waiting for both locks. A WHERE
                // timestamp bound before an UPDATE waits is not a fresh clock.
                $fresh=User::whereKey($user->id)->sharedLock()->first();
                if(!$fresh||!$fresh->isActive()||(int)$fresh->access_version!==(int)$user->access_version)return;
                $locked=AuthSession::whereKey($record->id)->where('user_id',$fresh->id)->lockForUpdate()->first();
                if(!$locked||$locked->revoked_at||$locked->access_version!==(int)$fresh->access_version
                    ||!hash_equals($locked->binding_digest,$this->digest($request->session()->getId()))
                    ||SessionTimeouts::expiredReason($locked,$fresh)!==null)return;
                $this->writeTouch($request,$fresh,$locked);
                $record->forceFill($locked->getAttributes());
            },3);
            return;
        }
        $this->writeTouch($request,$user,$record);
    }

    private function writeTouch(Request $request, User $user, AuthSession $record): void
    {
        $full=AccountState::usable($user)&&MfaState::valid($request,$user);
        $meaningful=$full&&SessionTimeouts::meaningful($request);
        $updates=['last_seen_at'=>now()];
        if($full){
            $updates['state']='authenticated'; $updates['mfa_version']=(int)$user->mfa_version; $updates['mfa_policy']=MfaState::policy();
            if(MfaState::active($user)) $updates['mfa_at']=\Illuminate\Support\Carbon::createFromTimestamp($request->session()->get('mfa.proof.at'));
        }
        if($full&&!$record->authenticated_at){$updates['authenticated_at']=now();$meaningful=true;}
        if($meaningful){
            $updates['last_activity_at']=now();
            $candidate=clone $record;$candidate->forceFill($updates);
            $policy=SessionTimeouts::policy($user);
            if(!$policy)return;
            $updates['expires_at']=now()->addSeconds($policy['idle_seconds'])->min($candidate->authenticated_at->addSeconds($policy['absolute_seconds']))->min($this->expiry());
        }
        if($record->last_seen_at->gt(now()->subSeconds(60)))unset($updates['last_seen_at']);
        if(!$updates)return;
        if(SessionTimeouts::expiredReason($record,$user)!==null)return;
        $changed=AuthSession::whereKey($request->session()->get(self::KEY))->where('user_id',$user->id)
            ->where('binding_digest',$this->digest($request->session()->getId()))->whereNull('revoked_at')->where('access_version',$user->access_version)
            ->where('expires_at','>',now())
            ->where('last_activity_at',$record->last_activity_at)->where('authenticated_at',$record->authenticated_at)
            ->where(fn($q)=>$q->where('last_seen_at','<=',now()->subSeconds(60))
                ->when($meaningful,fn($q)=>$q->orWhere('last_activity_at','<',now()))
                ->when($full,fn($q)=>$q->orWhere('state','restricted')))
            ->update($updates);
        if($changed)$record->forceFill($updates);
    }

    /** Caller owns the user's exclusive lock and persists access_version in the SAME transaction. */
    public function revokeAccountLocked(User $user, string $reason='security_change', ?Request $keep=null): int
    {
        $this->reason($reason); $keepId=null;
        if($keep?->hasSession()&&$keep->session()->has(self::KEY)){
            // Version has already been incremented by UserAccess. Validate against its prior value.
            $old=clone $user; $old->access_version=(int)$user->access_version-1;
            $record=$this->assertCurrent($keep,$old,true);
            $keepId=$record->id;
            AuthSession::whereKey($keepId)->update(['access_version'=>$user->access_version]);
        }
        $query=AuthSession::where('user_id',$user->id)->whereNull('revoked_at');
        if($keepId) $query->whereKeyNot($keepId);
        $count=$query->update(['revoked_at'=>now(),'revocation_reason'=>$reason,'state'=>'revoked']);
        $this->event($user,$reason,$count,null);
        return $count;
    }

    public function revokeOwn(Request $request, string $reference, string $reason='user_request'): int
    {
        return $this->ownAction($request,function(User $user)use($reference,$reason){
            $this->reason($reason);
            return $this->revokeRecordLocked($user,$reference,$reason,$user->id);
        });
    }

    /** Trusted server operation only; caller holds this user's exclusive transaction lock. No HTTP endpoint. */
    public function revokeRecordLocked(User $user,string $reference,string $reason,?int $actorId=null): int
    {
        $this->reason($reason); abort_unless(DB::transactionLevel()>0,500);
        $record=AuthSession::whereKey($reference)->where('user_id',$user->id)->lockForUpdate()->first();
        abort_unless($record,404,'A munkamenet nem található.'); if($record->revoked_at)return 0;
        $count=AuthSession::whereKey($reference)->whereNull('revoked_at')->update(['revoked_at'=>now(),'revocation_reason'=>$reason,'state'=>$reason==='logout'?'logged_out':'revoked']);
        $this->event($user,$reason,$count,$reference,$actorId); return $count;
    }

    /** Logout is also permitted during restricted account setup and pending MFA. */
    public function endCurrent(Request $request): void
    {
        $reference=$request->session()->get(self::KEY);
        if(!is_string($reference)) return;
        $hint=AuthSession::whereKey($reference)->where('binding_digest',$this->digest($request->session()->getId()))->first();
        if(!$hint) return;
        DB::transaction(function()use($request,$hint){
            $user=User::whereKey($hint->user_id)->lockForUpdate()->first();
            if(!$user) return;
            $record=$this->find($request,$user,true);
            if(!$record) return;
            $count=AuthSession::whereKey($record->id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'revocation_reason'=>'logout','state'=>'logged_out']);
            $this->event($user,'logout',$count,$record->id,$user->id);
        },3);
    }

    public function revokeOthers(Request $request): int
    {
        return $this->ownAction($request,function(User $user)use($request){
            $record=$this->assertCurrent($request,$user,true);
            $count=AuthSession::where('user_id',$user->id)->whereKeyNot($record->id)->whereNull('revoked_at')
                ->update(['revoked_at'=>now(),'revocation_reason'=>'user_request','state'=>'revoked']);
            $this->event($user,'user_request',$count,null,$user->id); return $count;
        });
    }

    public function revokeAllOwn(Request $request): void
    {
        $this->ownAction($request,function(User $user){ UserAccess::revoke($user,'all_sessions'); $user->save(); });
    }

    /** Profile endpoint: the current session is closed only by ordinary logout. */
    public function revokeOtherConfirmed(Request $request, string $reference, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor='', bool $recovery=false): int
    {
        $reference=strtolower($reference);
        return $this->ownAction($request,function(User $user)use($request,$reference,$password,$factor,$recovery){
            abort_if($reference===strtolower((string)$request->session()->get(self::KEY)),422,'A jelenlegi munkamenetet a Kijelentkezés gombbal zárhatod be.');
            // Resolve ownership before consuming a one-time factor. The user lock fixes the actor and target state.
            AuthSession::whereKey($reference)->where('user_id',$user->id)->lockForUpdate()->firstOrFail();
            $mfa=$this->confirmRevocation($request,$user,$password,$factor,$recovery);
            $count=$this->revokeRecordLocked($user,$reference,'user_request',$user->id);
            $mfa->renewAfterConfirmation($request,$user);
            return $count;
        });
    }

    public function revokeOthersConfirmed(Request $request, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor='', bool $recovery=false): int
    {
        return $this->ownAction($request,function(User $user)use($request,$password,$factor,$recovery){
            $mfa=$this->confirmRevocation($request,$user,$password,$factor,$recovery);
            // Even an empty list must fence logins verified before this transaction but not yet admitted.
            // Always finish the confirmation too: its MFA factor may already have been consumed.
            $count=UserAccess::revoke($user,'user_request',$request);$user->save();
            $mfa->renewAfterConfirmation($request,$user);
            return $count;
        });
    }

    private function confirmRevocation(Request $request, User $user, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $factor, bool $recovery): Mfa
    {
        $mfa=app(Mfa::class);
        $mfa->confirmSensitive($request,$user,$password,$factor,$recovery);
        // Credential verification takes time: reject expiry inside this transaction,
        // before any revocation is committed, rather than only during SID renewal.
        $this->assertCurrent($request,$user,true);
        abort_unless(MfaState::valid($request,$user),403,'Új hitelesítés szükséges.');
        return $mfa;
    }

    public function timing(AuthSession $row, User $user): array
    {
        $policy=SessionTimeouts::policy($user);
        $deadlines=SessionTimeouts::deadlines($row,$user);
        return ['scope'=>hash('sha256','session-page:'.$row->id), 'server_now'=>now()->timestamp,
            ...$deadlines, 'presentation'=>\App\Support\SessionPresentation::deadlines($deadlines),
            'idle_seconds'=>$policy['idle_seconds']??0,'absolute_seconds'=>$policy['absolute_seconds']??0,
            'idle_warning'=>(int)config('session_security.idle_warning_seconds'),
            'absolute_warning'=>(int)config('session_security.absolute_warning_seconds'),
            'activity_interval'=>(int)config('session_security.activity_interval_seconds'),
            'status_interval'=>(int)config('session_security.status_interval_seconds'),'timezone'=>config('time.display_timezone')];
    }

    /** State is read-only. Activity is serialized with all existing owner operations. */
    public function timeoutState(Request $request, bool $activity=false, bool $explicit=false): array
    {
        return $this->ownAction($request,function(User $user)use($request,$activity,$explicit){
            $row=$this->assertCurrent($request,$user,true);
            abort_unless($row->state==='authenticated',403,'Teljes bejelentkezés szükséges.');
            $state=$this->timing($row,$user);
            abort_unless(is_string($scope=$request->header('X-Session-Page'))&&hash_equals($state['scope'],$scope),409,'Ez az oldal egy korábbi munkamenethez tartozik. Frissítsd az oldalt.');
            if($activity&&($explicit||$row->last_activity_at->timestamp<=now()->timestamp-(int)config('session_security.activity_interval_seconds'))){
                $row->last_activity_at=now();
                $row->expires_at=now()->addSeconds($state['idle_seconds'])->min($row->authenticated_at->addSeconds($state['absolute_seconds']))->min($this->expiry());
                $row->save();
            }
            return $this->timing($row,$user);
        },$activity);
    }

    /** Called outside failed business transactions. Log an observed expiry once. */
    public function terminationReason(Request $request, ?User $expected): string
    {
        if(!$expected)return 'expired';
        return DB::transaction(function()use($request,$expected){
            $user=User::whereKey($expected->id)->lockForUpdate()->first();
            if(!$user)return 'security_change';
            $row=AuthSession::whereKey($request->session()->get(self::KEY))->where('user_id',$user->id)->lockForUpdate()->first();
            if(!$row||!hash_equals($row->binding_digest,$this->digest($request->session()->getId())))return 'expired';
            if($row->revoked_at)return in_array($row->revocation_reason,['idle_timeout','absolute_timeout','mfa_timeout','expired'],true)?$row->revocation_reason:'user_request';
            if(!$user->isActive()||$row->access_version!==(int)$user->access_version)return 'security_change';
            $reason=SessionTimeouts::expiredReason($row,$user);
            if($reason){
                $row->forceFill(['revoked_at'=>now(),'revocation_reason'=>$reason,'state'=>'expired'])->save();
                $user->accessEvents()->create(['actor_id'=>$user->id,'action'=>'session_expired','changes'=>['reason'=>$reason],'occurred_at'=>now()]);
            }
            return $reason??'security_change';
        },3);
    }

    /** Same effective validity predicate for the full count and every paginated list. */
    private function activeQuery(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $query=AuthSession::where('user_id',$user->id)->whereNull('revoked_at')->where('state','authenticated')
            ->where('access_version',$user->access_version)->where('expires_at','>',now());
        if(!AccountState::usable($user))return $query->whereRaw('1 = 0');
        if(MfaState::needed($user)){
            if(!MfaState::active($user)||$user->mfa_recovery_required)return $query->whereRaw('1 = 0');
            $query->where('mfa_version',$user->mfa_version)->where('mfa_policy',MfaState::policy())
                ->where('mfa_at','>',now()->subSeconds((int)config('mfa.session_seconds')))->where('mfa_at','<=',now());
        }
        return SessionTimeouts::activeQuery($query,$user);
    }

    public function ownPage(Request $request, int $page=1): array
    {
        return $this->ownAction($request,function(User $user)use($request,$page){
            $current=$this->assertCurrent($request,$user,true);
            $active=$this->activeQuery($user);
            $total=(clone $active)->count();
            $otherQuery=(clone $active)->whereKeyNot($current->id);
            $otherCount=(clone $otherQuery)->count();
            $page=min(max(1,$page),max(1,(int)ceil($otherCount/12)));
            $items=$otherQuery->orderByDesc('last_seen_at')->orderBy('id')->forPage($page,12)->get();
            $others=new \Illuminate\Pagination\LengthAwarePaginator($items,$otherCount,12,$page,['path'=>$request->url(),'pageName'=>'page']);
            // Query on the complete owner scope; never infer counts from this page's rows.
            $revocable=AuthSession::where('user_id',$user->id)->whereKeyNot($current->id)->whereNull('revoked_at')
                ->where('access_version',$user->access_version)->where('expires_at','>',now())
                ->where(function($query)use($user){
                    $query->where(fn($full)=>SessionTimeouts::activeQuery($full->where('state','authenticated'),$user))
                        ->orWhere(fn($pending)=>$pending->where('state','mfa_pending')->where(fn($origin)=>$origin->whereNull('authenticated_at')->orWhere(fn($full)=>$full->where('authenticated_at','>',now()->subSeconds(SessionTimeouts::policy($user)['absolute_seconds']))->where('authenticated_at','<=',now()))))
                        ->orWhere(fn($partial)=>$partial->where('state','restricted')->whereRaw('COALESCE(login_at, last_activity_at) > ?',[now()->subSeconds((int)config('session_security.restricted_seconds'))])->whereRaw('COALESCE(login_at, last_activity_at) <= ?',[now()]));
                })
                ->whereIn('state',['authenticated','restricted','mfa_pending'])->count();
            $others->through(fn($row)=>$this->project($row,$user,false));
            return ['current'=>$this->project($current,$user,true),'active_count'=>$total,
                'other_count'=>$others->total(),'revocable_count'=>$revocable,'others'=>$others];
        },false);
    }

    private function project(AuthSession $row, User $user, bool $current): array
    {
        return ['id'=>$row->id,'current'=>$current,'state'=>$this->state($row,$user),'timeout'=>$this->timing($row,$user),
            'login_at'=>$row->login_at?->toISOString(),'authenticated_at'=>$row->authenticated_at?->toISOString(),
            'last_seen_at'=>$row->last_seen_at->toISOString(),'last_activity_at'=>$row->last_activity_at?->toISOString(),
            'auth_method'=>$row->auth_method,'mfa_at'=>$row->mfa_at?->toISOString(),
            'browser'=>$row->browser,'platform'=>$row->platform,'device_type'=>$row->device_type,'masked_ip'=>$row->masked_ip,
            'revoked_at'=>$row->revoked_at?->toISOString(),'revocation_reason'=>$row->revocation_reason];
    }

    private function ownAction(Request $request, callable $action, bool $exclusive=true): mixed
    {
        return DB::transaction(function()use($request,$action,$exclusive){
            $hint=$request->user(); abort_unless($hint,403);
            $query=User::whereKey($hint->id);
            $user=($exclusive?$query->lockForUpdate():$query->sharedLock())->firstOrFail();
            abort_unless(AccountState::usable($user)&&MfaState::valid($request,$user),403,'Új hitelesítés szükséges.');
            $this->assertCurrent($request,$user,true);
            return $action($user);
        },3);
    }

    public function ownSessions(Request $request): array
    {
        return $this->ownAction($request,fn(User $user)=>AuthSession::where('user_id',$user->id)->orderByDesc('last_seen_at')->orderBy('id')->limit(100)
            ->get()->map(fn($row)=>$this->project($row,$user,$row->id===$request->session()->get(self::KEY)))->all(),false);
    }

    private function state(AuthSession $row,User $user): string
    {
        if($row->revoked_at)return $row->state;
        if($row->access_version!==(int)$user->access_version)return 'revoked';
        if(SessionTimeouts::expiredReason($row,$user)!==null)return 'expired';
        if($row->state==='mfa_pending')return 'mfa_pending';
        if(!AccountState::usable($user))return 'restricted';
        if(MfaState::needed($user)&&($row->mfa_version!==(int)$user->mfa_version||$row->mfa_policy!==MfaState::policy()
            ||!MfaState::active($user)||$user->mfa_recovery_required||!$row->mfa_at||$row->mfa_at->gt(now())
            ||$row->mfa_at->timestamp<=now()->timestamp-(int)config('mfa.session_seconds')))return 'reauthentication_required';
        return $row->state;
    }

    private function reason(string $reason): void { if(!in_array($reason,self::REASONS,true)) throw new \InvalidArgumentException('Ismeretlen munkamenet-visszavonási ok.'); }
    private function event(User $user,string $reason,int $count,?string $reference,?int $actorId=null): void
    {
        if(!$count) return;
        $actorId??=request()->user()?->id;
        $user->accessEvents()->create(['actor_id'=>$actorId??$user->id,'action'=>'sessions_revoked',
            'changes'=>['reason'=>$reason,'count'=>$count,'session_reference'=>$reference,'scope'=>$reference?'single':($reason==='user_request'?'others':'account'),'source'=>$actorId===null?'system':'account'],'occurred_at'=>now()]);
    }
}
