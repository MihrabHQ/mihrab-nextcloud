<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** The mihrab program on the same machine as Nextcloud. */
class ProgramSource implements Source {
	private const OPTIONS = ['placeId' => 'place-id', 'lat' => 'lat', 'lon' => 'lon', 'asr' => 'asr', 'hijri' => 'hijri'];

	public function __construct(
		private Program $program,
	) {
	}

	public function today(array $where): array {
		return $this->ask(['today', '--night', ...$this->options($where)]);
	}

	public function month(string $month, array $where): array {
		return $this->ask(['month', $month, ...$this->options($where)]);
	}

	public function places(string $query, int $limit): array {
		// After `--`, a name that begins with a dash is still a name.
		return $this->ask(['places', "--limit=$limit", '--json', '--', $query], false);
	}

	public function quran(): array {
		return $this->ask(['quran', 'catalog'], false);
	}

	public function hasOwnPlace(): bool {
		return false;
	}

	public function status(): array {
		return ['kind' => 'program', 'where' => (string)$this->program->path(), 'version' => $this->program->version()];
	}

	/** @return list<string> */
	private function options(array $where): array {
		$args = ['--24h'];
		foreach (self::OPTIONS as $key => $option) {
			if (isset($where[$key])) {
				$args[] = "--$option=" . $where[$key];
			}
		}
		return $args;
	}

	/** @param list<string> $args */
	private function ask(array $args, bool $json = true): array {
		$out = json_decode($this->program->run($json ? [...$args, '--json'] : $args), true);
		if (!is_array($out)) {
			throw new MihrabException('Mihrab gave an answer that is not JSON.', MihrabException::NOT_CONNECTED);
		}
		return $out;
	}
}
