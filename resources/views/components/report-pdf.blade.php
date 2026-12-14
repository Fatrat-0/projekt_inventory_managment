@props(['id', 'url', 'type', 'title', 'label' => 'PDF-kimutatás', 'selects' => [], 'preferences'=>[]])
@php
    $description=match($type) {
        'partner-statistics'=>'Időszaki partnerforgalom a jogosult raktárkörben. A részletes lista minden szűrt találatot tartalmaz, lapozástól függetlenül.',
        'product-statistics','product-abc'=>'Az elemzési hatókör aktuális adatai; a részletes listák teljesek, lapozástól függetlenül. A lista szűrése nem sorolja újra az ABC-osztályokat.',
        'stock-statistics'=>'A dokumentum az alkalmazott elemzési hatókört követi.',
        'stock-shortages'=>'A teljes szűrt eredmény exportja, lapozástól függetlenül.',
        'replenishment'=>'Az adott célraktári készletsor döntés-előkészítő dokumentuma.',
        default=>'Az export a teljes szűrt eredményt vagy a kiválasztott konkrét feladatot tartalmazza. A PDF-beállítások nem módosítják a listanézet mezőit.',
    };
    $pdfOptions=array_replace(\App\Support\ReportPdfOptions::defaults($type),$preferences);
    $pdfCheckboxes=\App\Support\ReportPdfOptions::SECTIONS[$type];
    if(in_array($type,['product-statistics','product-abc'],true) && isset($readAccess) && !$readAccess->values()) {
        foreach(['show_value','show_abc','show_abc_chart','show_abc_details'] as $key) { unset($pdfCheckboxes[$key]); $pdfOptions[$key]=false; }
    }
    if ($type==='stock-statistics' && request()->attributes->get('business-read-network')) { unset($pdfCheckboxes['show_details']); $pdfOptions['show_details']=false; }
    $dependencies=\App\Support\ReportPdfOptions::dependencies($type);
    $ordered=[];
    foreach($pdfCheckboxes as $key=>$value) {
        if(isset($dependencies[$key])) continue;
        $ordered[$key]=$value;
        foreach($dependencies as $child=>$parent) if($parent===$key && isset($pdfCheckboxes[$child])) $ordered[$child]=$pdfCheckboxes[$child];
    }
    $pdfCheckboxes=$ordered;
@endphp
<x-pdf-preview :$id :$url :$title :button-label="$label" :options="$pdfOptions" :checkboxes="$pdfCheckboxes" :$selects
    :content-blocks="\App\Support\ReportPdfOptions::contentBlocks($type)" :visible-when="\App\Support\ReportPdfOptions::dependencies($type)"
    :quantity-summary-label="in_array($type,['product-statistics','product-abc'],true)?'Fő termékmutatók':'Fizikai és kitárolható készlet'" :description="$description" />
