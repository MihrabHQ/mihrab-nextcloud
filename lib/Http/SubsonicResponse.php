<?php

declare(strict_types=1);

namespace OCA\Mihrab\Http;

use OCP\AppFramework\Http\Response;

/**
 * An answer in the protocol's envelope, as XML, JSON or JSONP. Always HTTP
 * 200: a player reads what went wrong from the envelope.
 *
 * @template-extends Response<int, array<string, mixed>>
 */
class SubsonicResponse extends Response {
	private const NS = 'http://subsonic.org/restapi';

	/** @param array{f?: mixed, callback?: mixed} $sent */
	public function __construct(
		private array $answer,
		private array $sent,
		private string $version,
		private bool $ok = true,
	) {
		parent::__construct();
		$this->addHeader('Content-Type', match ($this->format()) {
			'json' => 'application/json; charset=utf-8',
			'jsonp' => 'application/javascript; charset=utf-8',
			default => 'application/xml; charset=utf-8',
		});
		$this->addHeader('Cache-Control', 'no-store');
	}

	public static function failure(int $code, string $message, array $sent, string $version): self {
		return new self(['error' => ['code' => $code, 'message' => $message]], $sent, $version, false);
	}

	private function format(): string {
		$f = $this->sent['f'] ?? '';
		$callback = $this->sent['callback'] ?? '';
		return $f === 'json' ? 'json' : ($f === 'jsonp' && is_string($callback) && preg_match('/^[\w$.]{1,100}$/', $callback) === 1 ? 'jsonp' : 'xml');
	}

	public function render(): string {
		$envelope = ['status' => $this->ok ? 'ok' : 'failed', 'version' => '1.16.1', 'type' => 'mihrab', 'serverVersion' => $this->version, 'openSubsonic' => true];
		if ($this->format() === 'xml') {
			return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . self::xml('subsonic-response', ['xmlns' => self::NS] + $envelope + $this->answer);
		}
		// What is empty is an object in the protocol wherever it is not said to be a list.
		$answer = array_map(fn ($v) => $v === [] ? new \stdClass() : $v, $this->answer);
		$json = json_encode(['subsonic-response' => $envelope + $answer], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return $this->format() === 'jsonp' ? "{$this->sent['callback']}($json);" : $json;
	}

	private static function xml(string $name, array $of): string {
		$attributes = '';
		$inside = '';
		foreach ($of as $key => $value) {
			if (is_array($value)) {
				foreach ($value !== [] && array_is_list($value) ? $value : ($value === [] && $name !== 'subsonic-response' ? [] : [$value]) as $one) {
					$inside .= is_array($one) ? self::xml((string)$key, $one) : "<$key>" . self::text((string)$one) . "</$key>";
				}
			} elseif ($key === 'value') {
				$inside .= self::text((string)$value); // a genre's name is its element's text
			} elseif ($value !== null) {
				$attributes .= " $key=\"" . self::text(is_bool($value) ? ($value ? 'true' : 'false') : (string)$value) . '"';
			}
		}
		return $inside === '' ? "<$name$attributes/>" : "<$name$attributes>$inside</$name>";
	}

	private static function text(string $s): string {
		return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
