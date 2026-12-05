<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{User,OperationsReportSubmission,PerformanceRegister};
use App\Services\OperationsReporting;
use App\Http\Middleware\EnsureUserIsClockedIn;
class OperationsDelegatedApprovalTest extends TestCase {
 use RefreshDatabase;
 protected function setUp():void{parent::setUp();$this->withoutMiddleware(EnsureUserIsClockedIn::class);}
 private function person(array $data=[]):User{return User::factory()->create($data+['status'=>'active','department'=>'operations_projects','access_role'=>'staff','job_level'=>'executive']);}
 public function test_delegated_operations_staff_can_enter_publish_and_approve_without_becoming_general_managers():void {
  $staff=$this->person();
  foreach(['William Hamilton Junior','John Fiifi Arhin'] as $name){$delegate=$this->person(['name'=>$name,'permissions_matrix'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]]);
   $this->assertTrue(OperationsReporting::manager($delegate));$this->assertFalse($delegate->isLineManager());$this->assertFalse($delegate->canEditWarehouseAssets());$this->assertFalse($delegate->hasFullHrAccess());
   $this->actingAs($staff)->post(route('portal.operations.reporting.save'),['kind'=>'activation','title'=>'Review for '.$name,'week'=>today()->startOfWeek()->toDateString(),'status'=>'planned'])->assertRedirect()->assertSessionHasNoErrors();$submission=OperationsReportSubmission::latest('id')->first();
   $this->actingAs($delegate)->get(route('portal.operations',['ops_review'=>$submission->id]))->assertOk()->assertSee('Edit &amp; Publish',false)->assertSee('Approve &amp; Publish',false);
   $this->post(route('portal.operations.reporting.review',$submission),['revision'=>$submission->revision,'decision'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();$this->assertSame('published',$submission->fresh()->state);$this->assertSame($delegate->id,(int)$submission->fresh()->reviewed_by);$this->assertSame($delegate->id,(int)PerformanceRegister::findOrFail($submission->fresh()->register_id)->approved_by);
   $this->post(route('portal.operations.reporting.save'),['kind'=>'weekly_update','title'=>'Delegated entry '.$name,'week'=>today()->startOfWeek()->toDateString(),'status'=>'in_progress'])->assertRedirect()->assertSessionHasNoErrors();$this->assertDatabaseHas('performance_registers',['title'=>'Delegated entry '.$name,'approved_by'=>$delegate->id]);
  }
 }
 public function test_unassigned_other_department_and_inactive_staff_cannot_use_the_delegation():void {
  foreach([[],['department'=>'finance','permissions_matrix'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]],['status'=>'inactive','permissions_matrix'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]]] as $data)$this->assertFalse(OperationsReporting::manager($this->person($data)));
  $delegate=$this->person(['permissions_matrix'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]]);$delegate->update(['permissions_matrix'=>[]]);$this->assertFalse(OperationsReporting::manager($delegate->fresh()));
 }
 public function test_a_non_super_admin_cannot_add_or_remove_the_scoped_approval_permission():void {
  $actor=$this->person(['department'=>'hr_admin','access_role'=>'admin']);$target=$this->person();
  $this->actingAs($actor)->post(route('admin.users.permissions',$target),['job_level'=>'executive','permissions'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]])->assertSessionHasNoErrors();$this->assertNotContains(User::OPERATIONS_REPORTING_APPROVAL_PERMISSION,$target->fresh()->permissions_matrix??[]);
  $target->update(['permissions_matrix'=>[User::OPERATIONS_REPORTING_APPROVAL_PERMISSION]]);$this->post(route('admin.users.permissions',$target),['job_level'=>'executive','permissions'=>[]])->assertSessionHasNoErrors();$this->assertContains(User::OPERATIONS_REPORTING_APPROVAL_PERMISSION,$target->fresh()->permissions_matrix??[]);
 }
}
