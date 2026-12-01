<x-pdf-preview id="movement-journal-pdf" :url="route('export.movements', $filters)"
    title="Mozgásnapló PDF beállításai" button-label="Napló (PDF)"
    :options="['orientation'=>'portrait','document_title'=>'','show_warehouse'=>true,'show_reference'=>true,'show_partner'=>true,'show_user'=>true,'show_summary'=>true,'show_signatures'=>true]"
    :checkboxes="['show_warehouse'=>'Érintett raktár oszlop','show_reference'=>'Hivatkozás / Megjegyzés oszlop','show_partner'=>'Partner neve a rögzítéskor','show_user'=>'Rögzítő felhasználó neve','show_summary'=>'Forgalmi összesítő táblázat','show_signatures'=>'Aláírási mezők']"
    description="A teljes szűrt mozgásnapló; a belső fuvaros átadás és átvétel külön is szerepel az összesítőben." />
