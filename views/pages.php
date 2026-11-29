<?php use VazinCMS\{BlockPatternRegistry, BlockRegistry, Security, TaxonomyService};
$editing=is_array($edit)&&(int)($edit['id']??0)>0;
$manualConflict=!empty($manualConflict);
$editorBase=is_string($editorBaseOverride??null)?$editorBaseOverride:
    ($editing?\VazinCMS\EditorAutosave::baseRevision($edit):'');
$draftKey='';$recentDrafts=[];
if(!$editing){
    $proposed=$_POST['draft_key']??$_GET['draft']??'';
    $draftKey=is_string($proposed)&&\VazinCMS\EditorNewDraft::validKey($proposed)?$proposed:bin2hex(random_bytes(16));
    try{$recentDrafts=(new \VazinCMS\EditorNewDraft(\VazinCMS\Database::connection(),\VazinCMS\SiteContext::id()))->recent((int)$user['id']);}catch(\Throwable){}
}
$draftToken=is_string($_POST['draft_token']??null)?$_POST['draft_token']:'';

$typeMode=in_array((string)($_GET['type']??'all'),['page','post'],true)?(string)$_GET['type']:'all';
$selectedContentType=(string)($edit['content_type']??($typeMode==='post'?'post':'page'));
if($typeMode!=='all')$pages=array_values(array_filter($pages,static fn(array $p):bool=>(string)($p['content_type']??'page')===$typeMode));
$languages=['fa'=>'فارسی','ar'=>'العربية','en'=>'English','ru'=>'Русский','tr'=>'Türkçe','hy'=>'Հայերեն','kk'=>'Қазақша','tg'=>'Тоҷикӣ','zh'=>'中文'];
$published=count(array_filter($pages,fn($p)=>$p['status']==='published'));
$publishedValue=!empty($edit['published_at'])?str_replace(' ','T',substr((string)$edit['published_at'],0,16)):'';

$allCategories=[];$selectedCategoryIds=[];$existingTagNames='';$postMeta=['excerpt'=>'','post_password'=>'','is_sticky'=>false,'editorial_state'=>''];
try{
    $pdoRef=\VazinCMS\Database::connection();
    $siteIdRef=\VazinCMS\SiteContext::id();
    $allCategories=TaxonomyService::listTerms($pdoRef,$siteIdRef,'category');
    if($editing){
        foreach(TaxonomyService::objectTerms($pdoRef,$siteIdRef,'page',(int)$edit['id'],'category') as $ct){
            $selectedCategoryIds[]=(int)$ct['id'];
        }
        $tagList=TaxonomyService::objectTerms($pdoRef,$siteIdRef,'page',(int)$edit['id'],'tag');
        $existingTagNames=implode('، ',array_map(static fn(array $t):string=>(string)$t['name'],$tagList));
        if(class_exists(\VazinCMS\PostMetaService::class)){
            $postMeta=array_replace($postMeta,\VazinCMS\PostMetaService::get($pdoRef,$siteIdRef,(int)$edit['id']));
        }
    }
}catch(\Throwable){}
$moduleBlocks=class_exists(BlockRegistry::class)?BlockRegistry::all():[];
$patterns=class_exists(BlockPatternRegistry::class)?BlockPatternRegistry::all():[];
$effectiveStatus=!empty($postMeta['editorial_state'])?(string)$postMeta['editorial_state']:(string)($edit['status']??'draft');
?>
<section class="admin-title"><div><span class="eyebrow">استودیوی محتوا و صفحه‌ساز دیداری</span><h1><?=$typeMode==='post'?'نوشته‌ها':($typeMode==='page'?'صفحه‌ها':'صفحه‌ها و نوشته‌ها')?></h1><p>ساخت صفحه و نوشته با ۲۷ بلوک هسته، الگوهای آماده، بلوک‌های ماژول‌ها، زمان‌بندی خودکار، دسته‌بندی و سئوی یکپارچه.</p></div><div class="title-actions"><span class="metric"><b><?=count($pages)?></b> کل محتوا</span><span class="metric success"><b><?=$published?></b> منتشرشده</span><a class="button secondary" href="/admin/taxonomies">دسته‌بندی‌ها و برچسب‌ها</a><a class="button secondary" href="/admin/menus">مدیریت منوها</a></div></section>
<?php if($error):?><div class="alert error"><?=Security::e($error)?></div><?php endif;?>
<?php if($manualConflict):?><section class="vz-manual-conflict" data-manual-save-conflict role="alert"><strong>ذخیره انجام نشد؛ نسخهٔ جدیدتر محفوظ ماند.</strong><p>تغییرات ارسالی شما در همین فرم هستند. پیش از بارگذاری نسخهٔ جدید آن‌ها را کپی کنید؛ بازنویسی اجباری انجام نمی‌شود.</p><a href="/admin/pages?type=<?=Security::e($typeMode)?><?php if($editing):?>&amp;edit=<?=(int)$edit['id']?><?php endif;?>" data-confirm="نسخهٔ تازه باز شود؟ ابتدا تغییرات این فرم را کپی کنید.">باز کردن نسخهٔ تازه</a></section><?php endif;?>
<?php if(!$editing&&$recentDrafts):?><details class="vz-unsaved-drafts"><summary>نوشته‌های تازهٔ ذخیره‌نشدهٔ من (<?=count($recentDrafts)?>)</summary><p>این نسخه‌ها هنوز صفحهٔ سایت نیستند و منتشر نشده‌اند؛ فقط شما به آن‌ها دسترسی دارید.</p><?php foreach($recentDrafts as $draft):?><a data-draft-resume href="/admin/pages?type=<?=Security::e($draft['content_type'])?>&amp;draft=<?=Security::e($draft['key'])?>"><?=Security::e(trim($draft['title'])!==''?$draft['title']:'بدون عنوان')?></a><?php endforeach;?></details><?php endif;?>
<section class="content-layout">
 <form class="editor-card" method="post" id="page-editor"<?=$manualConflict?' data-save-conflict="true"':''?>><input type="hidden" name="_csrf" value="<?=Security::e(Security::csrf())?>"><input type="hidden" name="id" value="<?=(int)($edit['id']??0)?>"><input type="hidden" name="list_type" value="<?=Security::e($typeMode)?>">
  <div class="card-head"><div><h2><?=$editing?'ویرایش محتوا':'ساخت محتوای جدید'?></h2><p><?=$editing?'تغییرات پس از ذخیره در سایت اعمال می‌شوند.':'عنوان، بلوک‌ها، دسته‌بندی و وضعیت انتشار را تنظیم کنید.'?></p></div><?php if($editing):?><a class="button ghost" href="/admin/pages?type=<?=Security::e($typeMode)?>">محتوای جدید</a><?php endif;?></div>
  <div class="form-grid">
    <label>عنوان<input id="page-title" name="title" required maxlength="190" value="<?=Security::e($edit['title']??'')?>" placeholder="عنوان روشن و دقیق"></label>
    <label>نشانی (Slug) <small>فقط انگلیسی</small><div class="slug-field"><span>/</span><input id="page-slug" name="slug" dir="ltr" required maxlength="189" placeholder="article-slug" value="<?=Security::e($edit['slug']??'')?>"></div></label>
    <label>نوع محتوا<select name="content_type"><option value="page" <?=$selectedContentType==='page'?'selected':''?>>صفحهٔ ثابت</option><option value="post" <?=$selectedContentType==='post'?'selected':''?>>نوشته / پست</option></select></label>
    <label>زبان<select name="locale"><?php foreach($languages as $locale=>$name):?><option value="<?=$locale?>" <?=$locale===($edit['locale']??'fa')?'selected':''?>><?=Security::e($name)?> · <?=$locale?></option><?php endforeach;?></select></label>
    <label>وضعیت انتشار
      <select name="status">
        <option value="draft" <?=$effectiveStatus==='draft'?'selected':''?>>پیش‌نویس (Draft)</option>
        <option value="pending_review" <?=$effectiveStatus==='pending_review'?'selected':''?>>در انتظار بازبینی سردبیر</option>
        <option value="scheduled" <?=$effectiveStatus==='scheduled'?'selected':''?>>زمان‌بندی‌شده خودکار</option>
        <option value="published" <?=$effectiveStatus==='published'?'selected':''?>>منتشرشده (عمومی)</option>
        <option value="private" <?=$effectiveStatus==='private'?'selected':''?>>خصوصی (ویژه اعضای تیم)</option>
      </select>
    </label>
    <label>تاریخ و ساعت انتشار <small>برای انتشار فوری یا زمان‌بندی آینده</small><input type="datetime-local" name="published_at" value="<?=Security::e($publishedValue)?>"></label>
  </div>
  <div style="display:flex;gap:1.25rem;flex-wrap:wrap;margin:.5rem 0">
    <label class="switch-row"><input type="checkbox" name="is_home" <?=!empty($edit['is_home'])?'checked':''?>><span class="switch"></span><span><b>صفحه اصلی این زبان</b></span></label>
    <label class="switch-row"><input type="checkbox" name="is_sticky" value="1" <?=!empty($postMeta['is_sticky'])?'checked':''?>><span class="switch"></span><span><b>سنجاق‌شده در بالای آرشیو (Sticky)</b></span></label>
  </div>

  <div class="editor-label"><span>استودیوی دیداری بلوک‌ها</span><span>Block Studio v12</span></div>
  <div class="block-palette" aria-label="افزودن بلوک محتوایی">
    <button type="button" data-add-block="paragraph">متن</button>
    <button type="button" data-add-block="heading">عنوان</button>
    <button type="button" data-add-block="list">فهرست</button>
    <button type="button" data-add-block="image">تصویر</button>
    <button type="button" data-add-block="gallery">گالری</button>
    <button type="button" data-add-block="video">ویدیو / آپارات</button>
    <button type="button" data-add-block="button">دکمه</button>
    <button type="button" data-add-block="columns">ستون‌ها</button>
    <button type="button" data-add-block="table">جدول</button>
    <button type="button" data-add-block="quote">نقل‌قول</button>
    <button type="button" data-add-block="callout">نکته مهم</button>
    <button type="button" data-add-block="toc">فهرست مطالب</button>
    <button type="button" data-add-block="code">کد</button>
    <button type="button" data-add-block="embed">جاسازی</button>
    <button type="button" data-add-block="divider">خط جداکننده</button>
    <button type="button" data-add-block="spacer">فاصله</button>
    <button type="button" data-add-block="hero">قهرمان (Hero)</button>
    <button type="button" data-add-block="features">ویژگی‌ها</button>
    <button type="button" data-add-block="pricing">تعرفه‌ها</button>
    <button type="button" data-add-block="faq">سوالات متداول</button>
    <button type="button" data-add-block="tabs">تب‌ها</button>
    <button type="button" data-add-block="testimonial">دیدگاه مشتری</button>
    <button type="button" data-add-block="stats">آمار</button>
    <button type="button" data-add-block="cta">بنر فراخوان</button>
    <button type="button" data-add-block="shortcode">شورت‌کد</button>
    <?php foreach($moduleBlocks as $mbKey=>$mbMeta):?>
      <button type="button" data-add-block="<?=Security::e($mbKey)?>" title="بلوک ماژول">🧩 <?=Security::e($mbMeta['label']??$mbKey)?></button>
    <?php endforeach;?>
  </div>

  <?php if($patterns):?>
  <details style="margin-bottom:.75rem">
    <summary style="cursor:pointer;font-size:.9rem;font-weight:700">✨ درج یک‌کلیکی الگوهای آماده صفحه (Block Patterns)</summary>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.5rem">
      <?php foreach($patterns as $pKey=>$pMeta):?>
        <button type="button" class="button secondary" data-insert-pattern="<?=Security::e((string)json_encode($pMeta['blocks'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>">+ <?=Security::e($pMeta['label'])?></button>
      <?php endforeach;?>
    </div>
  </details>
  <?php endif;?>

  <input type="hidden" name="base_revision" value="<?=Security::e($editorBase)?>" data-editor-base><input type="hidden" name="draft_key" value="<?=Security::e($draftKey)?>"><input type="hidden" name="draft_token" value="<?=Security::e($draftToken)?>"><input type="hidden" name="block_document" value="<?=Security::e($edit['block_document']??'')?>"><textarea id="page-body" name="body" hidden><?=Security::e($edit['body']??'')?></textarea><div id="block-editor-root" class="block-editor-root"></div>

  <details class="seo-box" open>
    <summary>دسته‌بندی‌ها، برچسب‌ها، چکیده و محافظت رمز عبور</summary>
    <div class="form-grid">
      <div class="wide">
        <strong style="display:block;margin-bottom:.35rem">دسته‌بندی‌ها</strong>
        <?php if($allCategories):?>
          <div style="display:flex;gap:.75rem;flex-wrap:wrap">
            <?php foreach($allCategories as $cat):?>
              <label style="display:inline-flex;align-items:center;gap:.35rem">
                <input type="checkbox" name="category_ids[]" value="<?=(int)$cat['id']?>" <?=in_array((int)$cat['id'],$selectedCategoryIds,true)?'checked':''?>>
                <span><?=Security::e((string)$cat['name'])?> <small>(<?=Security::e((string)$cat['locale'])?>)</small></span>
              </label>
            <?php endforeach;?>
          </div>
        <?php else:?>
          <small class="muted">هنوز دسته‌ای ساخته نشده است — از <a href="/admin/taxonomies">دسته‌بندی‌ها</a> بسازید.</small>
        <?php endif;?>
      </div>
      <label>برچسب‌ها (با ویرگول جدا کنید — ساخت خودکار)
        <input name="inline_tags" value="<?=Security::e($existingTagNames)?>" placeholder="هوش مصنوعی، آموزش وب، سئو">
      </label>
      <label>رمز عبور محافظت از محتوا (اختیاری)
        <input name="post_password" dir="ltr" maxlength="80" value="<?=Security::e((string)($postMeta['post_password']??''))?>" placeholder="خالی = دسترسی آزاد">
      </label>
      <label class="wide">چکیده نوشته (Excerpt — برای آرشیوها و فید RSS)
        <textarea name="excerpt" rows="2" maxlength="500" placeholder="خلاصه کوتاه ۱ تا ۲ خطی از این مطلب…"><?=Security::e((string)($postMeta['excerpt']??''))?></textarea>
      </label>
    </div>
  </details>

  <details class="seo-box" open><summary>سئو و اشتراک‌گذاری</summary><div class="form-grid"><label>عنوان SEO<input name="meta_title" maxlength="255" value="<?=Security::e($edit['meta_title']??'')?>"></label><label>توضیحات SEO<textarea name="meta_description" maxlength="320" rows="3"><?=Security::e($edit['meta_description']??'')?></textarea></label><label>Canonical URL<input name="canonical_url" dir="ltr" placeholder="https://example.com/fa/page/..." value="<?=Security::e($edit['canonical_url']??'')?>"></label><label>تصویر شاخص<input name="featured_image" dir="ltr" placeholder="/uploads/image.webp" value="<?=Security::e($edit['featured_image']??'')?>"></label><label>عنوان شبکه‌های اجتماعی<input name="og_title" maxlength="255" value="<?=Security::e($edit['og_title']??'')?>"></label><label>توضیح شبکه‌های اجتماعی<textarea name="og_description" maxlength="500" rows="3"><?=Security::e($edit['og_description']??'')?></textarea></label><label>نوع Schema<select name="schema_type"><?php foreach(['WebPage'=>'WebPage','Article'=>'Article','BlogPosting'=>'BlogPosting','NewsArticle'=>'NewsArticle'] as $value=>$label):?><option value="<?=$value?>" <?=$value===($edit['schema_type']??(($edit['content_type']??'page')==='post'?'Article':'WebPage'))?'selected':''?>><?=$label?></option><?php endforeach;?></select></label><label class="switch-row"><input type="checkbox" name="robots_index" value="1" <?=!$editing||!empty($edit['robots_index'])?'checked':''?>><span class="switch"></span><span><b>اجازهٔ ایندکس</b></span></label><label class="switch-row"><input type="checkbox" name="robots_follow" value="1" <?=!$editing||!empty($edit['robots_follow'])?'checked':''?>><span class="switch"></span><span><b>دنبال‌کردن پیوندها</b></span></label></div></details>
  <div class="sticky-actions"><button type="submit"<?=$manualConflict?' disabled aria-disabled="true"':''?>>ذخیره محتوا</button><?php if($editing):?><a class="button secondary" target="_blank" href="/<?=Security::e($edit['locale'])?>/page/<?=Security::e($edit['slug'])?>">مشاهده صفحه</a><a class="button secondary" data-page-history href="/admin/revisions?page_id=<?=(int)$edit['id']?>">نسخه‌های قبلی این صفحه</a><a class="button secondary" data-page-layout href="/admin/layouts?kind=page&amp;page_id=<?=(int)$edit['id']?>">طراحی اختصاصی این صفحه</a><a class="button ghost" href="/admin/pages">انصراف</a><?php endif;?></div>
 </form>
 <aside class="list-card"><div class="card-head"><div><h2>محتوای موجود</h2><p>برای ویرایش روی هر مورد بزنید.</p></div></div><div class="list-filter"><input id="page-search" type="search" placeholder="جست‌وجوی عنوان یا نشانی…"><select id="locale-filter"><option value="">همه زبان‌ها</option><?php foreach($languages as $locale=>$name):?><option value="<?=$locale?>"><?=Security::e($name)?></option><?php endforeach;?></select></div><div class="page-list" id="page-list"><?php foreach($pages as $page):?><article class="page-item <?=$editing&&(int)$edit['id']===(int)$page['id']?'active':''?>" data-search="<?=Security::e(mb_strtolower($page['title'].' '.$page['slug']))?>" data-locale="<?=Security::e($page['locale'])?>"><a class="page-main" href="/admin/pages?type=<?=Security::e($typeMode)?>&amp;edit=<?=(int)$page['id']?>"><div><strong><?=Security::e($page['title'])?></strong><?php if($page['is_home']):?><span class="home-badge">خانه</span><?php endif;?></div><code>/<?=Security::e($page['locale'].'/'.$page['slug'])?></code><span class="status <?=Security::e($page['status'])?>"><?=$page['status']==='published'?'منتشرشده':'پیش‌نویس'?></span></a><form method="post" data-confirm="<?=Security::e('صفحه «'.$page['title'].'» حذف شود؟')?>"><input type="hidden" name="_csrf" value="<?=Security::e(Security::csrf())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="list_type" value="<?=Security::e($typeMode)?>"><input type="hidden" name="id" value="<?=(int)$page['id']?>"><button class="icon-danger" title="حذف" aria-label="حذف">×</button></form></article><?php endforeach;?><?php if(!$pages):?><div class="empty-state"><b>هنوز محتوایی وجود ندارد</b><p>اولین صفحه یا نوشته را از فرم کناری بسازید.</p></div><?php endif;?></div></aside>
</section>

<link rel="stylesheet" href="/assets/block-editor-121.css?v=12.0.0">
<script src="/assets/block-editor-history-122.js?v=12.0.0" defer></script>
<script src="/assets/block-editor-121.js?v=12.0.0" defer></script>
<script src="/assets/editor-autosave-123.js?v=12.0.0" defer></script>
<link rel="stylesheet" href="/assets/editor-media-picker-125.css?v=12.0.0">
<script src="/assets/editor-media-picker-125.js?v=12.0.0" defer></script>
