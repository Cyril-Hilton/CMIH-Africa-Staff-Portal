<?php

namespace App\Services;

use App\Models\{LeaveApplication,PerformanceEvent,User};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveAccountability
{
    public function snapshot(LeaveApplication $leave): array
    {
        return $leave->only(['user_id','status','leave_type','line_manager_id','covering_staff_id','delegate_line_manager_id','handover_revision','comments']) + [
            'start_date'=>$leave->start_date?->toDateString(),'end_date'=>$leave->end_date?->toDateString(),
            'working_days'=>$leave->workingDays(),'updated_at'=>$leave->getRawOriginal('updated_at'),
        ];
    }

    public function record(LeaveApplication $leave,User $actor,string $action,array $before,?string $note=null): void
    {
        $after=$this->snapshot($leave);$after['balance']=User::findOrFail($leave->user_id)->leave_balance;
        if($action==='approved_stage'&&$leave->status==='approved'){
            $action='final_approved';$after['days_deducted']=$leave->workingDays();
        }
        PerformanceEvent::create(['entity_type'=>'leave_application','entity_id'=>$leave->id,'actor_id'=>$actor->id,'action'=>$action,'before'=>$before,'after'=>$after,'reason'=>$note ?: str_replace('_',' ',$action),'created_at'=>now()]);
    }

    public function checkAvailability(User $user,Carbon|string $from,Carbon|string $to,?int $except=null): void
    {
        $days=LeaveApplication::workingDaysBetween($from,$to);
        if($days<1||$user->leave_balance<$days)throw ValidationException::withMessages(['leave_balance'=>'This request needs '.$days.' working days; the current balance is '.$user->leave_balance.'. No approval or deduction was saved.']);
        $overlap=LeaveApplication::where('user_id',$user->id)->where('status','approved')->when($except,fn($q)=>$q->whereKeyNot($except))
            ->whereDate('start_date','<=',Carbon::parse($to)->toDateString())->whereDate('end_date','>=',Carbon::parse($from)->toDateString())->exists();
        if($overlap)throw ValidationException::withMessages(['start_date'=>'These dates overlap an approved leave request. Correct the dates before submitting or approving.']);
    }

    public function ledger(Request $request): ?array
    {
        $user=$request->user();$full=$user->hasFullHrAccess()||$user->canAuditHrAndFinance();$delegates=$user->activeDelegatedManagerIds();
        if(!$full&&!$user->isEffectiveLineManager()&&!$delegates)return null;
        $v=$request->validate(['ledger_staff'=>'nullable|integer','ledger_status'=>['nullable',Rule::in(['pending_manager','pending_hr','pending_cvo','approved','returned_for_correction','rejected','cancelled'])],'ledger_from'=>'nullable|date_format:Y-m-d','ledger_to'=>'nullable|date_format:Y-m-d|after_or_equal:ledger_from','ledger_rows'=>'nullable|in:10,25,50','ledger_sort'=>'nullable|in:newest,oldest,start,status','ledger_direction'=>'nullable|in:asc,desc']);
        $query=LeaveApplication::query()->when(!$full,fn($q)=>$q->where(fn($scope)=>$scope->where('user_id',$user->id)->orWhereIn('line_manager_id',array_merge([$user->id],$delegates))));
        $staff=User::whereIn('id',(clone $query)->select('user_id'))->orderBy('name')->get(['id','name']);
        $query->when($v['ledger_staff']??null,fn($q,$id)=>$q->where('user_id',$id))->when($v['ledger_status']??null,fn($q,$status)=>$q->where('status',$status))
            ->when($v['ledger_from']??null,fn($q,$date)=>$q->whereDate('end_date','>=',$date))->when($v['ledger_to']??null,fn($q,$date)=>$q->whereDate('start_date','<=',$date));
        $counts=(clone $query)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total','status')->all();
        $sort=$v['ledger_sort']??'newest';$query->orderBy(match($sort){'start'=>'start_date','status'=>'status',default=>'created_at'},$v['ledger_direction']??($sort==='newest'?'desc':'asc'))->orderByDesc('id');
        $records=$query->with(['user:id,name,department','lineManager:id,name','coveringStaff:id,name','accountabilityEvents.actor:id,name'])->paginate((int)($v['ledger_rows']??10),['*'],'leave_ledger_page')->withQueryString()->fragment('staff-leave-ledger');
        return compact('records','counts','staff','full');
    }
}
