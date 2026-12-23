<?php

declare(strict_types=1);

// The server and the program give the app the same day, to the minute, and the same recitations: scripts/same.php <nextcloud root> <server>
require $argv[1] . '/lib/base.php';
\OCP\Server::get(\OCP\App\IAppManager::class)->loadApp('mihrab');
$server = \OCP\Server::get(\OCA\Mihrab\Service\Times::class)->serverAt($argv[2]);
$program = new \OCA\Mihrab\Service\ProgramSource(\OCP\Server::get(\OCA\Mihrab\Service\Program::class));
foreach ([['placeId' => 'sweden:stockholm'], ['placeId' => 'norway:NO0301', 'asr' => 'hanafi'], ['lat' => 40.7128, 'lon' => -74.006]] as $where) {
	$times = fn (array $day): array => [array_map(fn (array $t): array => [$t['printed'], $t['iso']], $day['times']), $day['previous'], $day['upcoming']];
	if ($times($server->today($where)) !== $times($program->today($where)) || $server->month('2027-01', $where)['days'] !== $program->month('2027-01', $where)['days']) {
		fwrite(STDERR, 'not the same: ' . json_encode($where) . "\n");
		exit(1);
	}
}

$quran = $server->quran();
if ($quran !== $program->quran() || count($quran['surahs']) !== 114 || $quran['recitations'] === []) {
	fwrite(STDERR, "not the same: the recitations\n");
	exit(1);
}
// Each has a cover of its own.
$library = \OCP\Server::get(\OCA\Mihrab\Service\Library::class);
foreach ($library->all('en') as $id => $r) {
	if (basename($r->cover()) !== "$id.jpg") {
		fwrite(STDERR, "no cover: $id (scripts/covers.py)\n");
		exit(1);
	}
}
if (count($library->all('en')) !== count($quran['recitations'])) {
	fwrite(STDERR, "some recitations of the catalogue are not taken\n");
	exit(1);
}
