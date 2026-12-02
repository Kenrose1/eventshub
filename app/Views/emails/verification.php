<?= $this->extend('emails/layout') ?>

<?= $this->section('title') ?><?= esc($heading) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<h1 style="margin:0 0 12px; color:#141714; font-size:28px; line-height:34px;"><?= esc($heading) ?></h1>
<p style="margin:0; color:#545f56; font-size:16px; line-height:24px;"><?= esc($instructions) ?></p>

<?php // Keep the digits adjacent in the markup so they copy as a single code. ?>
<p style="margin:24px 0; white-space:nowrap; font-size:26px; font-weight:bold; color:#142037;" dir="ltr"><?php foreach (str_split($code) as $digit): ?><span style="display:inline-block; width:46px; margin:0 4px; border:1px solid #ccd6ce; border-radius:10px; background-color:#f2f4f1; line-height:54px; text-align:center;"><?= esc($digit) ?></span><?php endforeach; ?></p>

<p style="margin:0; color:#177a51; font-size:14px; font-weight:bold; line-height:22px;"><?= esc($expiry) ?></p>
<?= $this->endSection() ?>

<?= $this->section('footer') ?>
<?= esc($ignore) ?>
<?= $this->endSection() ?>
