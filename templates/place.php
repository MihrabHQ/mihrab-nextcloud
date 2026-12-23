<?php
/**
 * Choosing a place: a search among the listed ones, or coordinates.
 *
 * @var array $_ `l`, and `place`: the one chosen now, or null
 */
$l = $_['l'];
$place = $_['place'];
?>
<div class="mihrab-place" data-place="<?php p(json_encode($place)); ?>"
	data-search="<?php p(\OC::$server->get(\OCP\IURLGenerator::class)->linkToRoute('mihrab.place.search')); ?>">
	<label for="mihrab-search"><?php p($l->t('City, or latitude and longitude')); ?></label>
	<input type="text" id="mihrab-search" autocomplete="off" placeholder="<?php p($l->t('Stockholm, or 59.33, 18.07')); ?>">
	<p class="mihrab-chosen"><?php p($l->t('Chosen:')); ?> <strong><?php p($place['name'] ?? $_['none']); ?></strong>
		<button type="button" class="mihrab-clear"<?php if ($place === null) { print_unescaped(' hidden'); } ?>><?php p($l->t('Clear')); ?></button></p>
	<ul class="mihrab-found" aria-live="polite"></ul>
</div>
