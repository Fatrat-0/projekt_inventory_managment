<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_static_icons_reproduce_the_existing_vector_and_contain_two_valid_ico_frames(): void
    {
        $source=file_get_contents(resource_path('views/components/application-logo.blade.php'));
        $expected=trim(str_replace(['{{ $attributes }}','aria-hidden="true"'],['','width="40" height="40"'],$source));
        $svg=file_get_contents(public_path('favicon.svg'));
        $this->assertSame($expected,trim($svg));
        $this->assertStringNotContainsString('<script',$svg);$this->assertStringNotContainsString('href=',$svg);
        $this->assertStringContainsString('fill="#4f46e5"',$svg);
        $ico=file_get_contents(public_path('favicon.ico'));$header=unpack('vreserved/vtype/vcount',substr($ico,0,6));
        $this->assertSame(['reserved'=>0,'type'=>1,'count'=>2],$header);
        foreach([16,32] as $i=>$size){
            $entry=unpack('Cwidth/Cheight/Ccolors/Creserved/vplanes/vbits/Vlength/Voffset',substr($ico,6+16*$i,16));
            $this->assertSame($size,$entry['width']);$this->assertSame($size,$entry['height']);$this->assertSame(32,$entry['bits']);
            $this->assertLessThanOrEqual(strlen($ico),$entry['offset']+$entry['length']);
            $dib=unpack('Vheader/Vwidth/Vheight',substr($ico,$entry['offset'],12));
            $this->assertSame(['header'=>40,'width'=>$size,'height'=>$size*2],$dib);
        }
    }

    public function test_guest_and_authenticated_layouts_use_the_same_stable_local_icons(): void
    {
        $version=substr(hash_file('sha256',public_path('favicon.svg')),0,12);
        foreach(['/login','/forgot-password','/fiokmuvelet/invalid'] as $path){
            $response=$this->get($path);$response->assertSee('favicon.svg?v='.$version,false)->assertSee('favicon.ico?v='.$version,false);
        }
        $user=User::factory()->create()->fresh();$this->actingAs($user);
        foreach(['/profile','/profile/munkamenetek','/products'] as $path)$this->get($path)->assertOk()->assertSee('favicon.svg?v='.$version,false)->assertSee('favicon.ico?v='.$version,false);
    }
}
