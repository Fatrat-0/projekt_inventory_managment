<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SessionQueryCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_representative_authenticated_queries_can_be_measured_without_logging_bindings(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin'])->fresh());
        $user=auth()->user();$row=\App\Models\AuthSession::findOrFail(session(\App\Services\SessionRegistry::KEY));
        $this->withHeader('X-Session-Page',app(\App\Services\SessionRegistry::class)->timing($row,$user)['scope']);
        $counts=[];
        foreach(['/profile','/products','/dashboard','/profile/munkamenetek','/munkamenet/allapot','/munkamenet/aktivitas'] as $path){
            DB::enableQueryLog(); DB::flushQueryLog();
            $response=$path==='/munkamenet/aktivitas'?$this->postJson($path,['continue'=>true]):$this->get($path); $this->assertSame(200,$response->status());
            $counts[$path]=count(DB::getQueryLog()); DB::disableQueryLog(); DB::flushQueryLog();
        }
        $phase=getenv('INVENTORY_SESSION_BENCHMARK');
        if(in_array($phase,['before','after'],true)){
            $directory=storage_path('framework/testing/9e41'); if(!is_dir($directory)) mkdir($directory,0777,true);
            file_put_contents($directory.'/queries-'.$phase.'.json',json_encode($counts,JSON_THROW_ON_ERROR));
        }
    }
}
