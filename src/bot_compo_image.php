<?php
declare(strict_types=1);
require_once __DIR__.'/bot_compo_fonts.php';
/** Carte officielle haute définition, générée localement. */
function bot_compo_image(array $troop,array $war): string {
    if (!function_exists('imagettftext') || !function_exists('imagettfbbox')) throw new DiscordError('Support FreeType de PHP GD indisponible.');
    $fonts=bot_compo_fonts();
    if ($fonts===null) throw new DiscordError('Aucune paire de polices compatible disponible pour la composition.');
    [$font,$bold]=$fonts;
    $rows=max(1,...array_map(fn($g)=>count($g['slots']),$troop['groups']));
    $w=1920; $h=420+$rows*120; $im=imagecreatetruecolor($w,$h);
    imageantialias($im,true);
    $color=fn($r,$g,$b)=>imagecolorallocate($im,$r,$g,$b);
    $bg=$color(23,22,39); $panel=$color(32,27,47); $slot=$color(23,21,36); $border=$color(75,61,94); $gold=$color(224,202,130); $white=$color(245,240,255); $muted=$color(175,164,196);
    imagefill($im,0,0,$bg);
    $round=function($x,$y,$ww,$hh,$r,$c) use($im) { imagefilledrectangle($im,$x+$r,$y,$x+$ww-$r,$y+$hh,$c); imagefilledrectangle($im,$x,$y+$r,$x+$ww,$y+$hh-$r,$c); foreach([[$x+$r,$y+$r],[$x+$ww-$r,$y+$r],[$x+$r,$y+$hh-$r],[$x+$ww-$r,$y+$hh-$r]] as [$cx,$cy]) imagefilledellipse($im,$cx,$cy,$r*2,$r*2,$c); };
    $text=function(string $s,int $x,int $y,int $size,int $c,int $max=1800,bool $strong=false) use($im,$font,$bold) { $f=$strong?$bold:$font; while($size>10 && abs(imagettfbbox($size,0,$f,$s)[2])>$max) $size--; imagettftext($im,$size,0,$x,$y+$size,$c,$f,$s); };
    $banner=APP_ROOT.'/public/assets/Background/war-army.webp';
    if (function_exists('imagecreatefromwebp') && is_file($banner) && ($b=@imagecreatefromwebp($banner))) { $bh=min(imagesy($b),(int)(imagesx($b)*180/$w)); imagecopyresampled($im,$b,0,0,0,(int)((imagesy($b)-$bh)/2),$w,180,imagesx($b),$bh); imagedestroy($b); }
    imagefilledrectangle($im,0,180,$w,184,$gold);
    $text('COMPOSITION OFFICIELLE',36,200,40,$gold,1800,true);
    $text(date('d/m/Y H:i',(int)$war['starts_at']).'   •   '.$troop['name'],36,265,28,$white,1800,true);
    
    foreach ($troop['groups'] as $i=>$g) {
        $x=36+$i*466; $y=330; $count=count(array_filter($g['slots']));
        $round($x,$y,450,$h-$y-55,18,$border); $round($x+2,$y+2,446,$h-$y-59,16,$panel);
        $text($g['name'],$x+18,$y+16,24,$gold,330,true); $text($count.'/'.count($g['slots']),$x+350,$y+19,17,$muted,80);
        foreach ($g['slots'] as $j=>$r) {
            $yy=$y+70+$j*120; $round($x+12,$yy,426,106,14,$slot);
            if (!$r) { $text('—',$x+202,$yy+23,24,$border); continue; }
            $c=match($r['role']){'Tank'=>$color(95,160,255),'Soin','Support'=>$color(90,210,145),default=>$color(244,161,75)};
            $round($x+19,$yy+10,7,86,3,$c);
            $roleAsset=match($r['role']){'Tank'=>'tank','Soin'=>'soin','Support'=>'support','DPS'=>'dps',default=>'non-defini'};
            $iconPath=APP_ROOT.'/public/assets/classes/role-'.$roleAsset.'.webp';
            if (is_file($iconPath) && ($icon=@imagecreatefromwebp($iconPath))) { imagecopyresampled($im,$icon,$x+38,$yy+19,0,0,64,64,imagesx($icon),imagesy($icon)); imagedestroy($icon); }
            $text($r['name'],$x+112,$yy+12,29,$white,305,true);
            $text($r['role'].(!empty($r['class'])?' · '.$r['class']:'').(!empty($r['cp'])?' · CP '.$r['cp']:'').(!empty($r['level'])?' · Niv. '.$r['level']:''),$x+112,$yy+55,19,$c,305);
        }
    }
    $text('LÉGION LEGACY  •  RAIDPLANNER',36,$h-40,16,$muted);
    $file=tempnam(sys_get_temp_dir(),'bot-compo-'); if ($file===false) throw new DiscordError('Fichier temporaire indisponible.');
    try { if (!imagepng($im,$file)) throw new DiscordError('Image impossible à enregistrer.'); } catch(Throwable $e) { @unlink($file); throw $e; } finally { imagedestroy($im); }
    return $file;
}
