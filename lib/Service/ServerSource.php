<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\Http\Client\IClientService;
use OCP\IL10N;

/** `mihrab serve`: a container beside Nextcloud, or any machine it can reach. */
class ServerSource implements Source {
	public function __construct(
		private IClientService $http,
		private IL10N $l,
		private string $url,
		private int $timeout = 15,
	) {
	}

	/** The address as it is kept, or an exception when it is not one. */
	public static function normaliseUrl(string $url, IL10N $l): string {
		$url = trim($url);
		$parts = parse_url($url = rtrim(str_contains($url, '://') ? $url : "http://$url", '/'));
		if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === ''
			|| isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) {
			throw new MihrabException($l->t('That is not an address. It looks like http://mihrab:3847'), MihrabException::NOT_CONNECTED);
		}
		return $url;
	}

	public function today(array $where): array {
		return $this->get('/api/today', $where + ['clock' => '24h']);
	}

	public function month(string $month, array $where): array {
		return $this->get('/api/month', $where + ['month' => $month, 'clock' => '24h']);
	}

	public function places(string $query, int $limit): array {
		return $this->get('/api/places', ['q' => $query, 'limit' => $limit]);
	}

	public function quran(): array {
		return $this->get('/api/quran', []);
	}

	/** One started without a city is well too: here everyone has their own. */
	public function hasOwnPlace(): bool {
		return is_string($this->get('/health', [])['place'] ?? null);
	}

	public function status(): array {
		$health = $this->get('/health', []);
		if (($health['ok'] ?? null) !== true || !is_string($health['version'] ?? null)) {
			throw $this->notMihrab();
		}
		return ['kind' => 'server', 'where' => $this->url, 'version' => $health['version']];
	}

	private function notMihrab(): MihrabException {
		return new MihrabException($this->l->t('Something answers at %s, but it is not Mihrab.', [$this->url]), MihrabException::NOT_CONNECTED);
	}

	private function get(string $path, array $query): array {
		try {
			$response = $this->http->newClient()->get($this->url . $path, [
				'query' => $query,
				'timeout' => $this->timeout,
				'connect_timeout' => min(5, $this->timeout),
				'http_errors' => false,
				// The address is the administrator's own, and is on the home network more often than not.
				'nextcloud' => ['allow_local_address' => true],
			]);
		} catch (\Exception $e) {
			throw new MihrabException(
				$this->l->t('Mihrab does not answer at %1$s: %2$s', [$this->url, self::reason($e)]),
				MihrabException::NOT_CONNECTED,
				$e,
			);
		}
		$status = $response->getStatusCode();
		$body = json_decode((string)$response->getBody(), true);
		if (!is_array($body)) {
			throw $this->notMihrab();
		}
		if ($status === 400 && is_string($body['error'] ?? null)) {
			throw new MihrabException($body['error'], MihrabException::REFUSED);
		}
		if ($status !== 200) {
			throw $this->notMihrab();
		}
		return $body;
	}

	/** Guzzle's messages carry the whole address with its query, and so the reader's place; the cause is enough. */
	private static function reason(\Exception $e): string {
		return preg_match('/^cURL error \d+: (.+?)(?: \(see |$)/s', $e->getMessage(), $m) === 1 ? $m[1] : (new \ReflectionClass($e))->getShortName();
	}
}
