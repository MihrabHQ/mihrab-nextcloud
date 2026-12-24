<?php
/** @var array $_ */

use OCA\Mihrab\Service\Times;

$l = $_['l'];
/** @var Times $times */
$times = $_['times'];
$day = $_['day'];
$clock = $_['choices']['clock'];
$date = $_['date'];
$count = $_['countdown'];
$now = $_['now'];
$url = \OC::$server->get(\OCP\IURLGenerator::class);
$left = function (string $iso) use ($now): string {
	$s = max(0, strtotime($iso) - $now);
	return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s, 60) % 60, $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
};
$passed = fn (string $iso): bool => strtotime($iso) <= $now;
?>
<div id="app-content" class="mihrab-page">
<div class="mihrab">
<?php print_unescaped($this->inc('tabs', ['l' => $l, 'here' => 'page'])); ?>
<?php if ($_['newApp'] !== null) { ?>
	<p class="mihrab-new"><a href="<?php p($_['settingsUrl']); ?>"><?php p($l->t('Mihrab %s is out. Update it in the settings.', [$_['newApp']])); ?></a></p>
<?php } ?>
<?php if ($_['error'] !== null) { ?>
	<h2><?php p($l->t('Prayer times')); ?></h2>
	<div class="mihrab-notice" role="status">
		<?php p($_['error']); ?>
		<?php if ($_['mendUrl'] !== null) { ?>
			<br><a class="button primary" href="<?php p($_['mendUrl']); ?>"><?php p($l->t('Open the settings')); ?></a>
		<?php } ?>
	</div>
<?php } ?>

<?php if ($day !== null) { ?>
	<header class="mihrab-hero mihrab-<?php p($count['phase'] ?? 'night'); ?>"<?php if ($count !== null) { ?> data-count="<?php p(json_encode($count)); ?>"<?php } ?>>
		<h2><bdi><?php p($day['place']['name']); ?></bdi><?php if (!empty($day['place']['country']) && class_exists(\Locale::class)) {
			p($l->t(', ') . \Locale::getDisplayRegion('und-' . $day['place']['country'], $l->getLocaleCode()));
		} ?></h2>
		<p class="mihrab-date"><?php p($date($day['date'], 'full')); ?><?php if (!empty($day['hijri'])) { ?> · <bdi><?php p($times->hijri($day['hijri'])); ?></bdi><?php } ?></p>

		<?php if ($count !== null) {
			$mark = $count['marks'][0] ?? null; ?>
			<div class="mihrab-counts">
				<section class="mihrab-count mihrab-count-prayer">
					<h3><?php p($l->t('Next prayer: %s', [$count['prayer']['label']])); ?></h3>
					<p class="mihrab-left" role="timer"><bdi><?php p($left($count['prayer']['iso'])); ?></bdi></p>
					<p class="mihrab-at"><?php p($l->t('at %s', [$count['prayer']['time']])); ?></p>
				</section>
				<section class="mihrab-count mihrab-count-mark"<?php if ($mark === null) { print_unescaped(' hidden'); } ?>>
					<h3><?php p($mark['label'] ?? ''); ?></h3>
					<p class="mihrab-left" role="timer"><bdi><?php p($mark === null ? '' : $left($mark['iso'])); ?></bdi></p>
					<p class="mihrab-at" data-text="<?php p($l->t('at %s', ['{time}'])); ?>"><?php p($mark === null ? '' : $l->t('at %s', [$mark['time']])); ?></p>
				</section>
			</div>
			<?php if ($count['from'] !== null) {
				$start = strtotime($count['from']['iso']);
				$span = max(1, strtotime($count['prayer']['iso']) - $start);
				$share = fn (int $at): string => sprintf('%.4F', min(1, max(0, ($at - $start) / $span))); ?>
				<div class="mihrab-rail" aria-hidden="true">
					<svg viewBox="0 0 1 1" preserveAspectRatio="none"><rect class="mihrab-rail-done" width="<?php p($share($now)); ?>" height="1"/></svg>
					<?php foreach ($count['marks'] as $m) { ?><i data-at="<?php p($share(strtotime($m['iso']))); ?>"></i><?php } ?>
				</div>
				<p class="mihrab-ends"><span><?php p($count['from']['label'] . ' ' . $count['from']['time']); ?></span><span><?php p($count['prayer']['label'] . ' ' . $count['prayer']['time']); ?></span></p>
			<?php } ?>
		<?php } elseif ($day['times'] === null) { ?>
			<p class="mihrab-none"><?php p($day['note'] ?? $l->t('There are no times for today.')); ?></p>
		<?php } ?>
	</header>

	<div class="mihrab-cards">
	<?php if ($day['times'] !== null) { ?>
		<section class="mihrab-card">
			<h3><?php p($l->t('Today')); ?></h3>
			<ul class="mihrab-times">
			<?php
			$row = function (string $key, array $time, bool $isMark) use ($times, $clock, $count, $passed, $url): void {
				$isNext = $count !== null && $count['prayer']['iso'] === $time['iso'];
				$class = array_filter([$isMark ? 'mihrab-mark' : '', $isNext ? 'mihrab-is-next' : '', $passed($time['iso']) ? 'mihrab-passed' : '']); ?>
				<li data-iso="<?php p($time['iso']); ?>" class="<?php p(implode(' ', $class)); ?>"<?php if ($isNext) { print_unescaped(' aria-current="true"'); } ?>>
					<?php if (!$isMark) { ?><img src="<?php p($url->imagePath('mihrab', "$key.svg")); ?>" alt=""><?php } ?>
					<span><?php p($times->label($key)); ?></span>
					<span class="mihrab-time"><?php p(Times::shown($time['printed'], $clock)); ?></span>
				</li>
			<?php };
			foreach (Times::PRAYERS as $prayer) {
				$row($prayer, $day['times'][$prayer], $prayer === 'sunrise');
			}
			foreach (['midnight', 'lastThird'] as $mark) {
				if (!empty($day['night'][$mark])) {
					$row($mark, $day['night'][$mark], true);
				}
			} ?>
			</ul>
		</section>
	<?php } ?>

		<div class="mihrab-side">
			<section class="mihrab-card">
				<h3><?php p($l->t('About these times')); ?></h3>
				<?php if ($day['times'] !== null) { ?><p class="mihrab-badge mihrab-badge-<?php p($day['source']['status']); ?>"><?php p($times->basis($day['source'])); ?></p><?php } ?>
				<dl>
					<dt><?php p($l->t('Timetable')); ?></dt>
					<dd><bdi><?php p($day['source']['label']); ?></bdi></dd>
					<?php if (($day['place']['distanceKm'] ?? 0) >= 10) { ?>
						<dt><?php p($l->t('Place')); ?></dt>
						<dd><?php p($l->t('The nearest listed place, %d km from the point given.', [(int)round($day['place']['distanceKm'])])); ?></dd>
					<?php } ?>
					<?php if (!empty($day['hijriCalendar'])) { ?>
						<dt><?php p($l->t('Hijri calendar')); ?></dt>
						<dd><bdi><?php p($day['hijriCalendar']['name']); ?></bdi><?php if ($day['hijriCalendar']['predicted']) { ?><br><?php p($l->t('This month is predicted and not yet announced.')); ?><?php } ?></dd>
					<?php } ?>
					<?php if (!empty($day['clock']['label'])) { ?>
						<dt><?php p($l->t('Clock')); ?></dt>
						<dd><bdi><?php p(str_replace('_', ' ', $day['clock']['label'])); ?></bdi></dd>
					<?php } ?>
				</dl>
			</section>
<?php } ?>

			<section class="mihrab-card">
				<details<?php if ($day === null && $_['mendUrl'] === null) { print_unescaped(' open'); } ?>>
					<summary><?php p($l->t('Change city, Asr or clock')); ?></summary>
					<form class="mihrab-form" id="mihrab-settings" data-save="<?php p($url->linkToRoute('mihrab.place.save')); ?>">
						<?php print_unescaped($this->inc('place', ['l' => $l, 'place' => $_['place'], 'none' => $day['place']['name'] ?? $l->t('none')])); ?>
						<div>
							<label for="mihrab-asr"><?php p($l->t('Asr')); ?></label>
							<select id="mihrab-asr" name="asr">
							<?php foreach (['printed' => $l->t('As the timetable prints it'), 'shafii' => $l->t('Shāfiʿī, Mālikī and Ḥanbalī'), 'hanafi' => $l->t('Ḥanafī')] as $value => $name) { ?>
								<option value="<?php p($value); ?>"<?php if ($_['choices']['asr'] === $value) { print_unescaped(' selected'); } ?>><?php p($name); ?></option>
							<?php } ?>
							</select>
						</div>
						<div>
							<label for="mihrab-clock"><?php p($l->t('Clock')); ?></label>
							<select id="mihrab-clock" name="clock">
							<?php foreach (['24h' => '14:30', '12h' => '2:30 PM'] as $value => $name) { ?>
								<option value="<?php p($value); ?>"<?php if ($clock === $value) { print_unescaped(' selected'); } ?>><?php p($name); ?></option>
							<?php } ?>
							</select>
						</div>
						<div class="mihrab-buttons"><button type="submit" class="primary"><?php p($l->t('Save')); ?></button></div>
						<p class="mihrab-said" role="status"></p>
					</form>
				</details>
			</section>
<?php if ($day !== null) { ?>
		</div>
	</div>
<?php } ?>

<?php if ($_['month'] !== null) {
	$first = new DateTimeImmutable($_['shown'] . '-01', new DateTimeZone('UTC'));
	$link = fn (string $by): string => $url->linkToRoute('mihrab.page.index', ['month' => $first->modify($by)->format('Y-m')]) . '#mihrab-month';
	?>
	<section class="mihrab-card" id="mihrab-month">
		<div class="mihrab-month-head">
			<a class="button" href="<?php p($link('-1 month')); ?>" aria-label="<?php p($l->t('Previous month')); ?>">‹</a>
			<h3><?php p($date($_['shown'] . '-01', 'month')); ?></h3>
			<a class="button" href="<?php p($link('+1 month')); ?>" aria-label="<?php p($l->t('Next month')); ?>">›</a>
		</div>
		<div class="mihrab-scroll">
			<table>
				<thead><tr><th scope="col"><?php p($l->t('Day')); ?></th><?php foreach (Times::PRAYERS as $prayer) { ?><th scope="col"><?php p($times->label($prayer)); ?></th><?php } ?></tr></thead>
				<tbody>
				<?php foreach ($_['month']['days'] as $row) {
					$class = array_filter([$row['date'] === $day['date'] ? 'mihrab-today' : '', date('N', strtotime($row['date'] . 'T12:00:00Z')) === '5' ? 'mihrab-friday' : '']); ?>
					<tr class="<?php p(implode(' ', $class)); ?>">
						<th scope="row"><?php p($date($row['date'], 'day')); ?></th>
						<?php foreach (Times::PRAYERS as $prayer) { ?><td<?php if ($prayer === 'sunrise') { print_unescaped(' class="mihrab-mark"'); } ?>><?php p($row['times'] === null ? '–' : Times::shown($row['times'][$prayer], $clock)); ?></td><?php } ?>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
		<?php $statuses = array_unique(array_column($_['month']['days'], 'status'));
		if (in_array('method-only', $statuses, true) && $day['source']['status'] !== 'method-only') { ?>
			<p class="mihrab-date"><?php p($times->basis(['status' => 'method-only'])); ?></p>
		<?php } ?>
	</section>
<?php } ?>
</div>
</div>
