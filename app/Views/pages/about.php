<?php
/** About Us — fully static editorial content. */
$problems = [
    ['icon' => 'user-round-x', 'title' => 'Delegating responsibilities', 'text' => 'Responsibilities can be hard to distribute and track across student officers.'],
    ['icon' => 'calendar-x', 'title' => 'Disorganized preparation', 'text' => 'Event preparation and scheduling often live in scattered messages and notes.'],
    ['icon' => 'users', 'title' => 'Managing participants', 'text' => 'Coordinating participants and attendance is difficult without a shared view.'],
    ['icon' => 'chart-no-axes-column', 'title' => 'Monitoring progress', 'text' => 'It is rarely clear which tasks are done and what still needs attention.'],
];
$audience = [
    ['icon' => 'user-round-check', 'title' => 'Student officers', 'text' => 'Lead planning and delegate work with a clear shared checklist.'],
    ['icon' => 'building-2', 'title' => 'School organizations', 'text' => 'Keep every club event on one consistent, accessible workspace.'],
    ['icon' => 'calendar-check-2', 'title' => 'Event organizers', 'text' => 'Coordinate schedules, venues, requirements and budgets in one place.'],
    ['icon' => 'users-round', 'title' => 'Student participants', 'text' => 'See clear event details and know how to take part.'],
];
$team = [
    ['photo' => 'team-left.jpg', 'name' => 'Eli Jared Galarpe', 'role' => 'UI/UX Designer'],
    ['photo' => 'team-center.jpg', 'name' => 'Kenneth E. Rosell', 'role' => 'Back-End Developer'],
    ['photo' => 'team-right.jpg', 'name' => 'Hezron Asutilla', 'role' => 'Front-End Developer'],
];
?>
<section class="about-hero anim-item">
  <span class="eyebrow">About us</span>
  <h1>Making school event planning simpler.</h1>
  <p>EventsHub is designed to help student officers and school organizations organize events, coordinate responsibilities, and manage activities through a centralized workspace.</p>
  <a class="btn btn--primary" href="<?= esc(parse_url(site_url('events'), PHP_URL_PATH), 'attr') ?>" style="margin-top:14px;"><i data-lucide="arrow-right" aria-hidden="true"></i><span>Explore Events</span></a>
</section>

<section class="section-block" aria-labelledby="whyTitle">
  <div class="section-head-block anim-item">
    <div>
      <span class="eyebrow">Why we created EventsHub</span>
      <h2 class="section-heading" id="whyTitle">Planning should feel organized, not overwhelming.</h2>
    </div>
  </div>
  <div class="problem-grid">
    <?php foreach ($problems as $problem) : ?>
      <article class="card problem-card card-interactive anim-item">
        <span class="problem-card__icon"><i data-lucide="<?= esc($problem['icon'], 'attr') ?>" aria-hidden="true"></i></span>
        <div><h3><?= esc($problem['title']) ?></h3><p><?= esc($problem['text']) ?></p></div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="section-block" aria-labelledby="missionVisionTitle">
  <div class="section-head-block anim-item">
    <div>
      <span class="eyebrow">Our direction</span>
      <h2 class="section-heading" id="missionVisionTitle">What guides this workspace.</h2>
    </div>
  </div>
  <div class="mission-grid">
    <article class="card mission-card anim-item">
      <div><span class="mission-card__kicker">Our mission</span>
        <p>To simplify school event planning through organized workflows, better collaboration, and accessible planning tools.</p></div>
    </article>
    <article class="card mission-card anim-item">
      <div><span class="mission-card__kicker">Our vision</span>
        <p>To help student organizations create successful events through efficient planning, clear responsibilities, and smarter coordination.</p></div>
    </article>
  </div>
</section>

<section class="section-block" aria-labelledby="audienceTitle">
  <div class="section-head-block anim-item">
    <div>
      <span class="eyebrow">Who we serve</span>
      <h2 class="section-heading" id="audienceTitle">Built for everyone involved in an event.</h2>
    </div>
  </div>
  <div class="audience-grid">
    <?php foreach ($audience as $group) : ?>
      <article class="card audience-card card-interactive anim-item">
        <span class="audience-card__icon"><i data-lucide="<?= esc($group['icon'], 'attr') ?>" aria-hidden="true"></i></span>
        <h3><?= esc($group['title']) ?></h3><p><?= esc($group['text']) ?></p>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<section class="section-block" aria-labelledby="teamTitle">
  <div class="section-head-block anim-item">
    <div>
      <span class="eyebrow">Our team</span>
      <h2 class="section-heading" id="teamTitle">The people behind the work.</h2>
      <p class="section-lead">A small team building a calmer way to run campus events.</p>
    </div>
  </div>
  <div class="team-grid">
    <?php foreach ($team as $member) : ?>
      <div class="card team-card anim-item">
        <img src="<?= esc(base_url('images/' . $member['photo']), 'attr') ?>" alt="Portrait of <?= esc($member['name'], 'attr') ?>, <?= esc($member['role'], 'attr') ?>" loading="lazy" decoding="async">
        <div class="team-card__body">
          <h3 class="team-card__name"><?= esc($member['name']) ?></h3>
          <span class="team-card__role"><?= esc($member['role']) ?></span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="closing-cta anim-item" aria-labelledby="aboutCtaTitle">
  <span class="eyebrow">Next step</span>
  <h2 id="aboutCtaTitle">See what is planned.</h2>
  <p>Browse the demonstration schedule and open an event to explore its workspace.</p>
  <a class="btn btn--primary" href="<?= esc(parse_url(site_url('events'), PHP_URL_PATH), 'attr') ?>">View Events <i data-lucide="arrow-right" aria-hidden="true"></i></a>
</section>
