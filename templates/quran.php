<?php
/** @var array $_ */
$l = $_['l'];
$url = \OC::$server->get(\OCP\IURLGenerator::class);
$chosen = $_['chosen'];
$row = function (?array $key) use ($l, $_): void { ?>
	<li<?php if ($key !== null) { ?> data-id="<?php p((string)$key['id']); ?>"<?php } ?>>
		<div>
			<strong><?php p($key['name'] ?? ''); ?></strong>
			<small><?php if ($key !== null) {
				p($l->t('Made %s', [$_['date']($key['created'])]));
				p(' · ');
				p($key['lastUsed'] > 0 ? $l->t('last used %s', [$_['when']($key['lastUsed'])]) : $l->t('not used yet'));
			} ?></small>
		</div>
		<button type="button" class="mihrab-delete"><?php p($l->t('Delete')); ?></button>
	</li>
<?php };
?>
<div id="app-content" class="mihrab-page">
<div class="mihrab" id="mihrab-quran"
	data-choose="<?php p($url->linkToRoute('mihrab.quran.choose')); ?>"
	data-download="<?php p($url->linkToRoute('mihrab.quran.download')); ?>"
	data-state="<?php p(json_encode((object)$_['state'])); ?>"
	data-players="<?php p($url->linkToRoute('mihrab.quran.players')); ?>"
	data-keys="<?php p($url->linkToRoute('mihrab.quran.createKey')); ?>">
	<?php print_unescaped($this->inc('tabs', ['l' => $l, 'here' => 'quran'])); ?>
	<h2 class="mihrab-title"><?php p($l->t('The Quran in your music player')); ?></h2>
	<p class="mihrab-date"><?php p($l->t('Choose the recitations you want and they are downloaded to this server. Make a key for each player, and listen in any app that speaks Subsonic: on your phone, in the car, or on your speakers at home.')); ?></p>

<?php if ($_['error'] !== null) { ?>
	<div class="mihrab-notice" role="status">
		<?php p($_['error']); ?>
		<?php if ($_['mendUrl'] !== null) { ?>
			<br><a class="button primary" href="<?php p($_['mendUrl']); ?>"><?php p($l->t('Open the settings')); ?></a>
		<?php } ?>
	</div>
<?php } else { ?>
	<section class="mihrab-card">
		<div class="mihrab-card-head">
			<h3><?php p($l->t('Your recitations')); ?></h3>
			<span class="mihrab-date" id="mihrab-count" role="status" data-text="<?php p($l->t('%1$s of %2$s chosen', ['{n}', '{all}'])); ?>"><?php p($l->t('%1$s of %2$s chosen', [(string)count(array_intersect_key($_['recitations'], array_flip($chosen))), (string)count($_['recitations'])])); ?></span>
		</div>
		<p class="mihrab-date"><?php p($l->t('Each recitation is kept once for everyone here. One that somebody else has chosen is yours at once, and it is never deleted while anybody has it.')); ?></p>
		<?php if ($_['off']) { ?>
			<p class="mihrab-notice"><?php p($l->t('Nothing is downloaded on this server just now. An administrator can allow space for recordings in the settings.')); ?></p>
		<?php } ?>
		<input type="search" id="mihrab-filter" placeholder="<?php p($l->t('Find a reciter or a reading')); ?>" aria-label="<?php p($l->t('Find a reciter or a reading')); ?>">
		<ul class="mihrab-albums">
		<?php foreach ($_['recitations'] as $r) { ?>
			<li data-id="<?php p($r->id); ?>" data-find="<?php p($r->reciter . ' ' . $r->reading . ' ' . $r->also); ?>">
				<label>
					<input type="checkbox" value="<?php p($r->id); ?>"<?php if (in_array($r->id, $chosen, true)) { print_unescaped(' checked'); } ?>>
					<img src="<?php p($url->imagePath('mihrab', 'covers/' . basename($r->cover()))); ?>" alt="" loading="lazy" width="800" height="800">
					<span class="mihrab-album-name"><bdi><?php p($r->reciter); ?></bdi></span>
					<span class="mihrab-date"><bdi><?php p($r->reading); ?></bdi></span>
					<span class="mihrab-date mihrab-size"><bdi><?php p($_['size']($r->size())); ?></bdi><?php if (count($r->numbers) < 114) { p(' · ' . $l->t('without surah %s', [implode(', ', array_diff(range(1, 114), $r->numbers))])); } ?></span>
					<span class="mihrab-state"></span>
					<progress class="mihrab-progress" max="<?php p((string)count($r->numbers)); ?>" value="0" hidden></progress>
				</label>
				<button type="button" class="mihrab-listen" data-src="<?php p($url->linkToRoute('mihrab.quran.listen', ['recitation' => $r->id])); ?>"
					aria-label="<?php p($l->t('Hear %s', [$r->reciter])); ?>" aria-pressed="false" hidden></button>
			</li>
		<?php } ?>
		</ul>
		<p class="mihrab-said" role="status"></p>
	</section>
<?php } ?>

	<section class="mihrab-card">
		<h3><?php p($l->t('Connect a music player')); ?></h3>
		<p class="mihrab-date"><?php p($l->t('In the player, add a server of the kind Subsonic, OpenSubsonic or Navidrome, and enter:')); ?></p>
		<dl class="mihrab-connect">
			<dt><?php p($l->t('Server address')); ?></dt>
			<dd><code><?php p($_['address']); ?></code><button type="button" class="mihrab-copy" data-copy="<?php p($_['address']); ?>"><?php p($l->t('Copy')); ?></button></dd>
			<dt><?php p($l->t('User name')); ?></dt>
			<dd><code><?php p($_['user']); ?></code><button type="button" class="mihrab-copy" data-copy="<?php p($_['user']); ?>"><?php p($l->t('Copy')); ?></button></dd>
			<dt><?php p($l->t('Password')); ?></dt>
			<dd><?php p($l->t('A key you make below. Never your Nextcloud password.')); ?></dd>
		</dl>
		<p class="mihrab-date"><?php p($l->t('A player that asks for an API key takes the key alone, without the user name.')); ?></p>
		<div class="mihrab-switch">
			<input type="checkbox" role="switch" id="mihrab-playlists" aria-describedby="mihrab-playlists-hint"<?php if ($_['playlists']) { print_unescaped(' checked'); } ?>>
			<label for="mihrab-playlists"><?php p($l->t('Show reciters as playlists')); ?></label>
			<p class="mihrab-date" id="mihrab-playlists-hint"><?php p($l->t('Each recitation is a playlist with its own cover, and the list of artists in your player gets one entry, Quran, instead of every reciter. Turned off, each reciter is an artist, with his recitations as albums.')); ?></p>
			<p class="mihrab-said" role="status"></p>
		</div>
	</section>

	<section class="mihrab-card">
		<h3><?php p($l->t('Keys')); ?></h3>
		<p class="mihrab-date"><?php p($l->t('One for each player, so that you can take one back without the others. A key only opens the recitations: a player cannot change anything here, or reach your files.')); ?></p>
		<form class="mihrab-new-key">
			<label for="mihrab-key-name"><?php p($l->t('Which player is it for?')); ?></label>
			<div>
				<input type="text" id="mihrab-key-name" maxlength="100" required placeholder="<?php p($l->t('Symfonium on my phone')); ?>">
				<button type="submit" class="primary"><?php p($l->t('Make a key')); ?></button>
			</div>
			<p class="mihrab-said" role="status"></p>
		</form>
		<div class="mihrab-made" hidden>
			<p><?php p($l->t('Your new key. Copy it now: it is not shown again.')); ?></p>
			<p><code></code><button type="button" class="mihrab-copy"><?php p($l->t('Copy')); ?></button></p>
		</div>
		<ul class="mihrab-keys" data-made="<?php p($l->t('Made just now')); ?>">
			<?php foreach ($_['keys'] as $key) {
				$row($key);
			} ?>
		</ul>
		<template><?php $row(null); ?></template>
	</section>
</div>
</div>
