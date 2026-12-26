<?php
use VazinCMS\{BlockEditor,Security,SiteLocale};

$copy = SiteLocale::text($locale);
$pick = static function (string $key, string $fallback = '') use ($settings, $locale): string {
    foreach ([$key . '.' . $locale, $key] as $setting) {
        $value = trim((string)($settings[$setting] ?? ''));
        if ($value !== '') return $value;
    }
    return $fallback;
};
$rows = static function (string $key) use ($pick): array {
    $values = json_decode($pick($key), true);
    if (!is_array($values)) return [];
    return array_values(array_filter($values, static fn($item): bool => is_array($item)
        && is_scalar($item[0] ?? null) && is_scalar($item[1] ?? null)));
};
$features = $rows('features_json');
$steps = $rows('steps_json');
$stats = $rows('stats_json');
$faqs = $rows('faq_json');
$title = $pick('hero_title', trim((string)($page['title'] ?? '')) ?: $siteName);
$text = $pick('hero_text', $pick('site_description'));
$badge = $pick('hero_badge', $pick('site_tagline', $title !== $siteName ? $siteName : $publicLabels['home']));
$body = $page ? BlockEditor::renderPageBody($page, $locale) : '';
$cover = (string)($page['featured_image'] ?? '');
if (!preg_match('~\A/uploads/[a-f0-9]{32}\.(?:png|webp|jpg|gif)\z~', $cover)) $cover = '';
$actions = [];
$catalog = SiteLocale::catalogLabels($locale);
$shopUrl = '/shop?ui_lang=' . rawurlencode($locale);
foreach (['primary' => 'start', 'secondary' => 'more'] as $type => $label) {
    $href = $pick($type . '_cta_url');
    if ($href === '' || !preg_match('~\A(?:/(?!/)|https?://|mailto:|tel:|#)[^\s\\\\]*\z~iu', $href)) continue;
    $actions[] = [$href, $pick($type . '_cta_label', $copy[$label])];
}
// Unconfigured installations have no sample contact or about pages.
if (!$actions) {
    if (!empty($shopPreview)) $actions[] = [$shopUrl, $catalog['shop']];
    if ($body !== '') $actions[] = ['#home-content', $publicLabels['read']];
    if (count($actions) < 2) $actions[] = ['/' . $locale . '/archive', $publicLabels['archive']];
    if (count($actions) === 1) $actions[] = ['/' . $locale . '/search', $publicLabels['search']];
}
$latestPosts = $latestPosts ?? [];
$shopPreview = $shopPreview ?? [];
// Prefer the owner's cover. Otherwise use this space for the theme's live content.
$frontShop = $cover === '' && $shopPreview !== [];
$frontPosts = $cover === '' && !$frontShop && !empty($editorialHome) && $latestPosts !== [];
$renderHeadlines = static function () use ($publicLabels, $latestPosts, $locale, $frontPosts): void { ?>
<section class="vz-section vz-headlines">
  <div class="section-heading">
    <h2><?=Security::e($publicLabels['latest'])?></h2>
    <?php if ($frontPosts): ?>
      <a class="vz-detail" href="/<?=Security::e($locale)?>/archive"><?=Security::e($publicLabels['archive'])?></a>
    <?php endif; ?>
  </div>
  <div class="feature-grid vz-posts">
    <?php foreach ($latestPosts as $index => $item): ?>
      <article>
        <?php if ($frontPosts): ?><bdi class="vz-number" dir="ltr" aria-hidden="true"><?=str_pad((string)($index+1),2,'0',STR_PAD_LEFT)?></bdi><?php endif; ?>
        <h3><a href="/<?=Security::e($locale)?>/page/<?=Security::e((string)$item['slug'])?>"><bdi><?=Security::e((string)$item['title'])?></bdi></a></h3>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php };
$renderShelf = static function () use ($shopPreview, $catalog, $locale, $shopUrl, $frontShop): void { ?>
<section class="vz-section vz-shop vz-shop-preview">
  <div class="section-heading">
    <h2><?=Security::e($catalog['products'])?></h2>
    <a class="vz-detail" href="<?=Security::e($shopUrl)?>"><?=Security::e($catalog['shop'])?></a>
  </div>
  <div class="feature-grid vz-catalog">
    <?php foreach ($shopPreview as $item):
      $available = !empty($item['is_digital']) || (int)$item['stock'] > 0;
      $url = '/shop/' . $item['slug'] . '?ui_lang=' . rawurlencode($locale);
    ?>
    <article class="public-card vz-product-card">
      <?php if (!empty($item['image_url'])): ?>
        <img class="vz-product-image" src="<?=Security::e((string)$item['image_url'])?>" alt="" loading="<?=$frontShop ? 'eager' : 'lazy'?>">
      <?php elseif ($frontShop): ?>
        <span class="vz-item-mark" aria-hidden="true">
          <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
            <?php if (!empty($item['is_digital'])): ?>
            <rect x="7" y="6" width="34" height="31" rx="5"/>
            <path d="M24 13v16m-7-7 7 7 7-7M15 42h18"/>
            <?php else: ?>
            <path d="M24 4 43 14v20L24 44 5 34V14ZM5 14l19 10 19-10M24 24v20M14 9l19 10v8"/>
            <?php endif; ?>
          </svg>
        </span>
      <?php endif; ?>
      <div class="vz-item-copy">
        <span class="vz-badge<?=$available ? '' : ' unavailable'?>"><?=Security::e($catalog[!$available ? 'soldOut' : (!empty($item['is_digital']) ? 'digital' : 'inStock')])?></span>
        <h3><a href="<?=Security::e($url)?>"><bdi><?=Security::e((string)$item['title'])?></bdi></a></h3>
      </div>
      <div class="vz-price"><bdi dir="ltr"><?=SiteLocale::amount((float)$item['price'])?> <?=Security::e((string)$item['currency'])?></bdi></div>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php }; ?>
<section class="vz-hero">
  <div class="hero-copy">
    <span class="vz-badge"><?=Security::e($badge)?></span>
    <h1><?=Security::e($title)?></h1>
    <?php if ($text !== ''): ?><p><?=Security::e($text)?></p><?php endif; ?>
    <div class="hero-actions">
    <?php foreach ($actions as $index => [$href, $label]): ?>
      <a class="<?=$index === 0 ? 'primary' : 'secondary'?>" href="<?=Security::e($href)?>"><?=Security::e($label)?></a>
    <?php endforeach; ?>
    </div>
  </div>
  <?php if ($cover !== ''): ?>
  <div class="vz-cover"><img src="<?=Security::e($cover)?>" alt="" fetchpriority="high"></div>
  <?php elseif ($frontShop): ?>
    <?php $renderShelf(); ?>
  <?php elseif ($frontPosts): ?>
    <?php $renderHeadlines(); ?>
  <?php else: ?>
  <div class="vz-art" aria-hidden="true">
    <svg viewBox="0 0 540 410" fill="none" xmlns="http://www.w3.org/2000/svg">
      <defs>
        <linearGradient id="vz-sheet" x1="0" x2="1" y1="0" y2="1">
          <stop stop-color="var(--art-bright)"/><stop offset=".5" stop-color="var(--art-blue)"/><stop offset="1" stop-color="var(--art-deep)"/>
        </linearGradient>
        <linearGradient id="vz-rim" x1="0" x2="0" y1="0" y2="1">
          <stop stop-color="white"/><stop offset="1" stop-color="var(--art-bright)"/>
        </linearGradient>
        <path id="vz-plane" d="M75 132 Q49 120 76 107 L245 28 Q270 16 296 28 L464 107 Q491 120 465 132 L296 215 Q270 228 244 215 Z"/>
      </defs>
      <g stroke="currentColor" opacity=".22" stroke-width="1">
        <ellipse cx="270" cy="292" rx="260" ry="104"/><ellipse cx="270" cy="292" rx="219" ry="86"/>
        <path d="M8 292h524M270 173v229M50 374l442-170M50 204l442 170"/>
      </g>
      <g stroke="url(#vz-rim)" stroke-width="2" fill="url(#vz-sheet)">
        <use href="#vz-plane" y="146" opacity=".6"/><use href="#vz-plane" y="76" opacity=".82"/>
        <use href="#vz-plane" y="13"/>
      </g>
      <g fill="#071729" opacity=".8" transform="matrix(.92 .44 -.94 .45 270 59)">
        <rect width="170" height="20" rx="7"/><rect y="35" width="72" height="94" rx="9"/>
        <rect x="85" y="35" width="85" height="12" rx="5"/><rect x="85" y="58" width="85" height="12" rx="5"/>
        <rect x="85" y="81" width="60" height="12" rx="5"/><rect x="85" y="109" width="43" height="20" rx="6"/>
      </g>
      <g fill="currentColor"><circle cx="92" cy="347" r="5"/><circle cx="493" cy="239" r="4"/><circle cx="411" cy="358" r="4"/></g>
    </svg>
  </div>
  <?php endif; ?>
</section>
<?php if ($shopPreview && !$frontShop) $renderShelf(); ?>
<?php if ($stats): ?>
<section class="vz-stats">
  <?php foreach ($stats as [$value, $label]): ?><article><strong><bdi><?=Security::e((string)$value)?></bdi></strong><span><?=Security::e((string)$label)?></span></article><?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($body !== ''): ?>
<section id="home-content" class="vz-section content-section">
  <?php if ($title !== ($page['title'] ?? '')): ?><h2><?=Security::e((string)$page['title'])?></h2><?php endif; ?>
  <div class="content-body"><?=$body?></div>
</section>
<?php endif; ?>
<?php foreach (['features' => $features, 'steps' => $steps] as $group => $items): ?>
<?php if ($items): ?>
<section class="vz-section">
  <div class="section-heading"><span><?=Security::e($pick($group.'_label', $copy[$group.'_label']))?></span><h2><?=Security::e($pick($group.'_title', $copy[$group.'_title']))?></h2></div>
  <div class="<?=$group === 'features' ? 'feature-grid' : 'steps-grid'?>">
  <?php foreach ($items as $index => [$name, $detail]): ?>
    <article><bdi class="vz-number" dir="ltr"><?=str_pad((string)($index+1),2,'0',STR_PAD_LEFT)?></bdi><div><h3><?=Security::e((string)$name)?></h3><p><?=Security::e((string)$detail)?></p></div></article>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($latestPosts && !$frontPosts) $renderHeadlines(); ?>
<?php if ($faqs): ?>
<section class="vz-section faq">
  <div class="section-heading"><span><?=Security::e($copy['faq_label'])?></span><h2><?=Security::e($copy['faq_title'])?></h2></div>
  <div class="faq-list">
    <?php foreach ($faqs as [$question, $answer]): ?>
      <details><summary><?=Security::e((string)$question)?></summary><p><?=Security::e((string)$answer)?></p></details>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php if ($pick('primary_cta_url') !== '' && $actions[0][0] === $pick('primary_cta_url')): ?>
<section class="final-cta">
  <div><h2><?=Security::e($pick('site_tagline', $copy['ready']))?></h2><p><?=Security::e($pick('site_description', $copy['ready_text']))?></p></div>
  <a href="<?=Security::e($actions[0][0])?>"><?=Security::e($actions[0][1])?></a>
</section>
<?php endif; ?>
<script nonce="<?=Security::e(Security::cspNonce())?>" type="application/ld+json"><?=json_encode(['@context'=>'https://schema.org','@type'=>'Organization','name'=>$siteName,'description'=>$settings['site_description.'.$locale]??$settings['site_description']??$text,'url'=>($_SERVER['REQUEST_SCHEME']??'https').'://'.($_SERVER['HTTP_HOST']??'')],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
