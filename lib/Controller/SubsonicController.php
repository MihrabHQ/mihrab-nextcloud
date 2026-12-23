<?php

declare(strict_types=1);

namespace OCA\Mihrab\Controller;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Http\AudioResponse;
use OCA\Mihrab\Http\SubsonicResponse;
use OCA\Mihrab\Service\Keys;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Shelf;
use OCA\Mihrab\Service\Subsonic;
use OCA\Mihrab\Service\SubsonicException;
use OCA\Mihrab\Service\Surah;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * The music server: `<the app's address>/rest/<question>`, which music players
 * ask with a key made in the app. Without a session and without a form, so
 * Nextcloud's own checks of those are off here.
 *
 * Nextcloud's guard against guessing (BruteForceProtection) is left out on
 * purpose. A key is 25 random letters (124 bits), not a password someone
 * chose, so there is nothing to guess; and the guard shuts out a whole
 * address: a player left with a deleted key, asking again and again, would
 * silence every other player in the house.
 */
class SubsonicController extends Controller {
	public function __construct(
		IRequest $request,
		private Keys $keys,
		private Library $library,
		private Subsonic $subsonic,
		private Shelf $shelf,
		private IAppManager $apps,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function ask(string $question): Response {
		return $this->answer($question);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function askByForm(string $question): Response {
		return $this->answer($question);
	}

	private function answer(string $question): Response {
		$question = (string)preg_replace('/\.view$/i', '', $question);
		$sent = $this->request->getParams();
		$version = $this->apps->getAppVersion(Application::APP_ID);
		try {
			if (strtolower($question) === 'getopensubsonicextensions') {
				return $this->open(new SubsonicResponse(Subsonic::EXTENSIONS, $sent, $version));
			}
			$user = $this->keys->user($sent);
			$id = is_string($sent['id'] ?? null) ? $sent['id'] : '';
			return $this->open(match (strtolower($question)) {
				'stream', 'download' => $this->sound($this->subsonic->surah($this->library->of($user), $id), strtolower($question) === 'download'),
				'getcoverart' => $this->cover($this->subsonic->cover($this->library->of($user), $id)),
				default => new SubsonicResponse($this->subsonic->answer($question, $sent, $user), $sent, $version),
			});
		} catch (SubsonicException $e) {
			return $this->open(SubsonicResponse::failure($e->getCode(), $e->getMessage(), $sent, $version));
		} catch (MihrabException $e) {
			$this->logger->warning('Mihrab could not answer a music player: ' . $e->getMessage(), ['app' => Application::APP_ID]);
			return $this->open(SubsonicResponse::failure(SubsonicException::GENERIC, $e->getMessage(), $sent, $version));
		}
	}

	private function sound(Surah $surah, bool $download): Response {
		$file = $this->shelf->file($surah) ?? throw new SubsonicException('This recitation is being downloaded to the server again.', SubsonicException::NOT_FOUND);
		return new AudioResponse($file, $surah, $this->request->getHeader('Range'), $this->request->getMethod() === 'HEAD', $download);
	}

	private function cover(string $file): Response {
		$response = new DataDisplayResponse((string)file_get_contents($file), 200, ['Content-Type' => 'image/jpeg']);
		$response->cacheFor(7 * 86400);
		return $response;
	}

	/** For players that are web pages. It opens nothing: they have no session here, and send their key. */
	private function open(Response $response): Response {
		$response->addHeader('Access-Control-Allow-Origin', '*');
		return $response;
	}
}
