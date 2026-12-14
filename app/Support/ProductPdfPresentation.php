<?php

namespace App\Support;

/** Print geometry only. All classifications, periods and quantities are supplied by shared readers. */
final class ProductPdfPresentation
{
    public const COLORS=['external_in'=>'#2563eb','external_out'=>'#15803d','return_in'=>'#c2410c','return_out'=>'#a21caf','internal_in'=>'#0891b2','internal_out'=>'#ca8a04','scrap'=>'#475569'];

    public static function svg(string $content): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="700" height="245" viewBox="0 0 700 245"><g font-family="DejaVu Sans" font-size="13" fill="#202630">'.$content.'</g></svg>');
    }

    public static function abc(array $chart): string
    {
        $s='';
        foreach([0,20,40,60,80,100] as $tick) { $y=205-$tick*1.7; $s.='<path d="M50 '.$y.'H680" stroke="#d8dce2"/><text x="3" y="'.($y+4).'">'.$tick.'%</text>'; }
        foreach($chart['thresholds'] as $t) { $y=205-(float)$t['value']*1.7; $s.='<path d="M50 '.$y.'H680" stroke="#666" stroke-dasharray="5 5"/>'; }
        foreach($chart['bands'] as $band) {
            $points=array_filter($chart['points'],fn($p)=>$p['rank']>=$band['start'] && $p['rank']<=$band['end']);
            $coords=implode(' ',array_map(fn($p)=>(50+$p['x']*6.3).','.(35+$p['y']*1.7),$points));
            $x=50+($band['x']+$band['width']/2)*6.3;
            $s.='<text x="'.$x.'" y="20">'.$band['class'].'</text><polyline points="'.$coords.'" fill="none" stroke="'.['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$band['class']].'" stroke-width="3"/>';
        }
        foreach($chart['ticks'] as $rank) $s.='<text x="'.(50+$rank*630/$chart['count']).'" y="224" text-anchor="middle">'.$rank.'</text>';
        $s.='<text x="350" y="243" text-anchor="middle">Termékek rangsora (db)</text>';
        return self::svg($s);
    }

    public static function flow(array $rows,array $keys,int $step): string
    {
        $s=''; $left=max(60,min(220,strlen(number_format($step*4,0,',',' '))*8+12)); $unit=(690-$left)/max(1,count($rows));
        foreach([0,1,2,3,4] as $tick) { $y=205-$tick*42.5;$s.='<path d="M'.$left.' '.$y.'H690" stroke="#d8dce2"/><text x="'.($left-6).'" y="'.($y+4).'" text-anchor="end">'.number_format($step*$tick,0,',',' ').'</text>'; }
        foreach($rows as $i=>$row) {
            foreach($keys as $n=>$key) { $height=$row['flows'][$key]/($step*4)*170; $s.='<rect x="'.($left+$i*$unit+($n+.5)*$unit/(count($keys)+1)).'" y="'.(205-$height).'" width="'.max(.5,$unit/(count($keys)+1)*.8).'" height="'.$height.'" fill="'.self::COLORS[$key].'"/>'; }
            if($i%2===0 || $i===count($rows)-1) $s.='<text x="'.($left+($i+.5)*$unit).'" y="225" text-anchor="middle">'.substr($row['date'],5).'</text>';
        }
        return self::svg($s.'<text x="350" y="243" text-anchor="middle">Időszak (Budapest), mennyiség (db)</text>');
    }
}
