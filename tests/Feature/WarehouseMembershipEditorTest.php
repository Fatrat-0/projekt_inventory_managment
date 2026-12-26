<?php
namespace Tests\Feature;

use App\Models\{User,Warehouse};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WarehouseMembershipEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_edit_and_assignment_context_reuse_one_editor_without_issuing_existing_accounts_again(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);$target=User::factory()->create();$warehouse=Warehouse::factory()->create();
        $target->addWarehouseMembership($warehouse->getKey(),['requester']);
        $this->actingAs($admin);
        $create=$this->get(route('users.create'))->assertOk();
        $this->assertSame(1,substr_count($create->getContent(),'data-membership-editor'));
        $this->assertTrue(str_contains($create->getContent(),'Helyi szerepkörök súgója'),'A közös súgó hiányzik.');
        $this->assertTrue(str_contains($create->getContent(),'password_delivery'),'Új fióknál szükséges a kiadási mód.');
        $edit=$this->get(route('users.edit',$target))->assertOk();
        $this->assertSame(1,substr_count($edit->getContent(),'data-membership-editor'));
        $this->assertFalse(str_contains($edit->getContent(),'name="password_delivery"'),'Meglévő fiók nem adható ki újra ezen az űrlapon.');
        $this->assertTrue(str_contains($edit->getContent(),'Jelszókezelés'),'A meglévő jelszókezelési tájékoztatás hiányzik.');
        $context=\App\Support\ListingReturnContext::encode('users.index',['assign_warehouse'=>$warehouse->getKey()]);
        $assignment=$this->get(route('users.edit',['user'=>$target,'context'=>$context,'assign_warehouse'=>$warehouse->getKey()]))->assertOk();
        $this->assertTrue(str_contains($assignment->getContent(),'Hozzárendelési raktár:'),'A hozzárendelési kontextus hiányzik.');
        $this->assertSame(['requester'],$target->fresh()->warehouseMemberships->sole()->roleCodes());
    }

    public function test_scoped_manager_and_worker_cannot_write_memberships_and_forged_roles_preserve_stored_state(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);$manager=User::factory()->create(['role'=>'manager']);$worker=User::factory()->create();$target=User::factory()->create();
        $warehouse=Warehouse::factory()->create();$manager->addWarehouseMembership($warehouse->getKey(),['supervisor']);$target->addWarehouseMembership($warehouse->getKey(),['requester']);
        $payload=['name'=>$target->name,'email'=>$target->email,'role'=>'worker','lock_version'=>$target->fresh()->lock_version,'memberships'=>[['warehouse_id'=>$warehouse->getKey(),'roles'=>['supervisor']]]];
        foreach([$manager,$worker] as $actor){
            $this->actingAs($actor)->get(route('users.edit',$target))->assertForbidden();
            $this->patchJson(route('users.update',$target),$payload)->assertForbidden();
            $this->assertSame(['requester'],$target->fresh()->warehouseMemberships->sole()->roleCodes());
        }
        $this->actingAs($admin)->patchJson(route('users.update',$target),array_replace($payload,['memberships'=>[['warehouse_id'=>$warehouse->getKey(),'roles'=>['admin']]]]))->assertUnprocessable()->assertJsonValidationErrors('memberships.0.roles.0');
        $this->assertSame(['requester'],$target->fresh()->warehouseMemberships->sole()->roleCodes());
        $this->assertSame($payload['lock_version'],$target->fresh()->lock_version);
    }
}
