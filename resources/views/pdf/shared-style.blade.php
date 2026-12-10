<style>
@page { margin: 30px 30px 48px; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.4; color: #202630; }
h1 { font-size: 21px; line-height: 1.2; margin: 0 0 7px; word-wrap: break-word; }
h2 { font-size: 13px; margin: 15px 0 7px; page-break-after: avoid; } h3 { font-size: 11px; page-break-after: avoid; }
p { margin: 5px 0; } table { border-collapse: collapse; width: 100%; table-layout: fixed; margin: 8px 0; }
thead { display: table-header-group; } tfoot { display: table-row-group; }
tr { page-break-inside: avoid; } th, td { padding: 6px; border: 1px solid #bec5cf; vertical-align: top; word-wrap: break-word; }
th { background: #e9edf2; text-align: left; font-size: 9px; } .number, .text-right { text-align: right; }
.muted { color: #556071; font-size: 9px; } .scope { border: 1px solid #cbd0d9; padding: 7px; margin: 8px 0; }
.warning { border-left: 3px solid #555; background: #f3f4f6; padding: 7px; }
.header { padding-bottom: 8px; border-bottom: 1px solid #485063; margin-bottom: 12px; }
.header .scope-line { font-size: 10px; font-weight: normal; }
.header h1 { text-align: left; border: 0; padding: 0; }
.footer { position: fixed; left: 0; right: 0; bottom: -30px; color: #556071; font-size: 8px; }
.page { float: right; } .page:before { content: counter(page); }
.metric { font-size: 13px; font-weight: bold; } .keep { page-break-inside: avoid; }
.bar { height: 6px; background: #e3e5ec; margin-top: 4px; } .bar-fill { height: 6px; background: #5146c8; }
.signatures { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 13mm 0 0; page-break-inside: avoid; }
.signatures td { border: 0; padding: 0 3mm; height: auto; text-align: center; vertical-align: top; }
.signature-block { page-break-inside: avoid; }
.signature-line { width: 65mm; max-width: 100%; height: 0; margin: 0 auto; border-top: 0.5pt solid #596579; }
/* Dompdf adds font leading above the glyphs: 1mm box gap gives about 2.86mm to visible text. */
.signature-label { margin-top: 1mm; text-align: center; }
.blank { height: 30px; }
.metric-grid { border-collapse: separate; border-spacing: 5px; margin: 7px -5px 12px; width: 100%; }
.metric-grid td { border: none; background: #f3f4f7; padding: 8px 10px; }
.metric-critical { color: #b42332; }
.metric-label { color: #556071; font-size: 10px; } .metric-value { font-size: 18px; font-weight: bold; margin-top: 3px; word-wrap: break-word; }
.chart-block { page-break-inside: avoid; border-top: 1px solid #dfe2e8; padding-top: 2px; margin-top: 12px; }
.chart-layout, .legend { margin: 5px 0; } .chart-layout > tbody > tr > td { border: none; padding: 4px; vertical-align: middle; }
.ring { width: 164px; height: 164px; }
.legend td { border: none; padding: 4px 3px; font-size: 10px; vertical-align: middle; }
.legend .amount { width: 27%; text-align: right; font-weight: bold; } .legend .percent { width: 20%; text-align: right; color: #556071; }
.swatch { display: inline-block; height: 7px; width: 7px; margin-right: 5px; }
.report-table { margin: 12px 0; } .report-table thead tr { page-break-after: avoid; } .report-table td { border: 0; border-bottom: 1px solid #e1e4e9; padding: 7px 5px; }
.report-table th { border: 0; border-bottom: 1px solid #aeb5c0; padding: 7px 5px; }
.report-table .section-heading { background: white; font-weight: normal; padding: 0 0 8px; }
.section-heading h2 { margin: 0 0 5px; } .section-heading p { margin: 3px 0; font-size: 9px; }
.bar-row td { padding: 6px 0 8px; } .bar-label { margin: 0; border-collapse: collapse; }
.bar-label td { border: 0; padding: 0; } .bar-label .number { width: 30%; font-weight: bold; }
.category-path { font-size: 9px; color: #556071; margin-top: 3px; }
.category-detail td { padding-top: 7px; padding-bottom: 7px; } .quantity-line { margin-bottom: 3px; }
.table-intro { margin-top: 12px; page-break-inside: avoid; page-break-after: avoid; } .table-intro h2 { margin: 0 0 5px; } .table-intro p { margin: 3px 0; font-size: 9px; page-break-after: avoid; } .table-intro + .report-table { margin-top: 5px; }
.capacity-pair { margin: 0; } .capacity-pair > tbody > tr > td { border: 0; padding: 0 7px; vertical-align: top; }
.capacity-pair .ring { width: 128px; height: 128px; }
.quantity-line .muted { font-size: 8px; } .detail-state { font-size: 9px; }
</style>
