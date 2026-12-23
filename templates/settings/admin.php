<?php
/** @var array $_ */
$l = $_['l'];
$status = $_['status'];
$url = \OC::$server->get(\OCP\IURLGenerator::class);
$to = fn (string $route): string => $url->linkToRoute("mihrab.admin.$route");
?>
<div class="section mihrab-section mihrab-form-page" id="mihrab-admin"
	data-connect="<?php p($to('connect')); ?>" data-find="<?php p($to('find')); ?>" data-install="<?php p($to('install')); ?>"
	data-place="<?php p($to('place')); ?>" data-sync="<?php p($to('sync')); ?>" data-space="<?php p($to('space')); ?>" data-clear="<?php p($to('clear')); ?>">
	<h2><?php p($l->t('Mihrab')); ?></h2>
	<p class="settings-hint"><?php p($l->t('The prayer times and the list of recitations come from mihrab-cli. It can be a server Nextcloud asks over the network, or a program on this machine.')); ?></p>
	<p class="mihrab-status <?php p($status['connected'] ? 'mihrab-on' : 'mihrab-off'); ?>" id="mihrab-status" role="status">
		<?php if ($status['connected']) {
			p($status['kind'] === 'server'
				? $l->t('Connected to the server at %1$s (version %2$s)', [$status['where'], $status['version']])
				: $l->t('Connected to the program at %1$s (version %2$s)', [$status['where'], $status['version']]));
		} else {
			p($status['error']);
		} ?>
	</p>

	<div class="mihrab-form">
		<h3><?php p($l->t('A server')); ?></h3>
		<p><?php p($l->t('Works with every kind of Nextcloud, and is the one to use when Nextcloud runs in a container: run Mihrab in a container beside it.')); ?></p>
		<div>
			<label for="mihrab-server"><?php p($l->t('Address of the Mihrab server')); ?></label>
			<input type="text" id="mihrab-server" value="<?php p($_['server']); ?>" placeholder="http://mihrab:3847">
		</div>
		<div class="mihrab-buttons">
			<button type="button" class="primary" id="mihrab-connect"><?php p($l->t('Connect')); ?></button>
			<button type="button" id="mihrab-find"><?php p($l->t('Look for it')); ?></button>
		</div>

		<h3><?php p($l->t('A program on this machine')); ?></h3>
		<?php if ($_['obstacle'] !== null) { ?>
			<p><?php p($_['obstacle']); ?></p>
		<?php } else { ?>
			<p><?php $_['program'] !== null
				? p($l->t('Found at %s.', [$_['program']]))
				: p($l->t('There is none yet.')); ?></p>
			<div class="mihrab-buttons">
				<?php if ($_['program'] !== null && $_['server'] !== '') { ?>
					<button type="button" id="mihrab-program"><?php p($l->t('Use the program')); ?></button>
				<?php } ?>
				<?php if ($_['asset'] !== null && ($_['program'] === null || $_['installed'])) { ?>
					<button type="button" id="mihrab-install"><?php p($_['installed'] ? $l->t('Update it') : $l->t('Download and use it')); ?></button>
				<?php } ?>
			</div>
			<?php if ($_['asset'] !== null && $_['program'] === null) { ?>
				<p class="settings-hint"><?php p($l->t('About 160 MB, from the releases of mihrab-cli on GitHub, checked against the release’s checksum.')); ?></p>
			<?php } elseif ($_['asset'] === null) { ?>
				<p class="settings-hint"><?php p($l->t('There is no Mihrab program for this kind of machine (%s). Use a Mihrab server instead.', [PHP_OS_FAMILY . ' ' . php_uname('m')])); ?></p>
			<?php } ?>
			<div>
				<input type="checkbox" class="checkbox" id="mihrab-sync"<?php if ($_['sync']) { print_unescaped(' checked'); } ?>>
				<label for="mihrab-sync"><?php p($l->t('Check GitHub once a week for newer corrections and Hijri months (for the program only)')); ?></label>
			</div>
		<?php } ?>

		<h3><?php p($l->t('Recitations')); ?></h3>
		<p><?php p($l->t('The recitations people choose are downloaded from mp3quran.net and EveryAyah.com to this server, once for everyone, and played from here. When space is needed, those nobody has chosen any more are deleted first.')); ?></p>
		<div>
			<label for="mihrab-space"><?php p($l->t('Space for recordings')); ?></label>
			<select id="mihrab-space">
			<?php foreach ([0 => $l->t('None: nothing is downloaded'), 5 => '5 GB', 10 => '10 GB', 20 => '20 GB', 50 => '50 GB', 100 => '100 GB', -1 => $l->t('No limit')] as $gb => $name) { ?>
				<option value="<?php p((string)$gb); ?>"<?php if ($_['space'] === $gb) { print_unescaped(' selected'); } ?>><?php p($name); ?></option>
			<?php } ?>
			</select>
			<p class="settings-hint" id="mihrab-used"><?php p($l->t('%s used now. Most recitations are 1 to 2 GB, and all of them together are about 100 GB.', [$_['used']])); ?></p>
			<?php if ($_['unwanted'] !== '') { ?>
				<button type="button" id="mihrab-clear"><?php p($l->t('Delete what nobody has chosen (%s)', [$_['unwanted']])); ?></button>
			<?php } ?>
		</div>

		<h3><?php p($l->t('City for everyone')); ?></h3>
		<p><?php p($l->t('Shown to people who have not chosen their own.')); ?></p>
		<?php print_unescaped($this->inc('place', ['l' => $l, 'place' => $_['place'], 'none' => $l->t('none')])); ?>
		<p class="mihrab-said" role="status"></p>
	</div>
</div>
