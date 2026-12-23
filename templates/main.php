<?php
/** @var array $_ */

use OCA\Mihrab\Service\Times;

$l = $_['l'];
/** @var Times $times */
$times = $_['times'];
$day = $_['day'];
$clock = $_['choices']['clock'];
$date = $_['date'];
$url = \OC::$server->get(\OCP\IURLGenerator::class);
?>
<div id="app-content" class="mihrab-page">
<div class="mihrab">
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
	<h2><bdi><?php p($day['place']['name']); ?></bdi><?php if (!empty($day['place']['country']) && class_exists(\Locale::class)) {
		p($l->t(', ') . \Locale::getDisplayRegion('und-' . $day['place']['country'], $l->getLocaleCode()));
	} ?></h2>
	<p class="mihrab-date"><?php p($date($day['date'], 'full')); ?><?php if (!empty($day['hijri'])) { ?> · <bdi><?php p($times->hijri($day['hijri'])); ?></bdi><?php } ?></p>

	<?php if (!empty($day['next'])) { ?>
		<p class="mihrab-next" data-next="<?php p($day['next']['iso']); ?>" data-text="<?php p($l->t('Next: %1$s at %2$s, in %3$s', [$times->label($day['next']['prayer']), Times::shown($day['next']['printed'], $clock), '{in}'])); ?>">
			<?php p($l->t('Next: %1$s at %2$s', [$times->label($day['next']['prayer']), Times::shown($day['next']['printed'], $clock)])); ?>
		</p>
	<?php } ?>

	<?php if ($day['times'] === null) { ?>
		<div class="mihrab-notice"><?php p($day['note'] ?? $l->t('There are no times for today.')); ?></div>
	<?php } else { ?>
		<ul class="mihrab-times">
		<?php foreach (Times::PRAYERS as $prayer) {
			$isNext = !empty($day['next']) && $day['next']['prayer'] === $prayer && $day['next']['date'] === $day['date']; ?>
			<li<?php if ($isNext) { print_unescaped(' class="mihrab-is-next" aria-current="true"'); } ?>>
				<img src="<?php p($url->imagePath('mihrab', "$prayer.svg")); ?>" alt="">
				<span><?php p($times->label($prayer)); ?></span>
				<span class="mihrab-time"><?php p(Times::shown($day['times'][$prayer]['printed'], $clock)); ?></span>
			</li>
		<?php } ?>
		</ul>
		<?php if (!empty($day['night'])) { ?>
			<p class="mihrab-night">
				<span><?php p($l->t('Islamic midnight')); ?> <?php p(Times::shown($day['night']['midnight']['printed'], $clock)); ?></span>
				<span><?php p($l->t('Last third of the night')); ?> <?php p(Times::shown($day['night']['lastThird']['printed'], $clock)); ?></span>
			</p>
		<?php } ?>
	<?php } ?>

	<p class="mihrab-basis"><bdi><?php p($day['source']['label']); ?></bdi>. <?php p($times->basis($day['source'])); ?></p>
	<?php if (($day['place']['distanceKm'] ?? 0) >= 10) { ?>
		<p class="mihrab-basis"><?php p($l->t('The nearest listed place, %d km from the point given.', [(int)round($day['place']['distanceKm'])])); ?></p>
	<?php } ?>
	<?php if (!empty($day['hijriCalendar'])) { ?>
		<p class="mihrab-basis"><?php p($day['hijriCalendar']['predicted']
			? $l->t('Hijri date: %s, this month predicted and not yet announced.', [$day['hijriCalendar']['name']])
			: $l->t('Hijri date: %s.', [$day['hijriCalendar']['name']])); ?></p>
	<?php } ?>
	<?php if (!empty($day['clock']['label'])) { ?>
		<p class="mihrab-basis"><?php p($l->t('Times are on the clock there: %s.', [$day['clock']['label']])); ?></p>
	<?php } ?>
<?php } ?>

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

<?php if ($_['month'] !== null) {
	$first = new DateTimeImmutable($_['shown'] . '-01', new DateTimeZone('UTC'));
	$link = fn (string $by): string => $url->linkToRoute('mihrab.page.index', ['month' => $first->modify($by)->format('Y-m')]);
	?>
	<div class="mihrab-month-head">
		<a class="button" href="<?php p($link('-1 month')); ?>" aria-label="<?php p($l->t('Previous month')); ?>">‹</a>
		<h3><?php p($date($_['shown'] . '-01', 'month')); ?></h3>
		<a class="button" href="<?php p($link('+1 month')); ?>" aria-label="<?php p($l->t('Next month')); ?>">›</a>
	</div>
	<div class="mihrab-scroll">
		<table>
			<thead><tr><th scope="col"><?php p($l->t('Day')); ?></th><?php foreach (Times::PRAYERS as $prayer) { ?><th scope="col"><?php p($times->label($prayer)); ?></th><?php } ?></tr></thead>
			<tbody>
			<?php foreach ($_['month']['days'] as $row) { ?>
				<tr<?php if ($row['date'] === $day['date']) { print_unescaped(' class="mihrab-today"'); } ?>>
					<td><?php p((string)(int)substr($row['date'], 8)); ?></td>
					<?php foreach (Times::PRAYERS as $prayer) { ?><td><?php p($row['times'] === null ? '–' : Times::shown($row['times'][$prayer], $clock)); ?></td><?php } ?>
				</tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
	<?php $statuses = array_unique(array_column($_['month']['days'], 'status'));
	if (in_array('method-only', $statuses, true) && $day['source']['status'] !== 'method-only') { ?>
		<p class="mihrab-basis"><?php p($times->basis(['status' => 'method-only'])); ?></p>
	<?php } ?>
<?php } ?>
</div>
</div>
