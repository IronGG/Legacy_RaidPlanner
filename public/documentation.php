<?php
require __DIR__.'/../src/bootstrap.php';
require APP_ROOT.'/src/documentation.php';
$me=require_login(); $space=($_GET['space']??'')==='admin'?'admin':'aide';
if($space==='admin'&&!is_leader($me)){http_response_code(403);exit('Accès réservé aux administrateurs.');}
header('Cache-Control: no-store');
$docs=documentation_catalog($me,$space);$id=$_GET['doc']??array_key_first($docs);
if($id!==null&&(!is_string($id)||!isset($docs[$id]))){http_response_code(404);exit('Document introuvable.');}
$doc=$id===null?null:$docs[$id];
$title='Centre d’aide du RaidPlanner';
page_header($title,'aide',true);
?>
<section class="doc-layout"><h1><?=e($title)?></h1><?php if(site_feature_enabled('journal')): ?><p><a class="btn btn-ghost" href="journal.php#tutoriels">Tutoriels du Daeva</a></p><?php endif; ?><?php if(is_leader($me)): ?><nav class="tabs doc-tabs" aria-label="Rubriques d’aide"><a href="?space=aide"<?= $space==='aide'?' aria-current="page"':'' ?>>Guides d’utilisation</a><a href="?space=admin"<?= $space==='admin'?' aria-current="page"':'' ?>>Documentation technique</a></nav><?php endif; ?><div class="doc-columns"><aside class="panel doc-nav"><label for="doc-search">Rechercher un document <span id="doc-count">(<?=count($docs)?>)</span></label><input id="doc-search" type="search" placeholder="Titre ou contenu"><div id="doc-list">
<?php $cat=null;foreach($docs as $key=>$item): if($cat!==$item['category']):if($cat!==null)echo '</details>'; $cat=$item['category'];?><details class="doc-category" open><summary><?=e($cat)?></summary><?php endif;?><a class="doc-link" data-search="<?=e($item['title'].' '.$item['body'])?>" href="?space=<?=e($space)?>&amp;doc=<?=e(rawurlencode($key))?>" <?=$key===$id?'aria-current="page"':''?>><?=e($item['title'])?></a><?php endforeach;if($cat!==null)echo '</details>';?></div><p id="doc-empty" hidden>Aucun résultat.</p></aside><article class="panel doc-content">
<?php if($doc): [$html,$toc]=documentation_render($doc['body'],$id,$docs);?><?php if($toc):?><details><summary>Sommaire</summary><?php foreach($toc as $anchor=>$label):?><p><a href="#<?=e($anchor)?>"><?=e($label)?></a></p><?php endforeach;?></details><?php endif;?><?=$html?><?php else:?><p>Aucun document disponible.</p><?php endif;?></article></div></section>
<script src="<?=e(asset_url('assets/JS/documentation.js'))?>" defer></script>
<?php page_footer();
