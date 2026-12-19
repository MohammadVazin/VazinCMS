<?php
use VazinCMS\Security;
use VazinCMS\UiLocale;

$lang = UiLocale::locale();
$column = ['en'=>0, 'fa'=>1, 'ru'=>2, 'ar'=>3][$lang] ?? 0;
$copy = require $root.'/languages/wordpress-import.php';
$label = static fn(string $key): string => Security::e($copy[$key][$column]);
$replayed = ($stats['replayed'] ?? false) === true;
?>
<section class="panel cms-wxr" aria-labelledby="wxr-title">
  <h1 id="wxr-title"><?= $label('title') ?></h1>
  <p><?= $label('intro') ?></p>
  <?php if ($error): ?>
    <p class="alert error" role="alert"><?= $label(match (http_response_code()) {403=>'forbidden', 400=>'invalid', default=>'unavailable'}) ?></p>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="stack">
    <input type="hidden" name="_csrf" value="<?= Security::e(Security::csrf()) ?>">
    <input type="hidden" name="action" value="wordpress_wxr">
    <label for="wordpress-wxr-file"><?= $label('file') ?> <bdi dir="ltr">XML / WXR</bdi></label>
    <input id="wordpress-wxr-file" type="file" name="wordpress_wxr" accept=".xml,.wxr,application/xml,text/xml" required aria-describedby="wxr-limit">
    <label for="wordpress-wxr-language"><?= $label('language') ?></label>
    <select id="wordpress-wxr-language" name="locale">
      <?php foreach (['fa'=>'فارسی','en'=>'English','ru'=>'Русский','ar'=>'العربية','tr'=>'Türkçe','hy'=>'Հայերեն','kk'=>'Қазақша','tg'=>'Тоҷикӣ','zh'=>'中文'] as $key=>$name): ?>
        <option lang="<?= $key ?>" value="<?= $key ?>"<?= $key===($_POST['locale'] ?? $lang)?' selected':'' ?>><?= Security::e($name) ?></option>
      <?php endforeach; ?>
    </select>
    <p id="wxr-limit"><?= $label('limit') ?></p>
    <button type="submit"><?= $label('submit') ?></button>
  </form>
</section>
<?php if (is_array($stats)): ?>
<section class="panel cms-wxr" aria-labelledby="wxr-outcome">
  <h2 id="wxr-outcome"><?= $label($replayed ? 'prior' : 'result') ?></h2>
  <p role="status"><?php if ($replayed): ?><?= $label('replay') ?><?php elseif ($lang==='fa'): ?><?= (int)$stats['created'] ?> <?= $label('success') ?><?php else: ?><?= $label('success') ?> <bdi dir="ltr"><?= (int)$stats['created'] ?></bdi><?php endif; ?></p>
  <dl>
    <?php foreach (['job_id','scanned','created','skipped','previously_imported','attachments_skipped','menu_items_skipped'] as $metric): ?>
      <?php if (isset($stats[$metric])): ?>
        <div><dt><?= $label($metric) ?></dt><dd><bdi dir="ltr"><?= (int)$stats[$metric] ?></bdi></dd></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </dl>
  <a href="/admin/pages?type=all"><?= $label('review') ?></a>
</section>
<?php endif; ?>
