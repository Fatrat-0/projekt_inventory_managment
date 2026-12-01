@props(['id', 'url', 'type', 'title', 'label' => 'PDF-kimutatás', 'selects' => []])
<x-pdf-preview :$id :$url :$title :button-label="$label" :options="\App\Support\ReportPdfOptions::defaults($type)" :checkboxes="\App\Support\ReportPdfOptions::SECTIONS[$type]" :$selects
    :content-blocks="\App\Support\ReportPdfOptions::contentBlocks($type)" :visible-when="$type === 'category' ? ['show_transit'=>'show_details'] : []"
    description="Az export a teljes szűrt eredményt vagy a kiválasztott konkrét feladatot tartalmazza. A PDF-beállítások nem módosítják a listanézet mezőit." />
