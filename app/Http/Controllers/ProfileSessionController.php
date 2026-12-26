<?php

namespace App\Http\Controllers;

use App\Services\SessionRegistry;
use App\Support\MfaState;
use Illuminate\Http\Request;

final class ProfileSessionController extends Controller
{
    public function index(Request $request, SessionRegistry $sessions)
    {
        $data=$request->validate(['page'=>['nullable','integer','min:1','max:1000000']]);
        $overview=$sessions->ownPage($request,(int)($data['page']??1));
        if($request->expectsJson()){
            $others=$overview['others'];
            return response()->json(['current'=>$overview['current'],'active_count'=>$overview['active_count'],
                'other_count'=>$overview['other_count'],'revocable_count'=>$overview['revocable_count'],
                'others'=>$others->items(),'page'=>$others->currentPage(),'last_page'=>$others->lastPage()])
                ->header('Cache-Control','private, no-store');
        }
        return response()->view('profile.sessions',[...$overview,'activeMfa'=>MfaState::active($request->user())])
            ->header('Cache-Control','private, no-store');
    }

    public function destroy(Request $request, string $reference, SessionRegistry $sessions)
    {
        $data=$this->credentials($request);
        abort_unless(\Illuminate\Support\Str::isUuid($reference),404,'A munkamenet nem található.');
        $count=$sessions->revokeOtherConfirmed($request,$reference,$data['current_password'],$data['factor']??'',$request->boolean('recovery'));
        return $this->result($request,$count,$count?'A munkamenet megszűnt.':'Ez a munkamenet már megszűnt.');
    }

    public function others(Request $request, SessionRegistry $sessions)
    {
        $data=$this->credentials($request,true);
        $count=$sessions->revokeOthersConfirmed($request,$data['current_password'],$data['factor']??'',$request->boolean('recovery'));
        return $this->result($request,$count,$count?"{$count} egyéb munkamenetet és hitelesítési folyamatot megszüntettünk.":'Nincs más megszüntetendő munkamenet.');
    }

    private function credentials(Request $request, bool $bulk=false): array
    {
        return $request->validate(['current_password'=>\App\Support\PasswordPolicy::existingRules(),
            'factor'=>['nullable','string','max:64'],'recovery'=>['nullable','boolean'],'confirmed'=>$bulk?['accepted']:['prohibited'],
            'user_id'=>['prohibited'],'current_session_id'=>['prohibited']],
            ['confirmed.*'=>'Erősítsd meg a többi munkamenet és folyamatban lévő hitelesítés megszüntetését.']);
    }

    private function result(Request $request, int $count, string $message)
    {
        $request->session()->flash('status',$message);
        $request->session()->flash('status_type','success');
        if($request->expectsJson())return response()->json(['revoked_count'=>$count,'redirect'=>route('profile.sessions')])
            ->header('Cache-Control','private, no-store');
        return redirect()->route('profile.sessions')->with('status_type','success')->with('status',$message);
    }
}
