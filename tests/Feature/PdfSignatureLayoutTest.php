<?php
namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\{TestCase,Support\ChecksPdfSignatureGeometry};

class PdfSignatureLayoutTest extends TestCase
{
    use ChecksPdfSignatureGeometry;

    public static function layouts(): array
    {
        $cases=[];foreach(['portrait','landscape'] as $orientation)foreach([1,2,3] as $count)foreach([false,true] as $nearEnd){$cases[$orientation.'-'.$count.'-'.(int)$nearEnd]=[$orientation,$count,$nearEnd];}return $cases;
    }

    #[DataProvider('layouts')]
    public function test_actual_pdf_keeps_physical_signature_dimensions_and_labels_together(string $orientation,int $count,bool $nearEnd): void
    {
        $this->trackSignatureGeometry();
        $pageHeight=$orientation==='portrait'?841.89:595.28;
        $contentHeight=$nearEnd?$pageHeight-100:100;
        $labels=array_map(fn($i)=>'Aláíró '.$i,range(1,$count));
        $html='<html><head><meta charset="UTF-8">'.view('pdf.shared-style')->render().'</head><body><div class="signature-preceding" style="height:'.$contentHeight.'pt">Előző dokumentumtartalom</div>'.view('pdf.signatures',['signatureLabels'=>$labels])->render().'</body></html>';
        $pdf=Pdf::loadHTML($html)->setPaper('a4',$orientation);$bytes=$pdf->output();
        $this->assertStringStartsWith('%PDF-',$bytes);$this->assertCount($count,$this->signatureFrames['signature-line']??[]);$this->assertSignatureGeometry();
        foreach($this->signatureFrames['signature-line'] as $line)if($count<=2)$this->assertEqualsWithDelta(65*72/25.4,$line['width'],0.2);
        $before=$this->signatureFrames['signature-preceding'][0];$line=$this->signatureFrames['signature-line'][0];
        if($before['page']===$line['page'])$this->assertEqualsWithDelta(13*72/25.4,$line['y']-$before['y']-$before['height'],0.5);
        $pages=$pdf->getDomPDF()->getCanvas()->get_page_count();$this->assertLessThanOrEqual(2,$pages);
        $this->assertSame($pages,max(array_column($this->signatureFrames['signature-label'],'page')));
        $this->assertSame($nearEnd?2:1,$pages,json_encode($this->signatureFrames));
    }
}
