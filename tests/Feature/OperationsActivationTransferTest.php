<?php
namespace Tests\Feature;
use App\Models\{User,OperationsDataTransfer,OperationsReportSubmission,PerformanceRegister};
use App\Services\{BrandedSpreadsheet,OperationsReporting};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
class OperationsActivationTransferTest extends TestCase {
 use RefreshDatabase;
 protected function setUp():void{parent::setUp();$this->travelTo(now()->setDate(2026,11,27)->setTime(12,0));}
 private function person(string $role='staff'):User{return User::factory()->create(['status'=>'active','department'=>'operations_projects','access_role'=>$role,'job_level'=>$role]);}
 private function workbook(array $rows):UploadedFile {$bytes=app(BrandedSpreadsheet::class)->xlsx($rows);return UploadedFile::fake()->createWithContent('activation-import.xlsx',$bytes);}
 public function test_excel_preview_submission_hod_review_and_dashboard_population_are_end_to_end():void {
  $staff=$this->person();$hod=$this->person('manager');$this->actingAs($staff);
  $file=$this->workbook([['Activation','Client','Project','Brand','Location','Start date','End date','Status','Remarks'],['Workbook launch','Client A','Launch','Dove','Accra','27/11/2026','28/11/2026','planned','Ready for review']]);
  $this->post(route('portal.operations.activation-transfers.preview'),['file'=>$file,'week'=>'2026-11-23','date_format'=>'d/m/Y'])->assertSessionHasNoErrors()->assertRedirect();
  $transfer=OperationsDataTransfer::sole();$this->assertSame('preview',$transfer->state);$this->assertDatabaseCount('operations_report_submissions',0);$this->assertDatabaseCount('performance_registers',0);
  $this->get(route('portal.operations.activation-transfers.index',['transfer'=>$transfer->id]))->assertOk()->assertSee('Workbook launch')->assertSee('2026-11-27');
  $this->post(route('portal.operations.activation-transfers.preview'),['file'=>$file,'week'=>'2026-11-23','date_format'=>'d/m/Y'])->assertRedirect();$this->assertDatabaseCount('operations_data_transfers',1);
  $submit=route('portal.operations.activation-transfers.submit',$transfer);$this->post($submit,['revision'=>1])->assertSessionHasNoErrors()->assertRedirect();$this->post($submit,['revision'=>1])->assertRedirect();$this->assertDatabaseCount('operations_report_submissions',1);
  $entry=OperationsReportSubmission::sole();$this->assertSame('pending',$entry->state);$this->assertSame($staff->id,$entry->payload['owner_id']);
  $dash=route('dashboard',['weekly_department'=>'operations_projects','ops_tab'=>'projects','report_date'=>'2026-11-23']);$this->get($dash)->assertOk()->assertDontSee('Workbook launch');
  $this->post(route('portal.operations.reporting.review',$entry),['revision'=>1,'decision'=>'approve'])->assertForbidden();
  $this->actingAs($hod)->post(route('portal.operations.reporting.review',$entry),['revision'=>1,'decision'=>'approve'])->assertSessionHasNoErrors()->assertRedirect();
  $this->get($dash)->assertOk()->assertSee('Workbook launch');$this->assertDatabaseCount('performance_registers',1);
  $this->get(route('portal.operations.activation-transfers.index',['transfer'=>$transfer->id]))->assertOk()->assertSee('1 / 1 rows approved');
 }
 private function submittedImport():array {
  $staff=$this->person();$hod=$this->person('manager');$this->actingAs($staff)->post(route('portal.operations.activation-transfers.preview'),['file'=>$this->workbook([['Activation','Start Date','End Date','Report Shared','Project Lead','Reporting week'],['Historical activation','04/01/2026','04/01/2026','Yes','Original lead','2025-12-29'],['Current activation','30/11/2026','30/11/2026','No','Another lead','2026-11-30'],['Future activation','14/12/2026','14/12/2026','','','2026-12-14']]),'week'=>'2026-11-30','date_format'=>'d/m/Y'])->assertSessionHasNoErrors();
  $t=OperationsDataTransfer::sole();$this->post(route('portal.operations.activation-transfers.submit',$t),['revision'=>1])->assertSessionHasNoErrors();return [$staff,$hod,$t->fresh()];
 }
 public function test_hod_can_publish_the_import_once_and_both_table_and_overview_use_all_approved_rows():void {
  [$staff,$hod,$t]=$this->submittedImport();$url=route('portal.operations.activation-transfers.approve-import',$t);
  $this->post($url,['revision'=>$t->revision,'confirm_reviewed'=>1])->assertForbidden();
  $this->actingAs($hod)->get(route('portal.operations.activation-transfers.index',['transfer'=>$t->id]))->assertOk()->assertSee('Approve &amp; Publish Import',false)->assertSee('weekly_from=2025-12-29',false)->assertSee('weekly_to=2026-12-20',false);
  $this->post($url,['revision'=>$t->revision])->assertSessionHasErrors('confirm_reviewed');$this->assertDatabaseCount('performance_registers',0);
  $first=OperationsReportSubmission::first();$this->post(route('portal.operations.reporting.review',$first),['revision'=>1,'decision'=>'approve'])->assertSessionHasNoErrors();
  $this->post($url,['revision'=>$t->revision,'confirm_reviewed'=>1])->assertSessionHasNoErrors();
  $this->assertSame('approved',$t->fresh()->state);$this->assertSame($hod->id,$t->fresh()->reviewed_by);$this->assertDatabaseCount('performance_registers',3);$this->assertSame(3,OperationsReportSubmission::where('state','published')->count());
  $this->post($url,['revision'=>$t->revision,'confirm_reviewed'=>1])->assertSessionHasNoErrors();$this->assertDatabaseCount('performance_registers',3);
  $range=['weekly_department'=>'operations_projects','ops_tab'=>'projects','weekly_from'=>'2025-12-29','weekly_to'=>'2026-12-20'];$this->get(route('dashboard',$range))->assertOk()->assertSee('Historical activation')->assertSee('Current activation')->assertSee('Future activation');
  $request=\Illuminate\Http\Request::create('/portal/operations','GET',['ops_tab'=>'overview','weekly_from'=>'2025-12-29','weekly_to'=>'2026-12-20']);$request->setUserResolver(fn()=>$hod);$request->setRouteResolver(fn()=>app('router')->getRoutes()->getByName('portal.operations'));app()->instance('request',$request);
  $data=app(OperationsReporting::class)->build($request);$this->assertSame(3,$data['summary']['activations']);$this->assertSame(1,$data['summary']['activation_reports_shared']);$this->assertSame(3,$data['overviewCharts']['activations']);$this->assertSame(1,$data['breakdowns']['Project Lead']['Original lead']);
 }
 public function test_batch_approval_rejects_modified_or_stale_imports_without_partial_publication():void {
  [$staff,$hod,$t]=$this->submittedImport();$url=route('portal.operations.activation-transfers.approve-import',$t);$this->actingAs($hod);
  $this->post($url,['revision'=>1,'confirm_reviewed'=>1])->assertStatus(409);
  $entry=OperationsReportSubmission::latest('id')->first();$payload=$entry->payload;$payload['title']='Changed after workbook review';$entry->update(['payload'=>$payload]);
  $this->post($url,['revision'=>$t->revision,'confirm_reviewed'=>1])->assertStatus(409);$this->assertDatabaseCount('performance_registers',0);$this->assertSame(3,OperationsReportSubmission::where('state','pending')->count());$this->assertSame('submitted',$t->fresh()->state);
 }
 public function test_blocked_individual_and_import_approvals_keep_the_request_visible_and_pending():void {
  [$staff,$hod,$t]=$this->submittedImport();$entry=OperationsReportSubmission::first();$this->actingAs($hod)->withHeader('X-Test-Enforce-ClockIn','1');
  $this->post(route('portal.operations.activation-transfers.approve-import',$t),['revision'=>$t->revision,'confirm_reviewed'=>1])->assertRedirect(route('portal.operations.activation-transfers.index',['transfer'=>$t->id]))->assertSessionHasErrors('attendance');
  $this->post(route('portal.operations.reporting.review',$entry),['revision'=>1,'decision'=>'approve'])->assertSessionHasErrors('attendance');
  $export=OperationsDataTransfer::create(['submitted_by'=>$staff->id,'type'=>'export','state'=>'pending','format'=>'xlsx','payload'=>['rows'=>[],'headings'=>[]]]);
  $this->post(route('portal.operations.activation-transfers.review',$export),['revision'=>1,'decision'=>'approve'])->assertRedirect(route('portal.operations.activation-transfers.index',['transfer'=>$export->id]))->assertSessionHasErrors('attendance');
  $this->assertDatabaseCount('performance_registers',0);$this->assertSame('pending',$entry->fresh()->state);$this->assertSame('submitted',$t->fresh()->state);$this->assertSame('pending',$export->fresh()->state);
 }
 public function test_common_excel_date_representations_are_parsed_without_guessing_numeric_order():void {
  $staff=$this->person();$parser=app(\App\Services\OperationsActivationImport::class);
  foreach(['30/11/2026','30/11/26','30-11-2026','30.11.2026','30 Nov 2026','30-Nov-26','November 30, 2026','30th November 2026','2026-11-30','2026-11-30T09:30:00Z','2026-11-30 09:30:00'] as $date){
   $file=$this->workbook([['Activation / Project','Start Date'],['Date check',$date]]);
   $result=$parser->parse($file->getRealPath(),'xlsx',$staff,'2026-11-30');$this->assertSame('2026-11-30',$result['rows'][0]['data']['starts_on'],$date);
  }
  foreach([['1/2/26','d/m/Y','2026-02-01'],['1/2/26','m/d/Y','2026-01-02'],['11/30/2026','m/d/Y','2026-11-30'],['46356.5','d/m/Y','2026-11-30']] as [$date,$format,$expected]){
   $file=$this->workbook([['Activation','Start Date'],['Date check',$date]]);$this->assertSame($expected,$parser->parse($file->getRealPath(),'xlsx',$staff,'2026-11-30',$format)['rows'][0]['data']['starts_on']);
  }
 }
 public function test_invalid_dates_identify_the_exact_row_column_and_value_without_creating_a_preview():void {
  $this->actingAs($this->person());
  foreach(['31/02/2026','11/30/2026','30 Novemberish 2026','TBC'] as $date){
   $this->post(route('portal.operations.activation-transfers.preview'),['file'=>$this->workbook([['Activation','End Date'],['Invalid date check',$date]]),'week'=>'2026-11-30','date_format'=>'d/m/Y'])->assertSessionHasErrors(['file'=>'Row 2: End Date "'.$date.'" is not a valid date. Use YYYY-MM-DD, a date such as 30 Nov 2026, or day/month/year. For numeric dates, check the workbook date-format selection.']);
   $this->assertDatabaseCount('operations_data_transfers',0);
  }
 }
 public function test_excel_1904_calendar_is_scoped_to_each_workbook():void {
  $staff=$this->person();$parser=app(\App\Services\OperationsActivationImport::class);$file=$this->workbook([['Activation','Start Date'],['Date check',1]]);
  $zip=new \ZipArchive;$zip->open($file->getRealPath());$xml=$zip->getFromName('xl/workbook.xml');$zip->addFromString('xl/workbook.xml',str_replace('<sheets>','<workbookPr date1904="1"/><sheets>',$xml));$zip->close();
  $this->assertSame('1904-01-02',$parser->parse($file->getRealPath(),'xlsx',$staff,'2026-11-30')['rows'][0]['data']['starts_on']);
  $csv=tempnam(sys_get_temp_dir(),'ops-date');file_put_contents($csv,"Activation,Start Date\nDate check,1\n");
  try{$this->assertSame('1900-01-01',$parser->parse($csv,'csv',$staff,'2026-11-30')['rows'][0]['data']['starts_on']);}finally{unlink($csv);}
 }
 public function test_requested_tracker_headers_import_and_export_every_field_after_approval():void {
  $staff=$this->person();$hod=$this->person('manager');$columns=app(\App\Services\OperationsActivationImport::class)->trackerColumns();
  $expected=['Brand','Client','Location','Outlet','Activation / Project','Start Date','End Date','Duration (Days)','Project Lead','Report Shared','Report Pending','Status','Remarks'];$this->assertSame($expected,array_values($columns));
  $values=['Dove','Client A','Accra','Mall','Requested headers launch','27/11/2026','28/11/2026',2,'Salisu Ibrahim','No','Final report','Ongoing','Review requested'];
  $this->actingAs($staff)->post(route('portal.operations.activation-transfers.preview'),['file'=>$this->workbook([$expected,$values]),'week'=>'2026-11-23','date_format'=>'d/m/Y'])->assertSessionHasNoErrors();$t=OperationsDataTransfer::sole();$this->assertSame([],$t->payload['unmapped']);$this->assertSame('Salisu Ibrahim',$t->payload['rows'][0]['data']['source_project_lead']);$this->assertSame($staff->id,$t->payload['rows'][0]['owner_id']);
  $this->post(route('portal.operations.activation-transfers.submit',$t),['revision'=>1])->assertSessionHasNoErrors();$entry=OperationsReportSubmission::sole();$this->assertDatabaseCount('performance_registers',0);
  $this->actingAs($hod)->post(route('portal.operations.reporting.review',$entry),['revision'=>1,'decision'=>'approve'])->assertSessionHasNoErrors();$row=PerformanceRegister::sole();$this->assertSame('Final report',$row->data['report_pending']);$this->assertSame('No',$row->data['report_shared']);
  $html=$this->get(route('dashboard',['weekly_department'=>'operations_projects','ops_tab'=>'projects','report_date'=>'2026-11-23']))->assertOk()->getContent();$dom=new \DOMDocument;@$dom->loadHTML($html);$xp=new \DOMXPath($dom);$headers=[];foreach($xp->query('//*[@id="ops-table-activation"]//thead/tr/th') as $th)$headers[]=trim(str_replace('↕','',$th->textContent));$this->assertSame($expected,$headers);$this->assertStringContainsString('Requested headers launch',$html);
  $this->post(route('portal.operations.activation-transfers.export'),['format'=>'xlsx','columns'=>array_keys($columns),'report_date'=>'2026-11-23'])->assertSessionHasNoErrors();$export=OperationsDataTransfer::where('type','export')->sole();$this->assertSame($expected,$export->payload['headings']);$this->assertEquals(2,$export->payload['rows'][0][7]);$this->assertSame('Final report',$export->payload['rows'][0][10]);
 }
 public function test_manager_imports_also_require_hod_review_and_invalid_files_never_partially_submit():void {
  $u=$this->person('manager');$this->actingAs($u);
  $this->post(route('portal.operations.activation-transfers.preview'),['file'=>$this->workbook([['Activation','Start date'],['Bad row','31/02/2026']]),'week'=>'2026-11-23','date_format'=>'d/m/Y'])->assertSessionHasErrors('file');$this->assertDatabaseCount('operations_data_transfers',0);
  $this->post(route('portal.operations.activation-transfers.preview'),['file'=>$this->workbook([['Activation','Unsupported detail'],['HOD imported launch','Unknown value']]),'week'=>'2026-11-23','date_format'=>'d/m/Y'])->assertSessionHasNoErrors();$t=OperationsDataTransfer::sole();
  $this->post(route('portal.operations.activation-transfers.submit',$t),['revision'=>1])->assertSessionHasErrors('accept_unmapped');
  $this->post(route('portal.operations.activation-transfers.submit',$t),['revision'=>1,'accept_unmapped'=>1])->assertSessionHasNoErrors();$this->assertSame('pending',OperationsReportSubmission::sole()->state);$this->assertDatabaseCount('performance_registers',0);
 }
 public function test_export_requires_hod_approval_preserves_filter_scope_and_freezes_the_reviewed_data():void {
  $staff=$this->person();$hod=$this->person('manager');$other=$this->person();$base=['department'=>'operations_projects','kind'=>'activation','owner_id'=>$staff->id,'submitted_by'=>$hod->id,'approved_by'=>$hod->id,'approved_at'=>now(),'period_start'=>'2026-11-23','period_end'=>'2026-11-29','status'=>'completed'];
  $record=PerformanceRegister::create($base+['reference'=>'TEST-'.\Illuminate\Support\Str::ulid(),'title'=>'Exported activation','data'=>['brand'=>'Dove','location'=>'Accra']]);PerformanceRegister::create($base+['reference'=>'TEST-'.\Illuminate\Support\Str::ulid(),'title'=>'Excluded activation','data'=>['brand'=>'Other']]);
  $this->actingAs($staff)->post(route('portal.operations.activation-transfers.export'),['format'=>'xlsx','columns'=>['title','brand','owner'],'report_date'=>'2026-11-23','report_period'=>'week','ops_tables'=>['activation'=>['field'=>'data->brand','value'=>'Dove']]])->assertSessionHasNoErrors()->assertRedirect();$t=OperationsDataTransfer::sole();$this->assertCount(1,$t->payload['rows']);
  $download=route('portal.operations.activation-transfers.download',$t);$this->get($download)->assertForbidden();$this->post(route('portal.operations.activation-transfers.review',$t),['revision'=>1,'decision'=>'approve'])->assertForbidden();
  $this->actingAs($hod)->get(route('portal.operations.activation-transfers.index',['transfer'=>$t->id]))->assertOk()->assertSee('Exported activation')->assertDontSee('Excluded activation');
  $this->post(route('portal.operations.activation-transfers.review',$t),['revision'=>1,'decision'=>'approve'])->assertRedirect()->assertSessionHasNoErrors();
  $record->update(['title'=>'Changed after approval']);$r=$this->actingAs($staff)->get($download)->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');$this->assertStringStartsWith('PK',$r->getContent());
  $path=tempnam(sys_get_temp_dir(),'ops-export');file_put_contents($path,$r->getContent());$csv=app(BrandedSpreadsheet::class)->csvForImport($path);unlink($path);$this->assertStringContainsString('Exported activation',$csv);$this->assertStringNotContainsString('Changed after approval',$csv);
  $this->actingAs($other)->get($download)->assertForbidden();$this->get(route('portal.operations.activation-transfers.index',['transfer'=>$t->id]))->assertNotFound();
  $this->actingAs($staff)->post(route('portal.operations.activation-transfers.export'),['format'=>'pdf','columns'=>['title','brand'],'report_date'=>'2026-11-23'])->assertRedirect()->assertSessionHasNoErrors();$pdf=OperationsDataTransfer::latest('id')->first();$this->actingAs($hod)->post(route('portal.operations.activation-transfers.review',$pdf),['revision'=>1,'decision'=>'approve'])->assertRedirect();$r=$this->actingAs($staff)->get(route('portal.operations.activation-transfers.download',$pdf))->assertOk()->assertHeader('Content-Type','application/pdf');$this->assertStringStartsWith('%PDF-',$r->getContent());
 }
 public function test_template_and_transfer_routes_are_restricted_to_operations_and_executives():void {
  $this->actingAs($this->person())->get(route('portal.operations.activation-transfers.template'))->assertOk();
  $this->actingAs(User::factory()->create(['status'=>'active','department'=>'creatives']))->get(route('portal.operations.activation-transfers.index'))->assertForbidden();
 }
}
