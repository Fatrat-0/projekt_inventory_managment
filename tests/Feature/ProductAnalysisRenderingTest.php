<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ProductAnalysisRenderingTest extends TestCase
{
    public function test_each_analysis_field_renders_only_its_own_exact_text(): void
    {
        $item = [
            'id'=>1, 'name'=>'Próbatermék', 'sku'=>'RENDER-1', 'category'=>'Próbakategória',
            'quantity'=>140, 'physical'=>140, 'available'=>100,'external_in'=>8,'external_out'=>3,'low'=>false, 'price'=>'38000.00', 'value'=>'5320000.00',
            'movement_count'=>1, 'new'=>false, 'never_moved'=>false,
            'share'=>'80%', 'cumulative'=>'95%', 'class'=>'A',
        ];
        foreach ([
            'identity'=>'Próbatermék RENDER-1', 'category'=>'Próbakategória', 'quantity'=>'140 db',
            'available'=>'100 db','external_in'=>'8 db','external_out'=>'3 db','status'=>'Van készlet Van könyvelt mozgás',
            'price'=>'38 000 Ft', 'value'=>'5 320 000 Ft',
            'shares'=>'Egyedi: 80% Kumulált: 95%', 'class'=>'A',
        ] as $field=>$expected) {
            $html = view('products.analysis-field', compact('item', 'field'))->render();
            $this->assertSame($expected, $this->text($html), $field);
        }
        $item['available']=null;
        $this->assertSame('Nem állapítható meg',$this->text(view('products.analysis-field',['item'=>$item,'field'=>'available'])->render()));
        $this->assertSame('Van készlet Ismeretlen elérhetőség Van könyvelt mozgás',$this->text(view('products.analysis-field',['item'=>$item,'field'=>'status'])->render()));
        $item['value'] = null;
        $this->assertSame('Nem állapítható meg', $this->text(view('products.analysis-field', ['item'=>$item, 'field'=>'value'])->render()));
        foreach (['zero'=>'Nulla értékű', 'unknown'=>'Nem besorolható'] as $class=>$expected) {
            $item['class']=$class;
            $this->assertSame($expected, $this->text(view('products.analysis-field', ['item'=>$item, 'field'=>'class'])->render()));
        }
        $item['share']=$item['cumulative']=null;
        $this->assertSame('Egyedi: Nem értelmezhető Kumulált: Nem értelmezhető', $this->text(view('products.analysis-field', ['item'=>$item, 'field'=>'shares'])->render()));
        $item['movement_count']=0; $item['new']=$item['never_moved']=true;
        $this->assertSame('Próbatermék RENDER-1 Mozgás nélkül az időszakban · Pozitív készlettel · Új termék · Nincs ismert könyvelt mozgás', $this->text(view('products.analysis-field', ['item'=>$item, 'field'=>'identity'])->render()));
        $item['physical']=0;
        $this->assertStringContainsString('Készlet nélkül', $this->text(view('products.analysis-field', ['item'=>$item, 'field'=>'identity'])->render()));
    }

    public function test_no_view_leaves_raw_blade_control_flow_in_compiled_html(): void
    {
        $failures=[];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) continue;
            $compiled=Blade::compileString(file_get_contents($file->getPathname()));
            foreach (token_get_all($compiled) as $token) {
                if (is_array($token) && $token[0]===T_INLINE_HTML && preg_match('/@(break|case|default|switch|endswitch|if|elseif|else|endif|foreach|endforeach|forelse|endforelse|for|endfor|while|endwhile|isset|endisset|empty|endempty|unless|endunless|include|includeIf|includeWhen|includeUnless|includeFirst|extends|section|endsection|yield|csrf|method|error|enderror|can|endcan|cannot|endcannot|auth|endauth|guest|endguest|selected|checked|disabled|readonly|required|props|endphp)\b/', $token[1], $match)) {
                    $failures[]=$file->getPathname().': '.$match[0];
                }
            }
        }
        $this->assertSame([], $failures);
    }

    public function test_unknown_zero_and_empty_abc_render_an_explicit_state_without_a_plot(): void
    {
        foreach ([[],[0],[null,1]] as $values) {
            $items=array_map(fn($value,$index)=>['id'=>$index+1,'value'=>$value,'name'=>'Próbatermék','sku'=>'P-'.$index],$values,array_keys($values));
            $classification=\App\Support\AbcClassification::classify($items);
            $abcChart=\App\Support\ProductAnalysisPresentation::abc($classification,'80','95');
            $html=view('products.abc-chart',compact('classification','abcChart'))->render();
            $this->assertStringNotContainsString('data-abc-plot',$html);
            $this->assertStringContainsString('Nulla vagy nem teljesen ismert összeg',$this->text($html));
        }
    }

    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<\//', ' </', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
