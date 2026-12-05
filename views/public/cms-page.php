<?php
use VazinCMS\Security;
$title=$page['title']??$siteName;
$slug=(string)($page['slug']??'');
$lang=$locale??'fa';
?>
<main class="public-main"><article class="public-card">
<?php if(!empty($passwordRequired)):?>
  <h1>🔒 <?=Security::e($page['title']??$siteName)?></h1>
  <p>این محتوا با رمز عبور محافظت شده است. برای مشاهده متن کامل، رمز را وارد کنید:</p>
  <?php if(!empty($passwordError)):?><p style="color:#dc2626"><?=Security::e($passwordError)?></p><?php endif;?>
  <form method="post" style="display:flex;gap:.5rem;max-width:420px;margin-top:1rem">
    <input type="password" name="post_password" placeholder="رمز عبور محتوا…" required>
    <button type="submit">مشاهده محتوا</button>
  </form>
<?php else:?>
<?php if(!empty($pageTerms)):?>
  <div class="vz-tag-cloud" style="margin-bottom:.75rem">
    <?php foreach($pageTerms as $pt): if(($pt['taxonomy_key']??'')!=='category') continue; ?>
      <a class="vz-tag-chip" href="/<?=Security::e($lang)?>/category/<?=Security::e((string)$pt['slug'])?>"><?=Security::e((string)$pt['name'])?></a>
    <?php endforeach;?>
  </div>
<?php endif;?>
<h1><?=Security::e($page['title']??$siteName)?></h1>
<?php if($page):?>
<?php if(($page['content_type']??'page')==='post'):?>
  <div style="display:flex;gap:1rem;flex-wrap:wrap;color:var(--muted,#52627a);font-size:.9rem;margin-bottom:1rem">
    <time datetime="<?=Security::e((string)($page['published_at']?:$page['created_at']))?>"><?=Security::e(substr((string)($page['published_at']?:$page['created_at']),0,10))?></time>
    <?php $words=max(1,count(preg_split('/\s+/u',trim(strip_tags((string)($page['body']??''))))?:[])); $mins=max(1,(int)ceil($words/200)); ?>
    <span>⏱ زمان مطالعه: <?=$mins?> دقیقه</span>
  </div>
<?php endif;?>
<?php
$structuredHtml=null;
$wordpressImport = ($page['source_provider'] ?? '') === 'wordpress';
$blockJson=trim((string)($page['block_document']??''));
if($blockJson!==''){
    try{
        $blockDoc=\VazinCMS\BlockEditor::decode($blockJson);
        if(\VazinCMS\BlockEditor::hasStructuredBlocks($blockDoc) || ($wordpressImport && $blockDoc['blocks'] !== [])){
            $structuredHtml=\VazinCMS\BlockEditor::render($blockDoc);
        }
    }catch(\Throwable){$structuredHtml=null;}
}
$plainRendered=nl2br(Security::e((string)($page['body']??'')));
if(!$wordpressImport && $structuredHtml === null && class_exists(\VazinCMS\ShortcodeRegistry::class)){
    $plainRendered=\VazinCMS\ShortcodeRegistry::process($plainRendered,$lang);
}
?>
<div class="content-body"><?php if($structuredHtml!==null):?><?=$structuredHtml?><?php else:?><?=$plainRendered?><?php endif;?></div>

<?php if(!empty($pageTerms)):
  $tagsOnly=array_values(array_filter($pageTerms,static fn(array $t):bool=>($t['taxonomy_key']??'')==='tag'));
  if($tagsOnly): ?>
  <footer class="vz-tag-cloud" style="margin-top:1.75rem;padding-top:1rem;border-top:1px solid var(--border,#dce3ee)">
    <?php foreach($tagsOnly as $tg):?>
      <a class="vz-tag-chip" href="/<?=Security::e($lang)?>/tag/<?=Security::e((string)$tg['slug'])?>">#<?=Security::e((string)$tg['name'])?></a>
    <?php endforeach;?>
  </footer>
<?php endif; endif;?>

<?php if(!empty($commentsHtml)):?>
  <section style="margin-top:2rem;padding-top:1.5rem;border-top:1px solid var(--border,#dce3ee)">
    <?=$commentsHtml?>
  </section>
<?php endif;?>
<?php else:?><p>این صفحه هنوز منتشر نشده است.</p><?php endif;?>
<?php endif;?>
</article></main>
