<?php
namespace Tests\Feature;
use App\Models\{User,ActionPoint};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ActionPointsWorkflowTest extends TestCase {
 use RefreshDatabase;
 public function test_staff_can_edit_change_status_and_delete_then_refresh_only_action_points():void {
  $u=User::factory()->create(['status'=>'active']);$assignee=User::factory()->create(['status'=>'active']);
  $this->withoutMiddleware(\App\Http\Middleware\EnsureUserIsClockedIn::class)->actingAs($u);
  $this->postJson(route('portal.action-points.store'),['action_point'=>'Prepare the meeting follow up','assignee_id'=>$assignee->id,'status'=>'pending'])->assertOk();$item=ActionPoint::sole();
  $this->patchJson(route('portal.action-points.update',$item),['action_point'=>'Updated meeting decision','assignee_id'=>$assignee->id,'status'=>'in_progress','comments'=>'Supplier response received'])->assertOk();
  $this->get(route('portal.action-points.table'))->assertOk()->assertSee('Updated meeting decision')->assertSee('Supplier response received')->assertDontSee('Weekly Department Reports');
  $this->postJson(route('portal.action-points.update',$item),['_method'=>'PATCH','status'=>'done'])->assertOk()->assertJsonPath('status','done');
  $this->deleteJson(route('portal.action-points.destroy',$item))->assertOk();
  $this->get(route('portal.action-points.table'))->assertOk()->assertDontSee('Updated meeting decision');
  $this->assertDatabaseCount('action_points',0);
 }
 public function test_staff_without_attendance_can_complete_actions_and_reload_the_archive():void {
  $staff=User::factory()->create(['name'=>'Ordinary Staff','access_role'=>'staff','status'=>'active']);
  $point=ActionPoint::create(['action_point'=>'Retain this action','status'=>'pending','created_by'=>$staff->id]);
  $this->actingAs($staff)->withHeader('X-Test-Enforce-ClockIn','1')->postJson(route('portal.action-points.update',$point),['_method'=>'PATCH','status'=>'done'])
   ->assertOk()->assertJsonPath('status','done');
  $this->assertSame('done',$point->fresh()->status);
  $this->get(route('portal.action-points.table'))->assertOk()->assertDontSee('Retain this action');
  $this->get(route('portal.action-points.archive'))->assertOk()->assertSee('Retain this action');
  $this->assertDatabaseCount('attendance',0);
 }
}
