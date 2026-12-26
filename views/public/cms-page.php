<?php
use VazinCMS\Security;
$title=$page['title']??$siteName;
$slug=(string)($page['slug']??'');
$lang=$locale??'fa';
?>
<div class="public-main"><article class="public-card vz-reader">
<?php if(!empty($passwordRequired)):?>
  <h1><?=Security::e($page['title']??$siteName)?></h1>
  <form method="post" class="vz-protected">
    <label for="post-password"><?=Security::e($publicLabels['password'])?></label>
    <?php if(!empty($passwordError)):?><p class="vz-error" role="alert"><?=Security::e($passwordError)?></p><?php endif;?>
    <input id="post-password" type="password" name="post_password" autocomplete="current-password" required>
    <button type="submit"><?=Security::e($publicLabels['unlock'])?></button>
  </form>
<?php else:?>
<?php if(!empty($pageTerms)):?>
  <div class="vz-tag-cloud">
    <?php foreach($pageTerms as $pt): if(($pt['taxonomy_key']??'')!=='category') continue; ?>
      <a class="vz-tag-chip" href="/<?=Security::e($lang)?>/category/<?=Security::e((string)$pt['slug'])?>"><?=Security::e((string)$pt['name'])?></a>
    <?php endforeach;?>
  </div>
<?php endif;?>
<h1><?=Security::e($page['title']??$siteName)?></h1>
<?php if($page):?>
<?php if(($page['content_type']??'page')==='post'):?>
  <div class="vz-byline">
    <time dir="ltr" datetime="<?=Security::e((string)($page['published_at']?:$page['created_at']))?>"><?=Security::e(substr((string)($page['published_at']?:$page['created_at']),0,10))?></time>
    <?php $words=max(1,count(preg_split('/\s+/u',trim(strip_tags((string)($page['body']??''))))?:[])); $mins=max(1,(int)ceil($words/200)); ?>
    <span><?=Security::e(sprintf($publicLabels['minutes'],$mins))?></span>
  </div>
<?php endif;?>
<div class="content-body"><?=\VazinCMS\BlockEditor::renderPageBody($page,$lang)?></div>
<?php if(!empty($pageTerms)):
  $tagsOnly=array_values(array_filter($pageTerms,static fn(array $t):bool=>($t['taxonomy_key']??'')==='tag'));
  if($tagsOnly): ?>
  <footer class="vz-tag-cloud">
    <?php foreach($tagsOnly as $tg):?>
      <a class="vz-tag-chip" href="/<?=Security::e($lang)?>/tag/<?=Security::e((string)$tg['slug'])?>">#<?=Security::e((string)$tg['name'])?></a>
    <?php endforeach;?>
  </footer>
<?php endif; endif;?>

<?php if(!empty($commentsHtml)):?>
  <section class="vz-discussion">
    <?=$commentsHtml?>
  </section>
<?php endif;?>
<?php else:?><p><?=Security::e($publicLabels['missing'])?></p><?php endif;?>
<?php endif;?>
</article></div>
