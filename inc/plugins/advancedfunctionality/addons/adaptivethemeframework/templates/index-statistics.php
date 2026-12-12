<?php if (!defined('IN_MYBB')) die('No direct access'); ?>
<!--af_advancedstatistic-->
<div class="af_as_section atf-statistics" data-af-as="1">
  <div class="af_as_head">
    <div class="af_as_head_title"><?= htmlspecialchars_uni($title) ?></div>
  </div>

  <div class="af_as_grid">
    <div class="af_as_stats"><?= $cards ?></div>

    <div class="af_as_panel">
      <?= $frame('card') ?>
      <div class="af_as_panel_title"><?= htmlspecialchars_uni($recentTitle).$separator ?></div>
      <div class="af_as_recent_list"><?= $recent ?></div>
    </div>

    <div class="af_as_panel">
      <?= $frame('card') ?>
      <div class="af_as_panel_title"><?= $onlineTitle.$separator ?></div>
      <?= af_atf_index_statistics_chip($nowCounts) ?>
      <div class="af_as_online_grid" tabindex="0" role="group"
           aria-label="<?= htmlspecialchars_uni((string)($lang->af_advancedstatistic_online_now ?? 'Online now')) ?>">
        <?= $avatars ?>
      </div>
    </div>

    <div class="af_as_panel">
      <?= $frame('card') ?>
      <div class="af_as_panel_title"><?= htmlspecialchars_uni($todayTitle).$separator ?></div>
      <?= af_atf_index_statistics_chip($todayCounts) ?>
      <div class="af_as_today_list atf-index__today-users"><?= $todayUsers ?></div>
      <?php if ($record !== ''): ?>
        <div class="atf-index__record">
          <?= $separator.af_adaptivethemeframework_frame_icon('chart').$record ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
