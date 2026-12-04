<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{User,PerformanceRegister,OperationsReportSubmission,Asset};
use App\Services\OperationsReporting;
use App\Http\Middleware\EnsureUserIsClockedIn;
class OperationsDecemberSimplificationTest extends TestCase {
 use RefreshDatabase;
 protected function setUp():void{parent::setUp();$this->withoutMiddleware(EnsureUserIsClockedIn::class);$this->travelTo(now()->setDate(2026,12,4)->setTime(12,0));}
 private function person($role='staff'){return User::factory()->create(['status'=>'active','department'=>'operations_projects','access_role'=>$role,'job_title'=>$role==='manager'?'Operations HOD':'Operations Executive']);}
 private function page($tab,$more=[]){return route('dashboard',$more+['weekly_department'=>'operations_projects','ops_tab'=>$tab,'report_date'=>'2026-11-30']);}
 public function test_activation_editor_only_contains_tracker_inputs_and_three_requested_statuses():void {
  $this->actingAs($this->person('manager'));$html=$this->get($this->page('projects',['ops_add'=>'activation']))->assertOk()->getContent();$dom=new \DOMDocument;@$dom->loadHTML($html);$xp=new \DOMXPath($dom);$form=$xp->query('//form[@action="'.route('portal.operations.reporting.save').'"]')->item(0);$names=[];foreach($xp->query('.//input[not(@type="hidden")]|.//select|.//textarea',$form) as $node)$names[]=$node->getAttribute('name');sort($names);$want=['title','client','status','data[brand]','data[location]','data[outlet]','data[starts_on]','data[ends_on]','data[duration_days]','data[source_project_lead]','data[report_shared]','data[remarks]'];sort($want);$this->assertSame($want,$names);$this->assertStringNotContainsString('Warehouse assets · checklist',$html);$this->assertSame(3,$xp->query('.//select[@name="status"]/option',$form)->length);
 }
 public function test_manual_and_imported_activation_edits_preserve_history_and_update_summary_after_review():void {
  $staff=$this->person();$hod=$this->person('manager');
  foreach([false,true] as $imported){$source=PerformanceRegister::create(['reference'=>'EDIT-'.($imported?'IMPORT':'MANUAL'),'department'=>'operations_projects','kind'=>'activation','owner_id'=>$staff->id,'submitted_by'=>$staff->id,'approved_by'=>$hod->id,'approved_at'=>now(),'title'=>'Before edit','status'=>'planned','period_start'=>'2026-11-30','period_end'=>'2026-12-06','data'=>['import_source'=>$imported?'Workbook':null,'report_pending'=>'Retained old notes','execution_controls'=>['retained'=>true]]]);
  $this->actingAs($staff)->get($this->page('projects',['ops_edit'=>$source->id]))->assertOk()->assertSee('Before edit');
  $this->post(route('portal.operations.reporting.save'),['kind'=>'activation','source'=>$source->id,'source_version'=>OperationsReporting::version($source->fresh()),'title'=>'After edit','week'=>'2026-11-30','status'=>'completed','data'=>['brand'=>'Dove','report_shared'=>'Yes','starts_on'=>'2026-12-01','ends_on'=>'2026-12-03']])->assertRedirect()->assertSessionHasNoErrors();$entry=OperationsReportSubmission::latest('id')->first();$this->assertSame('planned',$source->fresh()->status);
  $this->actingAs($hod)->post(route('portal.operations.reporting.review',$entry),['revision'=>$entry->revision,'decision'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();$this->assertSame('completed',$source->fresh()->status);$this->assertSame('After edit',$source->fresh()->title);$this->assertSame('Retained old notes',$source->fresh()->data['report_pending']);$this->assertSame(['retained'=>true],$source->fresh()->data['execution_controls']);$this->assertSame(3,$source->fresh()->data['duration_days']);
  }
  $this->get($this->page('overview'))->assertOk()->assertDontSee('POSM deployment &amp; return flow',false)->assertDontSee('Overdue POSM Returns')->assertDontSee('Procurements Still Open')->assertDontSee('Overdue Fabrication Deliveries');
 }
 public function test_posm_without_retired_asset_code_saves_and_allocation_rest_day_saves():void {
  $this->actingAs($this->person('manager'));
  $this->get($this->page('assets',['ops_add'=>'posm_deployment']))->assertOk()->assertDontSee('name="activation_id"',false)->assertDontSee('name="data[asset_code]"',false)->assertDontSee('name="data[returned_quantity]"',false)->assertSee('Refurbished');
  $this->post(route('portal.operations.reporting.save'),['kind'=>'posm_deployment','title'=>'POSM deployment','week'=>'2026-11-30','status'=>'in_progress','data'=>['asset_name'=>'Stand','quantity'=>2,'deployed_on'=>'2026-12-04','condition_before'=>'Refurbished']])->assertSessionHasNoErrors();$this->assertDatabaseHas('performance_registers',['title'=>'POSM deployment']);
  $this->get($this->page('weekly',['ops_add'=>'team_allocation']))->assertOk()->assertSee('Rest Day')->assertDontSee('name="data[setup_completed_on]"',false)->assertDontSee('name="warehouse_assets_present"',false);
  $this->post(route('portal.operations.reporting.save'),['kind'=>'team_allocation','title'=>'Team allocation','week'=>'2026-11-30','status'=>'planned','data'=>['rest_day'=>'Sunday']])->assertSessionHasNoErrors();$this->assertSame('Sunday',PerformanceRegister::where('kind','team_allocation')->sole()->data['rest_day']);
 }
 public function test_pending_weekly_entry_can_be_corrected_before_hod_approval():void {
  $this->actingAs($this->person());$this->post(route('portal.operations.reporting.save'),['kind'=>'weekly_update','title'=>'Draft','week'=>'2026-11-30','status'=>'planned'])->assertSessionHasNoErrors();$entry=OperationsReportSubmission::sole();
  $this->post(route('portal.operations.reporting.save'),['kind'=>'weekly_update','submission'=>$entry->id,'revision'=>$entry->revision,'title'=>'Corrected','week'=>'2026-11-30','status'=>'in_progress'])->assertSessionHasNoErrors();$this->assertSame('Corrected',$entry->fresh()->payload['title']);$this->assertSame('pending',$entry->fresh()->state);$this->assertDatabaseCount('performance_registers',0);
 }
 public function test_warehouse_brand_filter_and_edit_link_target_the_shared_asset():void {
  $hod=$this->person('manager');foreach(['Dove','Other'] as $brand)Asset::create(['name'=>$brand.' display','brand'=>$brand,'type'=>'Equipment','condition'=>'Good','status'=>'Available','warehouse_quantity'=>3,'is_warehouse_tracked'=>true]);$asset=Asset::where('brand','Dove')->sole();
  $this->actingAs($hod)->get($this->page('assets',['asset_brand'=>'Dove']))->assertOk()->assertSee('Dove display')->assertDontSee('Other display')->assertSee(route('portal.assets.edit',$asset),false);$this->get(route('portal.assets.edit',$asset))->assertOk();
 }
}
