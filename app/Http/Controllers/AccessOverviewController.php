<?php

namespace App\Http\Controllers;

use App\Queries\AccessOverview;
use App\Models\{User,Warehouse,WarehouseMembership};
use App\Support\{InventoryReadSnapshot,ListingReturnContext,ListingSort,ListingSuggestions,ListingText};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class AccessOverviewController extends Controller
{
    private function authorizeRead(Request $request): void
    {
        abort_unless($request->user()?->isUsableAdministrator(),403,'A hozzáférésekhez használható adminisztrátori fiók szükséges.');
        abort_unless(\App\Services\UserAccess::usableAdmins()->whereKey($request->user()->id)
            ->where('access_version',(int)$request->user()->access_version)->exists(),403,'Az adminisztrátori hozzáférés időközben megváltozott.');
    }

    public function members(Request $request, Warehouse $warehouse)
    {
        return InventoryReadSnapshot::run(function()use($request,$warehouse){
            $this->authorizeRead($request);
            $request->validate(['page'=>'nullable|integer|min:1|max:2147483647'],['page.*'=>'Adj meg érvényes oldalszámot.']);
            $members=User::whereIn('role',['worker','manager'])
                ->whereHas('warehouseMemberships',fn($m)=>$m->where('warehouse_id',$warehouse->getKey()))
                ->with(['warehouseMemberships'=>fn($m)=>$m->where('warehouse_id',$warehouse->getKey())->with('roleAssignments')])
                ->select('id','name','role','deactivated_at','password_change_required')->orderBy('name')->orderBy('id');
            $total=(clone $members)->count();
            $page=min($request->integer('page',1),max(1,(int)ceil($total/10)));
            $members=new LengthAwarePaginator($members->forPage($page,10)->get(),$total,10,$page,['path'=>$request->url()]);
            return response()->view('users.access-members',compact('members','warehouse'))->header('Cache-Control','private, no-store');
        });
    }
    public const SORTS=['name'=>'Raktár neve','active_members'=>'Aktív helyi tagok','inactive_members'=>'Inaktív fiókok tagságai','usable_members'=>'Használható helyi hozzáférések','supervise'=>'Felügyelői jogosultság','request'=>'Igénylési jogosultság','pick'=>'Kitárolási jogosultság','receive'=>'Átvételi jogosultság','operate'=>'Belső áthelyezési jogosultság'];
    public const CONDITIONS=['with_active'=>'Aktív helyi taggal','no_active'=>'Aktív helyi tag nélkül','no_usable'=>'Aktív helyi tag, használható jog nélkül','no_supervisor'=>'Használható helyi felügyelő nélkül','retained'=>'Inaktív fiók megőrzött tagságával','covered'=>'Használható helyi felügyelővel'];

    public function __invoke(Request $request)
    {
        // The route also uses the existing admin role middleware. Check here for direct controller invocation.
        abort_unless($request->user()?->isUsableAdministrator(),403,'A hozzáférési áttekintéshez használható adminisztrátori fiók szükséges.');
        return InventoryReadSnapshot::run(function()use($request){
            $this->authorizeRead($request);
            $data=$request->validate(['accounts'=>'nullable|in:active,inactive,all','search'=>'nullable|string|max:200','condition'=>'nullable|in:'.implode(',',array_keys(self::CONDITIONS)),
                'capability'=>'nullable|in:'.implode(',',array_keys(WarehouseMembership::CAPABILITIES)),'statistics'=>'nullable|in:1','context'=>'nullable|string|max:4096','per_page'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:2147483647',...ListingSort::rules(self::SORTS)],
                ['accounts.*'=>'Válassz érvényes fiókkört.','search.*'=>'Legfeljebb 200 karakterrel keress.','condition.*'=>'Válassz érvényes hozzáférési állapotot.','capability.*'=>'Válassz létező helyi képességet.','statistics.*'=>'Válassz érvényes statisztikai nézetet.','context.*'=>'Érvénytelen listakontextus.','per_page.*'=>'Válassz érvényes lapméretet.','page.*'=>'Adj meg érvényes oldalszámot.',...ListingSort::messages()]);
            $filters=ListingSort::normalize(['accounts'=>$data['accounts']??'active','statistics'=>$data['statistics']??null,'search'=>trim($data['search']??''),'condition'=>$data['condition']??null,'capability'=>$data['capability']??null,'context'=>ListingReturnContext::token($data['context']??''),'per_page'=>(int)($data['per_page']??25)]+array_intersect_key($data,array_flip(['sort_by','sort_dir','then_by','then_dir'])),self::SORTS,'name','asc');
            $overview=(new AccessOverview)->data($filters['accounts']);$all=collect($overview['items']);$detail=$all;
            foreach(preg_split('/\s+/u',$filters['search'],-1,PREG_SPLIT_NO_EMPTY) as $word)$detail=$detail->filter(fn($i)=>str_contains(ListingText::normalized($i['name']),ListingText::normalized($word)));
            if($filters['condition'])$detail=$detail->filter(fn($i)=>match($filters['condition']){'with_active'=>$i['active_members']>0,'no_active'=>$i['active_members']===0,'no_usable'=>$i['active_members']>0 && $i['usable_members']===0,'no_supervisor'=>$i['supervise']===0,'retained'=>$i['inactive_members']>0,'covered'=>$i['supervise']>0});
            if($filters['capability'])$detail=$detail->where($filters['capability'],'>',0);
            $detail=$detail->sort(function($a,$b)use($filters){foreach(ListingSort::levels($filters,self::SORTS,'name','asc') as $level){$cmp=$a[$level['field']]<=>$b[$level['field']];if($cmp)return $level['direction']==='desc'?-$cmp:$cmp;}return $a['id']<=>$b['id'];})->values();
            if(ListingSuggestions::requested($request))return ListingSuggestions::response($detail->take(9),fn($i)=>['value'=>$i['name'],'name'=>$i['name'],'detail'=>'Raktári hozzáférések']);
            $page=min(max(1,$request->integer('page',1)),max(1,(int)ceil($detail->count()/$filters['per_page'])));
            $rows=new LengthAwarePaginator($detail->forPage($page,$filters['per_page'])->values(),$detail->count(),$filters['per_page'],$page,['path'=>$request->url(),'query'=>$request->except('page')]);
            return response()->view('users.access-overview',compact('overview','filters','rows'))->header('Cache-Control','private, no-store');
        });
    }
}
