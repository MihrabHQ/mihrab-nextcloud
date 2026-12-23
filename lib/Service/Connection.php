<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\IL10N;

/** Finding, choosing and checking the way to mihrab-cli, for the settings page and `occ`. */
class Connection {
	/** Where a Mihrab server is when it was put beside Nextcloud: by its container's name, on this machine, on the Docker host. */
	private const USUAL = [
		'http://mihrab:3847',
		'http://127.0.0.1:3847',
		'http://host.docker.internal:3847',
		'http://172.17.0.1:3847',
	];

	public function __construct(
		private Times $times,
		private Settings $settings,
		private Program $program,
		private IL10N $l,
	) {
	}

	/** @return array{connected: bool, kind?: string, where?: string, version?: string, error?: string} */
	public function status(): array {
		try {
			if ($this->settings->server() === '' && $this->program->path() === null) {
				return ['connected' => false, 'error' => $this->l->t('Not connected yet.')];
			}
			$source = $this->times->source();
			$status = $source->status();
			// Past "it is there": the question every page asks first, which an older version would not know.
			if (!is_array($source->places('Oslo', 1)['places'] ?? null)) {
				throw new MihrabException($this->l->t('Mihrab gave an answer this app does not understand. One of the two is probably too old.'), MihrabException::NOT_CONNECTED);
			}
			return ['connected' => true] + $status;
		} catch (MihrabException $e) {
			return ['connected' => false, 'error' => $e->getMessage()];
		}
	}

	/** Uses the server at this address, when Mihrab answers there; '' goes back to the program on this machine. */
	public function connect(string $url): array {
		if (trim($url) === '') {
			$this->settings->setServer('');
			return $this->status();
		}
		$url = ServerSource::normaliseUrl($url, $this->l);
		$this->times->serverAt($url)->status();
		$this->settings->setServer($url);
		return $this->status();
	}

	/** The first of the usual places where a Mihrab server answers, or null. */
	public function find(): ?string {
		foreach (self::USUAL as $url) {
			try {
				$this->times->serverAt($url, 3)->status();
				return $url;
			} catch (MihrabException) {
				continue;
			}
		}
		return null;
	}
}
