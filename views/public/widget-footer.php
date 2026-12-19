<?php if (!empty($widgetAreas[$widgetSidebar])): ?>
<aside class="public-card vz-widget-area vz-widget-area--<?= \VazinCMS\Security::e($widgetSidebar) ?>">
  <?= $widgetAreas[$widgetSidebar] ?>
</aside>
<?php endif; ?>
<?php if (!empty($widgetAreas['footer_col_1']) || !empty($widgetAreas['footer_col_2']) || !empty($widgetAreas['footer_col_3'])): ?>
<div class="grid three vz-widget-footer">
  <?php foreach (['footer_col_1', 'footer_col_2', 'footer_col_3'] as $widgetColumn): ?>
    <?php if (!empty($widgetAreas[$widgetColumn])): ?>
    <aside class="public-card vz-widget-area vz-widget-area--<?= \VazinCMS\Security::e($widgetColumn) ?>">
      <?= $widgetAreas[$widgetColumn] ?>
    </aside>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
<?php endif; ?>
