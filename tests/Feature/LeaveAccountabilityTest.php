<?php
namespace Tests\Feature;
use App\Models\{User,LeaveApplication,PerformanceEvent};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
class LeaveAccountabilityTest extends TestCase {
 use RefreshDatabase;
 private function staff(array $data=[]):User{return User::factory()->create($data+['status'=>'active','access_role'=>'staff','leave_balance'=>30]);}
 private function request(User $u,User $manager,array $data=[]):LeaveApplication{return LeaveApplication::create($data+['user_id'=>$u->id,'line_manager_id'=>$manager->id,'leave_type'=>'annual','start_date'=>'2026-12-07','end_date'=>'2026-12-11','status'=>'pending_manager','comments'=>'Original applicant explanation']);}
 public function test_super_admin_hr_and_cvo_can_see_all_leave_history_even_without_personal_requests():void {
  $manager=$this->staff(['access_role'=>'manager']);$staff=$this->staff(['name'=>'Leave Ledger Person']);$this->request($staff,$manager,['status'=>'approved']);$this->request($staff,$manager,['status'=>'rejected','start_date'=>'2026-12-14','end_date'=>'2026-12-18']);
  foreach([['access_role'=>'super_admin'],['access_role'=>'manager','department'=>'hr_admin'],['position_title'=>'CVO','job_level'=>'cvo']] as $role){$viewer=$this->staff($role);$response=$this->actingAs($viewer)->get(route('portal.leaves'));$response->assertOk()->assertSee('Staff Leave Ledger')->assertSee('Leave Ledger Person')->assertSee('2 matching requests')->assertSee('1 approved')->assertSee('1 rejected');$this->assertSame(0,LeaveApplication::where('user_id',$viewer->id)->count());}
 }
 public function test_staff_and_other_managers_cannot_use_filters_to_read_another_teams_ledger():void {
  $manager=$this->staff(['access_role'=>'manager']);$other=$this->staff(['access_role'=>'manager']);$staff=$this->staff(['name'=>'Private Leave Person']);$item=$this->request($staff,$manager);
  $this->actingAs($other)->get(route('portal.leaves',['ledger_staff'=>$staff->id]))->assertOk()->assertSee('0 matching requests')->assertViewHas('ledger',fn($ledger)=>$ledger['records']->total()===0);
  $outsider=$this->staff();$this->actingAs($outsider)->get(route('portal.leaves',['ledger_staff'=>$staff->id]))->assertOk()->assertDontSee('Staff Leave Ledger')->assertViewHas('ledger',null);$this->get(route('portal.leaves.show',$item))->assertForbidden();
 }
 public function test_decisions_keep_the_original_reason_and_audit_the_actor_and_single_balance_deduction():void {
  Mail::fake();$manager=$this->staff(['access_role'=>'manager']);$hr=$this->staff(['access_role'=>'manager','department'=>'hr_admin']);$staff=$this->staff();$item=$this->request($staff,$manager);
  $this->actingAs($manager)->post(route('portal.leaves.approve',$item))->assertSessionHasNoErrors();$this->assertSame('pending_hr',$item->fresh()->status);$this->assertSame(30,(int)$staff->fresh()->leave_balance);
  $this->actingAs($hr)->post(route('portal.leaves.approve',$item))->assertSessionHasNoErrors();$this->post(route('portal.leaves.approve',$item))->assertSessionHasErrors('leave');$this->assertSame(25,(int)$staff->fresh()->leave_balance);
  $events=PerformanceEvent::where('entity_type','leave_application')->where('entity_id',$item->id)->orderBy('id')->get();$this->assertCount(2,$events);$this->assertSame($manager->id,$events[0]->actor_id);$this->assertSame($hr->id,$events[1]->actor_id);$this->assertSame('final_approved',$events[1]->action);$this->assertSame(5,$events[1]->after['days_deducted']);$this->assertSame(30,$events[1]->before['balance']);$this->assertSame(25,$events[1]->after['balance']);
  $this->get(route('portal.leaves.show',$item))->assertOk()->assertSee('Decisions &amp; balance history',false)->assertSee('5 working days deducted');
 }
 public function test_final_approval_rechecks_current_balance_and_rejects_overlapping_approved_dates():void {
  Mail::fake();$hr=$this->staff(['department'=>'hr_admin','access_role'=>'manager']);$staff=$this->staff(['leave_balance'=>5]);$one=$this->request($staff,$hr,['status'=>'pending_hr']);$two=$this->request($staff,$hr,['status'=>'pending_hr','start_date'=>'2026-12-14','end_date'=>'2026-12-18']);
  $this->actingAs($hr)->post(route('portal.leaves.approve',$one))->assertSessionHasNoErrors();$this->post(route('portal.leaves.approve',$two))->assertSessionHasErrors('leave_balance');$this->assertSame('pending_hr',$two->fresh()->status);$this->assertSame(0,(int)$staff->fresh()->leave_balance);
  $staff->update(['leave_balance'=>30]);$overlap=$this->request($staff,$hr,['status'=>'pending_hr']);$this->post(route('portal.leaves.approve',$overlap))->assertSessionHasErrors('start_date');$this->assertSame(30,(int)$staff->fresh()->leave_balance);
 }
 public function test_returns_require_notes_preserve_applicant_comments_and_do_not_deduct_balance():void {
  Mail::fake();$manager=$this->staff(['access_role'=>'manager']);$staff=$this->staff();$item=$this->request($staff,$manager);
  $this->actingAs($manager)->post(route('portal.leaves.return',$item))->assertSessionHasErrors('rejection_comments');$this->post(route('portal.leaves.return',$item),['rejection_comments'=>'Confirm the handover deadline.'])->assertSessionHasNoErrors();$this->assertSame('Original applicant explanation',$item->fresh()->comments);$this->assertSame('Confirm the handover deadline.',$item->fresh()->latestReviewNote());$this->assertSame(30,(int)$staff->fresh()->leave_balance);
 }
 public function test_ledger_filters_paginate_and_include_leave_spanning_the_requested_range():void {
  $admin=$this->staff(['access_role'=>'super_admin']);$staff=$this->staff(['name'=>'Filtered Ledger Person']);for($i=0;$i<12;$i++)$this->request($staff,$admin,['status'=>'approved']);$this->request($staff,$admin,['status'=>'rejected']);
  $response=$this->actingAs($admin)->get(route('portal.leaves',['ledger_status'=>'approved','ledger_from'=>'2026-12-09','ledger_to'=>'2026-12-10','ledger_rows'=>10,'leave_ledger_page'=>2]));$response->assertOk()->assertSee('12 matching requests');$this->assertCount(2,$response->viewData('ledger')['records']->items());
 }
 public function test_self_review_is_blocked_even_for_a_super_admin_with_a_legacy_self_assignment():void {
  $admin=$this->staff(['access_role'=>'super_admin']);$item=$this->request($admin,$admin);$this->actingAs($admin);foreach(['approve','reject','return'] as $action)$this->post(route('portal.leaves.'.$action,$item),['rejection_comments'=>'Self review attempt'])->assertSessionHasErrors('leave');$this->assertSame('pending_manager',$item->fresh()->status);$this->assertSame(30,(int)$admin->fresh()->leave_balance);
 }
}
