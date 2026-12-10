<?php
namespace Tests\Support;

use Dompdf\{Canvas,Dompdf,Frame};

/** Observes the actual Dompdf paint pass, in PDF points, not browser CSS or template strings. */
trait ChecksPdfSignatureGeometry
{
    private array $signatureFrames = [];

    private function trackSignatureGeometry(): void
    {
        $this->app->resolving('dompdf',function(Dompdf $dompdf){
            $dompdf->setCallbacks([['event'=>'end_frame','f'=>function(Frame $frame,Canvas $canvas){
                $node=$frame->get_node();if(!$node instanceof \DOMElement)return;
                $classes=explode(' ',$node->getAttribute('class'));
                foreach(['signature-cell','signature-line','signature-label','signature-preceding'] as $class) {
                    if(!in_array($class,$classes,true))continue;
                    [$x,$y,$width,$height]=$frame->get_border_box();
                    $this->signatureFrames[$class][]=['page'=>$canvas->get_page_number(),'x'=>$x,'y'=>$y,'width'=>$width,'height'=>$height,'border'=>(float)$frame->get_style()->border_top_width,'text'=>trim($node->textContent)];
                }
            }]]);
        });
    }

    private function assertSignatureGeometry(): void
    {
        $lines=$this->signatureFrames['signature-line']??[];
        $cells=$this->signatureFrames['signature-cell']??[];
        $labels=$this->signatureFrames['signature-label']??[];
        $this->assertCount(count($lines),$labels);$this->assertCount(count($lines),$cells);
        foreach($lines as $i=>$line) {
            $cell=$cells[$i];$label=$labels[$i];
            $this->assertSame($cell['page'],$line['page']);$this->assertSame($line['page'],$label['page']);
            $this->assertEqualsWithDelta(0.5,$line['border'],0.01);
            $this->assertLessThanOrEqual(65*72/25.4+0.1,$line['width']);
            $this->assertGreaterThan(0,$line['width']);
            $this->assertGreaterThanOrEqual($cell['x']-0.1,$line['x']);
            $this->assertLessThanOrEqual($cell['x']+$cell['width']+0.1,$line['x']+$line['width']);
            $this->assertEqualsWithDelta($cell['x']+$cell['width']/2,$line['x']+$line['width']/2,0.2);
            $this->assertEqualsWithDelta($line['x']+$line['width']/2,$label['x']+$label['width']/2,0.2);
            $this->assertEqualsWithDelta(1*72/25.4,$label['y']-($line['y']+$line['height']),0.2);
            if($i) $this->assertLessThanOrEqual($line['x'], $lines[$i-1]['x']+$lines[$i-1]['width']);
        }
    }
}
