<div class="page-h"><div><h1>Reports</h1><p>CSV download (opens in Excel)</p></div></div>
<form class="card" method="get" id="rep"><div class="row"><div class="f"><label class="l">From (date)</label><input type="date" name="from"></div><div class="f"><label class="l">To (date)</label><input type="date" name="to"></div></div>
<div class="grid g2"><?php foreach ($reports as $k => $l): ?><button class="btn" type="submit" formaction="<?= e(url('/reports/' . $k)) ?>" style="justify-content:flex-start">⬇ <?= e($l) ?></button><?php endforeach; ?></div></form>
