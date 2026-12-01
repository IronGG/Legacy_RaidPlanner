<?php
declare(strict_types=1);
// Le catalogue ne contient que les documents autorisés pour le compte courant.
function documentation_catalog(array $me, string $space): array {
    $root = realpath(APP_ROOT.'/docs'); if (!$root || !is_dir($root)) return [];
    if ($space === 'admin' && !is_leader($me)) return [];
    $out=[];
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    foreach ($it as $f) {
        if (!$f->isFile() || $f->isLink() || strtolower($f->getExtension()) !== 'md' || $f->getSize()>524288) continue;
        $path=$f->getRealPath(); if (!$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR)) continue;
        $id=str_replace(DIRECTORY_SEPARATOR,'/',substr($path,strlen($root)+1));
        if (preg_match('~(?:^|/)\.~',$id)) continue;
        // Les dossiers d’aide publics sont explicites ; tout autre document reste privé.
        $memberGuide = str_starts_with($id, 'aide/membres/');
        $officerGuide = str_starts_with($id, 'aide/officiers/');
        $adminGuide = str_starts_with($id, 'aide/admin/');
        $allowed = $space === 'admin'
            ? !($memberGuide || $officerGuide || $adminGuide)
            : ($memberGuide || (is_officer($me) && $officerGuide) || (is_leader($me) && $adminGuide));
        if (!$allowed) continue;
        $body=file_get_contents($path); if ($body===false) continue;
        preg_match('/^#\s+(.+)$/m',$body,$m);
        $category = match (true) {
            $adminGuide => 'Administration',
            $memberGuide => 'Utilisation du site',
            $officerGuide => 'Organisation des activités',
            str_starts_with($id,'admin/') => dirname($id)==='admin' ? 'Général' : substr(dirname($id),6),
            str_contains($id,'/') => dirname($id),
            default => 'Général',
        };
        if ($category === 'Bot') $category = 'Bot Discord';
        if ($category === 'Securite') $category = 'Sécurité';
        $out[$id]=['title'=>trim($m[1]??$f->getBasename('.md')),'body'=>$body,'category'=>$category];
    }
    uasort($out, static fn($a,$b) => strnatcasecmp($a['category'],$b['category']) ?: strnatcasecmp($a['title'],$b['title'])); return $out;
}
// Rendu Markdown limité : aucun HTML brut ni URL active non autorisée.
function documentation_inline(string $s, string $id='', array $docs=[]): string {
    $parts=preg_split('~(`[^`]+`|\[[^\]\n]+\]\([^\s)]+\)|\*\*[^*]+\*\*)~u',$s,-1,PREG_SPLIT_DELIM_CAPTURE);
    $out='';
    foreach($parts as $part){
        if(preg_match('~^`(.+)`$~s',$part,$m)) $out.='<code>'.e($m[1]).'</code>';
        elseif(preg_match('~^\*\*(.+)\*\*$~s',$part,$m)) $out.='<strong>'.e($m[1]).'</strong>';
        elseif(preg_match('~^\[([^]]+)\]\(([^)]+)\)$~',$part,$m)){
            $url=$m[2];$href=null;
            if(preg_match('~^https?://[^\s]+$~i',$url)) $href=$url;
            elseif(!str_contains($url,':') && !str_starts_with($url,'/')){
                $segments=[];foreach(explode('/',dirname($id).'/'.$url) as $seg){if($seg==='..')array_pop($segments);elseif($seg!=='.'&&$seg!=='')$segments[]=$seg;}
                $target=implode('/',$segments);if(isset($docs[$target]))$href='?space='.(str_starts_with($target,'aide/')?'aide':'admin').'&doc='.rawurlencode($target);
            }
            $out.=$href===null?e($m[1]):'<a href="'.e($href).'">'.e($m[1]).'</a>';
        }else $out.=e($part);
    }return $out;
}
function documentation_render(string $body,string $id='',array $docs=[]): array {
    $lines=preg_split('/\R/',$body);$html='';$toc=[];$n=0;$count=count($lines);
    $inline=fn($s)=>documentation_inline($s,$id,$docs);
    for($i=0;$i<$count;$i++){
        $line=$lines[$i];if(trim($line)==='')continue;
        if(preg_match('/^\s*```([\w+-]*)\s*$/',$line,$m)){
            $code=[];while(++$i<$count&&!preg_match('/^\s*```\s*$/',$lines[$i]))$code[]=$lines[$i];
            $html.='<div class="doc-code"><div class="doc-code-bar"><span>'.e($m[1]?:'Code').'</span><button type="button" class="doc-copy">Copier</button></div><pre><code>'.e(implode("\n",$code)).'</code></pre></div>';continue;
        }
        if(preg_match('/^>\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$/i',$line,$m)){
            $kind=strtolower($m[1]);$labels=['note'=>'Information','tip'=>'Astuce','important'=>'Important','warning'=>'Attention','caution'=>'Danger'];$text=[];
            while($i+1<$count&&preg_match('/^>\s?(.*)$/',$lines[$i+1],$v)){$i++;$text[]=$inline($v[1]);}
            $html.='<aside class="doc-callout doc-'.$kind.'"><strong>'.$labels[$kind].'</strong><p>'.implode('<br>',$text).'</p></aside>';continue;
        }
        if(preg_match('/^(#{1,6})\s+(.+)$/',$line,$m)){$anchor='section-'.(++$n);$level=min(6,strlen($m[1])+1);$toc[$anchor]=$m[2];$html.='<h'.$level.' id="'.$anchor.'">'.$inline($m[2]).'</h'.$level.'>';continue;}
        if (preg_match('~^!\[([^]\n]+)\]\(assets/docs/([a-z0-9-]+\.png)\)$~D', trim($line), $m)) {
            $path='assets/docs/'.$m[2];
            if (is_file(APP_ROOT.'/public/'.$path)) {
                $html.='<figure class="doc-figure"><img src="'.e(asset_url($path)).'" alt="'.e($m[1]).'" loading="lazy"><figcaption>'.e($m[1]).'</figcaption></figure>';
                continue;
            }
        }
        if(str_starts_with(trim($line),'|')){
            $html.='<div class="doc-table"><table>'; $row=0;
            do{$l=trim($lines[$i]);if(!preg_match('/^[| :\-]+$/',$l)){$tag=$row++===0?'th':'td';$html.='<tr>';foreach(explode('|',trim($l,'|')) as $cell)$html.='<'.$tag.'>'.$inline(trim($cell)).'</'.$tag.'>';$html.='</tr>';}}while($i+1<$count&&str_starts_with(trim($lines[$i+1]),'|')&&++$i);$html.='</table></div>';continue;
        }
        if(preg_match('/^\s*(- |\* |\d+\. )(.+)$/',$line,$m)){
            $tag=ctype_digit($m[1][0])?'ol':'ul';$html.='<'.$tag.'>';do{$html.='<li>'.$inline($m[2]).'</li>';if($i+1 >= $count||!preg_match('/^\s*(- |\* |\d+\. )(.+)$/',$lines[$i+1],$m)||(ctype_digit($m[1][0])?'ol':'ul')!==$tag)break;$i++;}while(true);$html.='</'.$tag.'>';continue;
        }
        $html.='<p>'.$inline($line).'</p>';
    }return [$html,$toc];
}
