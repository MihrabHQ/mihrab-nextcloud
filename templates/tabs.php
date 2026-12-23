<?php
/** @var array $_ `l`, and `here`: the page shown */
$l = $_['l'];
$url = \OC::$server->get(\OCP\IURLGenerator::class);
?>
<nav class="mihrab-tabs" aria-label="<?php p($l->t('Mihrab')); ?>">
	<?php foreach (['page' => $l->t('Prayer times'), 'quran' => $l->t('Quran')] as $page => $name) { ?>
		<a href="<?php p($url->linkToRoute("mihrab.$page.index")); ?>"<?php if ($_['here'] === $page) { print_unescaped(' aria-current="page"'); } ?>><?php p($name); ?></a>
	<?php } ?>
</nav>
