<?php

// Every worker has its own PDO connection. Only this runner's random local database is migrated/dropped.
use App\Models\{AuthSession,Category,Product,Stock,User,Warehouse};
use App\Services\{InventoryService,SessionRegistry,UserAccess};
use Illuminate\Http\Request;
use Illuminate\Session\{Store,ArraySessionHandler};
use Illuminate\Support\Facades\{Artisan,Auth,DB,Hash};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use OTPHP\TOTP;

require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
if(($argv[1]??'')==='--worker'&&preg_match('/\Ainventory_session_test_[a-f0-9]{16}\z/D',$argv[2]??'')){
    $app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function($app)use($argv){
        $cfg=$app['config']->get('database.connections.mysql');
        if(!in_array($cfg['host'],['127.0.0.1','localhost','::1'],true))throw new RuntimeException('Csak helyi MySQL engedélyezett.');
        $cfg['database']=$argv[2];$cfg['url']=null;
        $app['config']->set(['database.connections.session_test'=>$cfg,'cache.default'=>'database','cache.limiter'=>'database','cache.stores.database.connection'=>'session_test','cache.prefix'=>$argv[2]]);
    });
}
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($app->configurationIsCached()) throw new RuntimeException('Cache-elt konfigurációval nem futtatható.');

function sessionCheck(bool $valid,string $message):void { if(!$valid) throw new RuntimeException($message); }
function sessionDatabase(string $database):void {
    sessionCheck((bool)preg_match('/\Ainventory_session_test_[a-f0-9]{16}\z/D',$database),'Érvénytelen tesztadatbázis.');
    $cfg=config('database.connections.mysql'); sessionCheck(in_array($cfg['host'],['127.0.0.1','localhost','::1'],true),'Csak helyi MySQL engedélyezett.');
    $cfg['database']=$database; $cfg['url']=null;
    config(['database.connections.session_test'=>$cfg,'database.default'=>'session_test','app.env'=>'testing','session.driver'=>'array','mail.default'=>'array','hashing.bcrypt.rounds'=>4]);
    // Workers configured this connection before the limiter was resolved. Keep that same connection
    // instance so cache accounting cannot keep an obsolete PDO/transaction after a manager purge.
    if(($GLOBALS['argv'][1]??'')!=='--worker')DB::purge('session_test');
}
function sessionWait(string $path):void { $until=microtime(true)+25; while(!is_file($path)){if(microtime(true)>$until) throw new RuntimeException('Barrier időtúllépés.');usleep(10000);} }
function sessionRequest(User $user,?string $id=null,?string $reference=null):Request {
    $request=Request::create('/isolated-session','POST'); $store=new Store(Str::random(10),new ArraySessionHandler(120));
    if($id) $store->setId($id); $store->start(); $request->setLaravelSession($store);
    $request->setUserResolver(fn()=>$user);
    if($reference){$store->put(SessionRegistry::KEY,$reference);$store->put('account_access_version',(int)$user->access_version);}
    return $request;
}

if(($argv[1]??'')==='--worker'){
    sessionDatabase($argv[2]);
    $directory=realpath($argv[3]); $root=realpath(__DIR__.'/../../storage/framework/testing/9e41');
    sessionCheck($directory&&dirname($directory)===$root&&(bool)preg_match('/\Arace-[a-f0-9]{16}\z/D',basename($directory)),'Érvénytelen próbafolder.');
    // Test cookie/password travel only through the anonymous pipe, never a process argument or file.
    $job=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
    $user=User::findOrFail($job['user']); $request=sessionRequest($user,$job['session_id'],$job['reference']);
    if(isset($job['at']))Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::createFromTimestamp($job['at']));
    if(in_array($job['operation'],['timeout-row-hold','timeout-row-only-hold','timeout-touch-wait'],true))Illuminate\Support\Carbon::setTestNow();
    $request->session()->put($job['attributes']??[]);
    app()->instance('request',$request); app()->instance('session.store',$request->session()); Auth::forgetGuards(); Auth::setUser($user);
    file_put_contents($directory.'/ready-'.$argv[4],'ready'); sessionWait($directory.'/go');
    try{
        $registry=app(SessionRegistry::class);
        switch($job['operation']){
            case 'timeout-row-hold':
            case 'timeout-row-only-hold':
                // Establish a COMMITTED near deadline before the competing reader
                // starts. The second transaction only holds locks while time passes.
                DB::transaction(function()use($user,$request){
                    User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    AuthSession::whereKey($request->session()->get(SessionRegistry::KEY))->update(['expires_at'=>now()->addSeconds(2)]);
                });
                DB::transaction(function()use($user,$request,$directory,$job){
                    if($job['operation']==='timeout-row-hold')User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    AuthSession::whereKey($request->session()->get(SessionRegistry::KEY))->lockForUpdate()->firstOrFail();
                    file_put_contents($directory.'/locked','done');sessionWait($directory.'/touch-started');usleep(2500000);
                });break;
            case 'timeout-touch-wait':
                sessionWait($directory.'/locked');file_put_contents($directory.'/touch-started','done');
                $registry->touch($request,$user);
                if($registry->find($request,$user)!==null){echo 'revived';exit;}
                break;
            case 'timeout-activity':
                if($job['wait_revocation']??false)sessionWait($directory.'/revoked');
                $row=$registry->assertCurrent($request,$user);
                $request->headers->set('X-Session-Page',$registry->timing($row,$user)['scope']);
                $registry->timeoutState($request,true,$job['explicit']??false);break;
            case 'timeout-observe':
                if($job['wait_render']??false)sessionWait($directory.'/rendering');
                if($job['wait_verified']??false)sessionWait($directory.'/verified');
                $registry->terminationReason($request,$user);file_put_contents($directory.'/revoked','done');break;
            case 'timeout-rotate':
                sessionWait($directory.'/revoked');$old=$request->session()->getId();$request->session()->regenerate(true);$registry->rotate($request,$user,$old,'password');break;
            case 'timeout-save':
                sessionWait($directory.'/revoked');DB::table('sessions')->updateOrInsert(['id'=>$job['session_id']],['user_id'=>$user->id,'payload'=>base64_encode(serialize($job['attributes'])),'last_activity'=>time()]);
                sessionCheck($registry->find($request,$user)===null,'A régi adatvisszaírás visszaállította a lejárt belépést.');break;
            case 'timeout-hold':
                DB::transaction(function()use($user,$directory){User::whereKey($user->id)->lockForUpdate()->firstOrFail();file_put_contents($directory.'/locked','done');usleep(300000);});break;
            case 'timeout-write':
                sessionWait($directory.'/locked');DB::transaction(function()use($user,$request,$registry,$job){$fresh=User::whereKey($user->id)->lockForUpdate()->firstOrFail();$registry->assertCurrent($request,$fresh,true);Stock::where('product_id',$job['product'])->decrement('quantity');});break;
            case 'timeout-reauth':
                Hash::partialMock()->shouldReceive('check')->once()->andReturnUsing(function()use($job,$directory){Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::createFromTimestamp($job['at']+1));file_put_contents($directory.'/verified','done');return true;});
                $registry->revokeOtherConfirmed($request,$job['target'],$job['password']);break;
            case 'timeout-pdf':
            case 'timeout-response':
                $request->setMethod('GET');$request->headers->set('Accept','application/json');
                app(App\Http\Middleware\EnsureActiveSession::class)->handle($request,function()use($directory,$job){file_put_contents($directory.'/rendering','done');sessionWait($directory.'/revoked');Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::createFromTimestamp($job['at']+1));return response('%PDF-timeout-protected');});break;
            case 'revoke':
                if($job['wait_render']??false) sessionWait($directory.'/rendering');
                if($job['wait_write']??false) sessionWait($directory.'/written');
                $registry->revokeOwn($request,$job['target']); file_put_contents($directory.'/revoked','done'); break;
            case 'logout': $registry->endCurrent($request); file_put_contents($directory.'/revoked','done'); break;
            case 'cancel': app(App\Http\Controllers\Auth\MfaController::class)->cancel($request); file_put_contents($directory.'/revoked','done'); break;
            case 'bulk-confirm':
                if($job['wait_verified']??false) sessionWait($directory.'/verified');
                $registry->revokeOthersConfirmed($request,$job['password'],$job['factor']??'',$job['recovery']??false);file_put_contents($directory.'/revoked','done');break;
            case 'single-confirm':
            case 'limited-single':
            case 'limited-bulk':
                if($job['wait_revocation']??false)sessionWait($directory.'/revoked');
                $action=$job['operation']==='limited-bulk'
                    ? fn()=>$registry->revokeOthersConfirmed($request,'wrong')
                    : fn()=>$registry->revokeOtherConfirmed($request,$job['target'],$job['operation']==='limited-single'?'wrong':$job['password'],$job['factor']??'',$job['recovery']??false);
                if(str_starts_with($job['operation'],'limited-')){
                    config(['mfa.limits.sensitive'=>1,'mfa.limits.factor'=>1]);
                    app(App\Http\Middleware\SessionRevocationThrottle::class)->handle($request,function()use($action){$action();return response('',200);});
                }else $action();break;
            case 'expire':
                DB::transaction(function()use($user,$job){User::whereKey($user->id)->lockForUpdate()->firstOrFail();AuthSession::whereKey($job['target'])->update(['expires_at'=>now()->subSecond()]);});
                file_put_contents($directory.'/revoked','done');break;
            case 'touch':
                sessionWait($directory.'/revoked');$registry->touch($request,$user);
                sessionCheck($registry->find($request,$user)===null,'A késői aktivitásírás újraélesztette a lejárt rekordot.');break;
            case 'pending-save':
                sessionWait($directory.'/revoked');
                DB::table('sessions')->updateOrInsert(['id'=>$job['session_id']],['user_id'=>null,'payload'=>base64_encode(serialize($job['attributes'])),'last_activity'=>time()]);
                sessionCheck(app(App\Services\Mfa::class)->pending($request)===null,'A régi MFA-payload újra használható.');break;
            case 'enrollment-save':
                sessionWait($directory.'/revoked');
                DB::table('sessions')->updateOrInsert(['id'=>$job['session_id']],['user_id'=>$user->id,'payload'=>base64_encode(serialize($job['attributes'])),'last_activity'=>time()]);
                $secret=Illuminate\Support\Facades\Crypt::decryptString($request->session()->get('mfa.enrollment.secret'));
                $code=TOTP::createFromSecret($secret,new App\Support\MfaClock())->at(now()->timestamp);
                app(App\Services\Mfa::class)->activate($request,$code);break;
            case 'enrollment-start':
                sessionWait($directory.'/revoked');app(App\Services\Mfa::class)->start($request,$job['password']);break;
            case 'finish':
                sessionWait($directory.'/revoked');
                $code=TOTP::createFromSecret($user->mfa_secret,new App\Support\MfaClock())->at(now()->timestamp);
                app(App\Services\Mfa::class)->verify($request,$code,false);break;
            case 'save':
                sessionWait($directory.'/revoked');
                $payload=[Auth::guard('web')->getName()=>$user->id,'account_access_version'=>$user->access_version,SessionRegistry::KEY=>$job['reference']];
                DB::table('sessions')->updateOrInsert(['id'=>$job['session_id']],['user_id'=>$user->id,'payload'=>base64_encode(serialize($payload)),'last_activity'=>time()]); break;
            case 'rotate':
                $old=$request->session()->getId(); $request->session()->regenerate(true); $registry->rotate($request,$user,$old); break;
            case 'write':
                if($job['wait_revocation']??false) sessionWait($directory.'/revoked');
                app(InventoryService::class)->recordMovement(['product_id'=>$job['product'],'warehouse_id'=>$job['warehouse'],'user_id'=>$user->id,'type'=>'out','quantity'=>1],(string)Str::uuid(),$user);
                file_put_contents($directory.'/written','done');break;
            case 'pdf':
                $request->setMethod('GET');
                app(App\Http\Middleware\EnsureActiveSession::class)->handle($request,function()use($directory){
                    file_put_contents($directory.'/rendering','ready'); sessionWait($directory.'/revoked');
                    return response('%PDF-isolated-buffered-response',200,['Content-Type'=>'application/pdf']);
                }); break;
            case 'login':
            case 'delayed-login':
                $login=App\Http\Requests\Auth\LoginRequest::create('/login','POST',['email'=>$user->email,'password'=>$job['password']]);
                $store=new Store(Str::random(10),new ArraySessionHandler(120));$store->start();$login->setLaravelSession($store);
                app()->instance('request',$login);app()->instance('session.store',$store);Auth::forgetGuards();
                $login->authenticate();
                if($job['operation']==='delayed-login'){file_put_contents($directory.'/verified','done');sessionWait($directory.'/revoked');}
                if($verified=Auth::user()) $registry->admit($login,$verified,'password');
                else throw new Symfony\Component\HttpKernel\Exception\HttpException(403);
                break;
            case 'switch-login':
                $next=User::findOrFail($job['next_user']);
                $login=App\Http\Requests\Auth\LoginRequest::create('/login','POST',['email'=>$next->email,'password'=>$job['password']]);
                $login->setLaravelSession($request->session());
                app()->instance('request',$login);app()->instance('session.store',$login->session());Auth::forgetGuards();
                $login->authenticate();$pending=app(App\Services\Mfa::class)->pending($login);
                sessionCheck($pending?->id===$next->id,'A fiókváltás összekeverte a függő személyazonosságokat.');break;
            case 'rollback':
                try{DB::transaction(function()use($registry,$request,$job){$registry->revokeOwn($request,$job['target']);throw new RuntimeException('controlled-rollback');});}
                catch(RuntimeException $e){if($e->getMessage()!=='controlled-rollback')throw $e;} break;
            default:
                DB::transaction(function()use($job,$user){
                    $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $reason=match($job['operation']){'password'=>'password_changed','mfa'=>'mfa_enabled','deactivate'=>'account_deactivated','role'=>'permissions_changed',default=>'all_sessions'};
                    UserAccess::revoke($current,$reason);
                    if($job['operation']==='password') $current->password=Hash::make('a different concurrency password');
                    if($job['operation']==='mfa'){$current->mfa_secret=$job['secret'];$current->mfa_confirmed_at=now();$current->mfa_version++;}
                    if($job['operation']==='deactivate') $current->deactivated_at=now();
                    if($job['operation']==='role') $current->role='worker';
                    $current->save();
                },3);
                file_put_contents($directory.'/revoked','done');
        }
        echo 'accepted';
    }catch(Illuminate\Http\Exceptions\HttpResponseException $e){echo $e->getResponse()->getStatusCode()===429?'limited':'blocked';}
    catch(Illuminate\Validation\ValidationException|Symfony\Component\HttpKernel\Exception\HttpException|Illuminate\Auth\AuthenticationException){echo 'blocked';}
    catch(Throwable $e){fwrite(STDERR,get_class($e));exit(1);}
    exit;
}

$database='inventory_session_test_'.bin2hex(random_bytes(8)); $cfg=config('database.connections.mysql');
sessionCheck(in_array($cfg['host'],['127.0.0.1','localhost','::1'],true),'Csak helyi MySQL engedélyezett.');
config(['database.connections.session_admin'=>array_replace($cfg,['database'=>null,'url'=>null])]);
$admin=DB::connection('session_admin');$created=false;$directories=[];$workers=[];$exit=1;
try{
    $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;
    sessionDatabase($database);sessionCheck(Artisan::call('migrate',['--database'=>'session_test','--force'=>true])===0,'Sikertelen izolált migráció.');
    $cases=[['single-save','revoke','save'],['single-rotate','revoke','rotate'],['all-login','all','login'],
        ['logout-tab-write','logout','write'],['password-login','password','login'],['mfa-login','mfa','login'],
        ['deactivate-write','deactivate','write'],['role-write','role','write'],['single-write','revoke','write'],
        ['single-pdf','revoke','pdf'],['rollback-write','rollback','write'],['repeat-revoke','revoke','revoke'],
        ['ordered-revoke-write','revoke','write'],['ordered-write-revoke','write','revoke'],
        ['expired-touch','expire','touch'],['pending-logout-save','logout','pending-save'],
        ['pending-cancel-save','cancel','pending-save'],['pending-revoke-finish','revoke','finish'],
        ['pending-cross-login','switch-login','switch-login'],
        ['enrollment-cancel-save','cancel','enrollment-save'],['enrollment-cancel-start','cancel','enrollment-start'],
        ['bulk-double','bulk-confirm','bulk-confirm'],['bulk-admission','bulk-confirm','delayed-login'],
        ['bulk-empty-admission','bulk-confirm','delayed-login'],
        ['auth-single-totp','single-confirm','single-confirm'],['auth-single-recovery','single-confirm','single-confirm'],
        ['auth-cross-totp','single-confirm','bulk-confirm'],['auth-cross-recovery','single-confirm','bulk-confirm'],
        ['auth-repeat-password','single-confirm','single-confirm'],['auth-limit','limited-single','limited-single'],
        ['auth-limit-cross','limited-single','limited-bulk'],
        ['auth-current-first','revoke','single-confirm'],['auth-target-first','revoke','single-confirm'],
        ['auth-password-first','password','single-confirm'],['auth-mfa-first','mfa','single-confirm'],
        ['auth-deactivate-first','deactivate','single-confirm'],['auth-role-first','role','single-confirm'],['auth-version-first','all','single-confirm']];
    if(in_array('--timeouts',$argv,true))$cases=[
        ['timeout-boundary','timeout-observe','timeout-activity'],['timeout-single','revoke','timeout-activity'],
        ['timeout-bulk','all','timeout-activity'],['timeout-logout','logout','timeout-activity'],
        ['timeout-role','role','timeout-activity'],['timeout-deactivate','deactivate','timeout-activity'],
        ['timeout-parallel','timeout-activity','timeout-activity'],['timeout-continue','timeout-activity','timeout-activity'],
        ['timeout-reauth','timeout-observe','timeout-reauth'],['timeout-lock','timeout-hold','timeout-write'],
        ['timeout-pdf','timeout-observe','timeout-pdf'],['timeout-response','timeout-observe','timeout-response'],
        ['timeout-rotate','timeout-observe','timeout-rotate'],['timeout-save','timeout-observe','timeout-save'],
        ['timeout-audit','timeout-observe','timeout-observe'],['timeout-pending-absolute','timeout-observe','timeout-activity'],
        ['timeout-touch-wait','timeout-row-hold','timeout-touch-wait'],['timeout-touch-row-wait','timeout-row-only-hold','timeout-touch-wait']];
    if(in_array('--touch-race',$argv,true))$cases=[['timeout-touch-wait','timeout-row-hold','timeout-touch-wait'],['timeout-touch-row-wait','timeout-row-only-hold','timeout-touch-wait']];
    $ran=0;foreach($cases as [$name,$first,$second]){
        if(in_array('--rate-only',$argv,true)&&!str_starts_with($name,'auth-limit'))continue;
        $ran++;
        $timeout=str_starts_with($name,'timeout-');$originTime=now()->timestamp;
        if($timeout)Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::createFromTimestamp($originTime));
        $user=User::factory()->create(['role'=>'admin','password'=>Hash::make('session-concurrency-password')])->fresh();
        $pending=str_starts_with($name,'pending-');
        $confirmed=str_starts_with($name,'auth-');$confirmedMfa=$confirmed&&!str_starts_with($name,'auth-limit')&&$name!=='auth-repeat-password';
        if($pending||$confirmedMfa) $user->forceFill(['mfa_secret'=>TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->save();
        $origin=sessionRequest($user); $target=sessionRequest($user); $registry=app(SessionRegistry::class);
        if($pending||$confirmedMfa) App\Support\MfaState::prove($origin,$user);
        if($confirmedMfa) App\Support\MfaState::prove($target,$user);
        $switch=null;
        if($name==='pending-cross-login'){
            $switch=User::factory()->create(['role'=>'admin','password'=>Hash::make('session-concurrency-password'),
                'mfa_secret'=>TOTP::generate()->getSecret(),'mfa_confirmed_at'=>now()])->fresh();
            app(App\Services\Mfa::class)->begin($origin,$user);
            $target=sessionRequest($switch);app(App\Services\Mfa::class)->begin($target,$switch);
        }else{
            $registry->admit($origin,$user,'password');
            if($pending) app(App\Services\Mfa::class)->begin($target,$user);
            else $registry->admit($target,$user,'password');
        }
        if($name==='enrollment-cancel-save'){
            app()->instance('request',$target);app()->instance('session.store',$target->session());Auth::forgetGuards();Auth::setUser($user);
            app(App\Services\Mfa::class)->start($target,'session-concurrency-password');
        }
        $targetId=$target->session()->get(SessionRegistry::KEY);
        if(in_array($name,['timeout-touch-wait','timeout-touch-row-wait'],true))AuthSession::whereKey($targetId)->update(['last_activity_at'=>now()->subSeconds(61),'last_seen_at'=>now()->subSeconds(61)]);
        if($name==='timeout-pending-absolute')AuthSession::whereKey($targetId)->update(['state'=>'mfa_pending','authenticated_at'=>now()->subSeconds(28739),'expires_at'=>now()->addSeconds(300)]);
        $factor='';$recovery=str_ends_with($name,'recovery');
        if($confirmed){
            $third=sessionRequest($user);if($confirmedMfa)App\Support\MfaState::prove($third,$user);$targetId=$registry->admit($third,$user,'password')->id;
            if($recovery){$factor=implode('-',str_split(bin2hex(random_bytes(16)),8));DB::table('mfa_recovery_codes')->insert(['user_id'=>$user->id,'mfa_version'=>$user->mfa_version,'code_hash'=>hash('sha256',$factor)]);}
            elseif($confirmedMfa)$factor=TOTP::createFromSecret($user->mfa_secret,new App\Support\MfaClock())->at(now()->timestamp);
        }
        if($name==='bulk-empty-admission')AuthSession::whereKey($targetId)->delete();
        $category=Category::create(['category_name'=>$name]);$product=Product::create(['category_id'=>$category->getKey(),'product_name'=>$name,'sku'=>'SESSION-'.$name,'price'=>1]);
        $warehouse=Warehouse::create(['warehouse_name'=>$name]);$stock=Stock::create(['product_id'=>$product->getKey(),'warehouse_id'=>$warehouse->getKey(),'quantity'=>10]);
        $directory=__DIR__.'/../../storage/framework/testing/9e41/race-'.bin2hex(random_bytes(8));mkdir($directory,0777,true);$directory=realpath($directory);$directories[]=$directory;
        $common=['user'=>$user->id,'target'=>$targetId,'password'=>'session-concurrency-password','factor'=>$factor,'recovery'=>$recovery,'secret'=>OTPHP\TOTP::generate()->getSecret(),
            'product'=>$product->getKey(),'warehouse'=>$warehouse->getKey()];
        $jobs=[];
        foreach([$first,$second] as $i=>$operation){
            $source=in_array($operation,['revoke','rollback'],true)?$origin:$target;
            if(str_starts_with($name,'bulk-'))$source=$i===0?$origin:$target;
            if($confirmed)$source=$i===0?$target:$origin;
            $owner=$user; $nextUser=null;
            if($switch){$source=$i===0?$origin:$target;$owner=$i===0?$user:$switch;$nextUser=$i===0?$switch->id:$user->id;}
            $jobs[]=array_replace($common,['user'=>$owner->id,'next_user'=>$nextUser,'operation'=>$operation,'session_id'=>$source->session()->getId(),'reference'=>$source->session()->get(SessionRegistry::KEY),
                'attributes'=>$source->session()->all(),'wait_render'=>$name==='single-pdf'&&$operation==='revoke',
                'wait_verified'=>in_array($name,['bulk-admission','bulk-empty-admission'],true)&&$operation==='bulk-confirm',
                'wait_write'=>$name==='ordered-write-revoke'&&$operation==='revoke','wait_revocation'=>($name==='ordered-revoke-write'&&$operation==='write')||($confirmed&&str_ends_with($name,'-first')&&$i===1)]);
            if($name==='auth-current-first'&&$i===0)$jobs[array_key_last($jobs)]['target']=$origin->session()->get(SessionRegistry::KEY);
            if($timeout){
                $j=array_key_last($jobs);
                $jobs[$j]['at']=$originTime+(in_array($name,['timeout-parallel','timeout-continue'],true)?61:($operation==='timeout-reauth'||in_array($operation,['timeout-pdf','timeout-response'],true)?899:900));
                if(in_array($name,['timeout-single','timeout-bulk','timeout-logout','timeout-role','timeout-deactivate','timeout-pending-absolute'],true))$jobs[$j]['at']=$originTime+61;
                $jobs[$j]['explicit']=$name==='timeout-continue';
                $jobs[$j]['wait_revocation']=$i===1&&in_array($operation,['timeout-activity','timeout-rotate','timeout-save'],true)&&!in_array($name,['timeout-parallel','timeout-continue'],true);
                $jobs[$j]['wait_render']=$i===0&&in_array($name,['timeout-pdf','timeout-response'],true);
                $jobs[$j]['wait_verified']=$i===0&&$name==='timeout-reauth';
                if($name==='timeout-reauth'&&$i===1)$jobs[$j]['target']=$origin->session()->get(SessionRegistry::KEY);
            }
        }
        $pair=[];
        foreach($jobs as $i=>$job){$process=new Process([PHP_BINARY,__FILE__,'--worker',$database,$directory,(string)$i],base_path(),null,json_encode($job,JSON_THROW_ON_ERROR));$process->setTimeout(40);$process->start();$workers[]=$process;$pair[]=$process;}
        foreach([0,1] as $i){
            $until=microtime(true)+25;
            while(!is_file($directory.'/ready-'.$i)){
                sessionCheck($pair[$i]->isRunning(),$name.': '.trim($pair[$i]->getErrorOutput()));
                sessionCheck(microtime(true)<$until,'Barrier időtúllépés: '.$name);usleep(10000);
            }
        }file_put_contents($directory.'/go','go');
        $results=[];foreach($pair as $worker){$worker->wait();sessionCheck($worker->isSuccessful(),$name.': '.trim($worker->getErrorOutput()));$results[]=trim($worker->getOutput());}
        $fresh=$user->fresh();$row=AuthSession::findOrFail($name==='bulk-empty-admission'?$origin->session()->get(SessionRegistry::KEY):$targetId);
        if($timeout){
            $expected=in_array($name,['timeout-parallel','timeout-continue','timeout-save','timeout-audit','timeout-touch-wait','timeout-touch-row-wait'],true)?['accepted','accepted']:['accepted','blocked'];
            sessionCheck($results===$expected,'Hibás lejárati sorrend: '.$name.' '.json_encode($results));
            sessionCheck($stock->fresh()->quantity===10,'A lejárt kérés készletet módosított.');
            sessionCheck($row->authenticated_at->timestamp===($name==='timeout-pending-absolute'?$originTime-28739:$originTime),'Az eredeti teljes hitelesítés időpontja megváltozott.');
            if(in_array($name,['timeout-parallel','timeout-continue'],true))sessionCheck(!$row->revoked_at&&$row->last_activity_at->timestamp===$originTime+61,'A párhuzamos aktivitás elveszett.');
            if(in_array($name,['timeout-boundary','timeout-reauth','timeout-pdf','timeout-response','timeout-rotate','timeout-save','timeout-audit'],true))sessionCheck($user->accessEvents()->where('action','session_expired')->count()===1,'A lejárat nem egyszer került naplózásra.');
            if($name==='timeout-pending-absolute')sessionCheck($row->revocation_reason==='absolute_timeout'&&$user->accessEvents()->where('action','session_expired')->count()===1,'Az MFA megújítás túlnyúlt az abszolút határon.');
        }elseif($confirmed){
            $events=$user->accessEvents()->where('action','sessions_revoked')->count();
            if(str_starts_with($name,'auth-limit')){
                sort($results);sessionCheck($results===['blocked','limited'],'A párhuzamos próbálkozás túllépte a közös korlátot: '.json_encode($results));
                sessionCheck(!$row->revoked_at&&$events===0,'A korlátozott kérés adatot módosított.');
            }elseif($name==='auth-repeat-password'){
                sessionCheck($results===['accepted','accepted']&&$events===1&&$row->revoked_at!==null,'Az ismételt hitelesített visszavonás nem idempotens.');
            }elseif(in_array($name,['auth-single-totp','auth-single-recovery','auth-cross-totp','auth-cross-recovery'],true)){
                sessionCheck(count(array_filter($results,fn($result)=>$result==='accepted'))===1&&$row->revoked_at!==null&&$events===1,'Az egyszer használható hitelesítést két művelet elfogadta.');
                if($recovery)sessionCheck(DB::table('mfa_recovery_codes')->where('user_id',$user->id)->whereNotNull('used_at')->count()===1,'Hibás helyreállításikód-felhasználás.');
                else sessionCheck($fresh->mfa_last_step!==null,'A TOTP-felhasználás nem maradt meg.');
            }elseif($name==='auth-target-first')sessionCheck($results===['accepted','accepted']&&$events===1&&$row->revoked_at!==null,'A közben visszavont cél hibás eredményt hagyott.');
            else{
                sessionCheck($results===['accepted','blocked'],'A megváltozott kezdeményező még hitelesíthetett.');
                sessionCheck($events===1,'Hamis sikeres visszavonási audit keletkezett.');
                if($name==='auth-current-first')sessionCheck(!$row->revoked_at,'A visszavont kezdeményező másik célhoz hozzáfért.');
            }
            sessionCheck($stock->fresh()->quantity===10,'A munkamenet-művelet készletet változtatott.');
        }elseif(str_starts_with($name,'bulk-')){
            sessionCheck(AuthSession::where('user_id',$user->id)->whereNull('revoked_at')->count()===1,'A tömeges művelet nem egyetlen aktuális munkamenetet hagyott.');
            sessionCheck($fresh->access_version===$user->access_version+1,'A tömeges művelet hibás epochot használt.');
            sessionCheck($user->accessEvents()->where('action','sessions_revoked')->count()===($name==='bulk-empty-admission'?0:1),'A párhuzamos tömeges művelet hibás auditot írt.');
            if($name==='bulk-double')sessionCheck(count(array_filter($results,fn($result)=>$result==='accepted'))===1,'Mindkét egymást visszavonó kezdeményező sikeres lett.');
            else sessionCheck($results===['accepted','blocked'],'A korábban ellenőrzött jelszó új sessiont nyitott a tömeges visszavonás után.');
        }elseif(str_starts_with($name,'enrollment-cancel-')){
            sessionCheck($results[0]==='accepted'&&$results[1]==='blocked','A megszakított beállítás régi kérése elfogadható.');
            sessionCheck(!$row->revoked_at&&$row->state==='authenticated','A megszakítás elvesztette az aktuális belépést.');
            sessionCheck($registry->find($target,$fresh)===null,'A régi beállítási kötés érvényes maradt.');
            sessionCheck(!App\Support\MfaState::configured($fresh),'A megszakított beállítás aktiválódott.');
            sessionCheck($user->accessEvents()->where('action','mfa_enabled')->count()===0,'A megszakított aktiválás auditot írt.');
        }elseif($switch){
            sessionCheck($results===['accepted','accepted'],'A párhuzamos fiókváltás nem fejeződött be.');
            sessionCheck(AuthSession::whereIn('user_id',[$user->id,$switch->id])->where('state','mfa_pending')->whereNull('revoked_at')->count()===2,'A fiókváltás hibás függő rekordokat hagyott.');
            sessionCheck(AuthSession::whereIn('id',[$origin->session()->get(SessionRegistry::KEY),$targetId])->where('state','logged_out')->count()===2,'A korábbi fiókváltási állapot megmaradt.');
        }elseif($first==='expire'){
            sessionCheck($row->expires_at->lte(now())&&!$row->revoked_at,'A lejárt rekord állapota hibás.');
        }elseif($first==='rollback'){
            sessionCheck(!$row->revoked_at&&$results[1]==='accepted'&&$stock->fresh()->quantity===9,'Visszagörgetett visszavonás részleges állapotot hagyott.');
            sessionCheck($user->accessEvents()->where('action','sessions_revoked')->count()===0,'Visszagörgetett művelet sikeres auditot hagyott.');
        }else{
            sessionCheck($row->revoked_at!==null,'A visszavont rekord újraéledt.');
            sessionCheck($registry->find($target,$fresh)===null,'A régi sessionkötés érvényes maradt.');
            if($second==='write')sessionCheck($stock->fresh()->quantity===($results[1]==='accepted'?9:10),'A készletkönyvelés nem a tranzakciós sorrendet követte.');
            if($second==='pdf')sessionCheck($results[1]==='blocked','A visszavonás után elkészült PDF kiszivárgott.');
            if($name==='repeat-revoke')sessionCheck($user->accessEvents()->where('action','sessions_revoked')->count()===1,'Az ismételt visszavonás dupla auditot írt.');
            if($name==='ordered-revoke-write')sessionCheck($results[1]==='blocked'&&$stock->fresh()->quantity===10,'Visszavonás után készletírás történt.');
            if($name==='ordered-write-revoke')sessionCheck($results[0]==='accepted'&&$stock->fresh()->quantity===9,'A korábban véglegesült kiadás elveszett.');
            if($name==='pending-revoke-finish')sessionCheck($results[1]==='blocked','A visszavont függő MFA befejeződött.');
            if(in_array($second,['login'],true))sessionCheck(AuthSession::where('user_id',$user->id)->whereNull('revoked_at')->where('access_version','<',$fresh->access_version)->count()===0,'Elavult hitelesítés aktív maradt.');
        }
        echo 'PASS: '.$name.PHP_EOL;
    }
    echo $ran." MySQL session concurrency checks passed.\n";$exit=0;
}catch(Throwable $e){fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);}
finally{
    foreach($workers as $worker)if($worker->isRunning())$worker->stop();
    foreach($directories as $directory){foreach(glob($directory.'/*')?:[] as $file)unlink($file);rmdir($directory);}
    DB::disconnect('session_test');
    if($created&&preg_match('/\Ainventory_session_test_[a-f0-9]{16}\z/D',$database)){$admin->statement("DROP DATABASE `{$database}`");echo "Isolated session test database removed.\n";}
}
exit($exit);
