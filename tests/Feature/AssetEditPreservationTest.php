<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{User,Asset};
class AssetEditPreservationTest extends TestCase {
 use RefreshDatabase;
 public function test_editing_a_legacy_warehouse_asset_preserves_condition_status_and_inactive_assignee():void {
  $admin=User::factory()->create(['access_role'=>'super_admin','status'=>'active']);$inactive=User::factory()->create(['status'=>'inactive']);
  $asset=Asset::create(['name'=>'Legacy display','type'=>'Equipment','condition'=>'GOOD','status'=>'SPRAY,BODY WORK','assigned_to'=>$inactive->id,'is_warehouse_tracked'=>true,'warehouse_quantity'=>3,'warehouse_location'=>'Accra']);
  $response=$this->actingAs($admin)->get(route('portal.assets.edit',$asset))->assertOk();
  $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xp=new \DOMXPath($dom);
  foreach(['condition'=>'GOOD','status'=>'SPRAY,BODY WORK','assigned_to'=>(string)$inactive->id] as $name=>$value){$option=$xp->query('//select[@name="'.$name.'"]/option[@selected]')->item(0);$this->assertNotNull($option);$this->assertSame($value,$option->getAttribute('value'));}
  $response->assertSee('Warehouse Assets')->assertSee('(inactive)');
  $this->patch(route('portal.assets.update',$asset),['name'=>'Legacy display updated','type'=>'Equipment','condition'=>'GOOD','status'=>'SPRAY,BODY WORK','assigned_to'=>$inactive->id,'warehouse_quantity'=>3,'warehouse_location'=>'Accra','is_warehouse_tracked'=>1])->assertRedirect()->assertSessionHasNoErrors();
  $asset->refresh();$this->assertSame('GOOD',$asset->condition);$this->assertSame('SPRAY,BODY WORK',$asset->status);$this->assertSame($inactive->id,(int)$asset->assigned_to);$this->assertSame(3,$asset->warehouse_quantity);
  $this->patch(route('portal.assets.update',$asset),['name'=>$asset->name,'type'=>'Equipment','condition'=>'Invented condition','status'=>$asset->status,'is_warehouse_tracked'=>1])->assertSessionHasErrors('condition');
 }
 public function test_an_unrecorded_condition_does_not_default_to_new():void {
  $admin=User::factory()->create(['access_role'=>'super_admin','status'=>'active']);$asset=Asset::create(['name'=>'Unknown condition','type'=>'Equipment','status'=>'Available','condition'=>'','is_warehouse_tracked'=>true,'warehouse_quantity'=>1]);
  $r=$this->actingAs($admin)->get(route('portal.assets.edit',$asset))->assertOk();$dom=new \DOMDocument;@$dom->loadHTML($r->getContent());$xp=new \DOMXPath($dom);$this->assertSame('',$xp->query('//select[@name="condition"]/option[@selected]')->item(0)->getAttribute('value'));
 }
}
