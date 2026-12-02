<?php
use App\Models\CampusSchedule;

$submittedAge = static function (array $submission): string {
    $minutes = (int) floor((time() - (new DateTimeImmutable($submission['submitted_at'], new DateTimeZone('UTC')))->getTimestamp()) / 60);
    if ($minutes < 1) {
        return 'just now';
    }
    if ($minutes < 60) {
        return $minutes . 'm ago';
    }
    if ($minutes < 1440) {
        return floor($minutes / 60) . 'h ago';
    }
    return floor($minutes / 1440) . 'd ago';
};
$whenLabel = static fn (array $record): string =>
    (new DateTimeImmutable($record['date']))->format('D, M j') . ' · ' . CampusSchedule::timeLabel($record);
?>
<header class="page-header">
  <div>
    <span class="eyebrow">Campus administration</span>
    <h1 class="page-title">Dashboard</h1>
    <p class="page-subtitle">Review campus activity and resolve scheduling issues.</p>
  </div>
</header>

<div class="admin-dashboard-metrics">
  <a class="card stat-card admin-metric" href="#adminPendingTitle">
    <span class="stat-card__label">Pending review</span>
    <span class="stat-card__value tabular-nums<?= $pendingCount ? ' admin-metric__value--alert' : '' ?>"><?= $pendingCount ?></span>
  </a>
  <a class="card stat-card admin-metric" href="#adminConflictsTitle">
    <span class="stat-card__label">Venue conflicts</span>
    <span class="stat-card__value tabular-nums<?= $conflictCount ? ' admin-metric__value--alert' : '' ?>"><?= $conflictCount ?></span>
  </a>
  <a class="card stat-card admin-metric" href="<?= esc(site_url('admin/calendar'), 'attr') ?>">
    <span class="stat-card__label">This week’s events</span>
    <span class="stat-card__value tabular-nums"><?= $thisWeekCount ?></span>
  </a>
  <a class="card stat-card admin-metric" href="#adminWeekTitle">
    <span class="stat-card__label">Published this week</span>
    <span class="stat-card__value tabular-nums"><?= $publishedCount ?></span>
  </a>
</div>

<section class="card admin-section" id="adminPending" aria-labelledby="adminPendingTitle">
  <div class="admin-section__heading">
    <h2 class="section-heading" id="adminPendingTitle">Needs your review</h2>
    <a class="btn btn--secondary btn--sm" href="<?= esc(site_url('admin/reviews'), 'attr') ?>">View full queue</a>
  </div>
  <?php if (! $submissions): ?>
    <div class="admin-empty">
      <i data-lucide="circle-check-big" aria-hidden="true"></i>
      <strong>You’re all caught up</strong>
      <p>New submissions will appear here.</p>
    </div>
  <?php endif; ?>
  <?php foreach ($submissions as $submission): ?>
    <div class="admin-list-row">
      <div>
        <div class="admin-list-row__badges">
          <span class="badge badge--warning"><?= $submission['resubmitted'] ? 'Resubmitted' : 'Pending' ?></span>
        </div>
        <strong><?= esc($submission['title']) ?></strong>
        <div class="meta-text"><?= esc($whenLabel($submission) . ' · ' . $submission['venue']) ?></div>
        <div class="meta-text">Organizer: <?= esc($submission['organizer']) ?> · submitted <?= esc($submittedAge($submission)) ?></div>
      </div>
      <a class="btn btn--primary btn--sm" href="<?= esc(site_url('admin/reviews') . '#review-' . $submission['review_id'], 'attr') ?>" aria-label="<?= esc('Review submission: ' . $submission['title'], 'attr') ?>">Review submission</a>
    </div>
  <?php endforeach; ?>
</section>

<div class="admin-dashboard-columns">
  <section class="card admin-section" aria-labelledby="adminConflictsTitle">
    <div class="admin-section__heading">
      <h2 class="section-heading" id="adminConflictsTitle">Upcoming venue conflicts</h2>
    </div>
    <?php if (! $conflicts): ?>
      <div class="admin-empty">
        <i data-lucide="circle-check-big" aria-hidden="true"></i>
        <strong>No conflicts detected</strong>
        <p>No upcoming venue overlaps found.</p>
      </div>
    <?php endif; ?>
    <?php foreach ($conflicts as [$first, $second]): ?>
      <div class="admin-conflict-row">
        <div class="admin-conflict-row__head">
          <i data-lucide="triangle-alert" aria-hidden="true"></i>
          <strong><?= esc($first['venue']) ?></strong>
          <span class="meta-text">Two events overlap on <?= esc((new DateTimeImmutable($first['date']))->format('D, M j')) ?></span>
        </div>
        <ul class="admin-conflict-pair">
          <li><?= esc($first['title'] . ' · ' . CampusSchedule::timeLabel($first)) ?></li>
          <li><?= esc($second['title'] . ' · ' . CampusSchedule::timeLabel($second)) ?></li>
        </ul>
        <a class="btn btn--secondary btn--sm" href="<?= esc(site_url('admin/calendar') . '?date=' . $first['date'] . '#admin-day', 'attr') ?>">Resolve conflict</a>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="card admin-section" aria-labelledby="adminWeekTitle">
    <div class="admin-section__heading">
      <h2 class="section-heading" id="adminWeekTitle">This week’s publishing status</h2>
    </div>
    <?php if (! $approved): ?>
      <div class="admin-empty">
        <i data-lucide="circle-check-big" aria-hidden="true"></i>
        <strong>You’re all caught up</strong>
        <p>No events require publishing attention this week.</p>
      </div>
    <?php endif; ?>
    <?php foreach ($approved as $event): ?>
      <div class="admin-list-row">
        <div>
          <strong><?= esc($event['title']) ?></strong>
          <div class="meta-text"><?= esc($whenLabel($event)) ?></div>
          <div class="meta-text"><?= esc($event['venue']) ?></div>
        </div>
        <span class="badge<?= $event['schedule_status'] === 'published' ? '' : ' badge--success' ?>"><?= match ($event['schedule_status']) {
          'approved' => 'Approved',
          'published' => 'Published',
          default => 'No approval required',
        } ?></span>
      </div>
    <?php endforeach; ?>
  </section>
</div>
