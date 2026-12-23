<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCA\Mihrab\AppInfo\Application;
use OCA\Mihrab\Db\Key;
use OCA\Mihrab\Db\KeyMapper;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;

/**
 * The keys music players sign in with, each its own, so that one can be taken
 * back without the others. A key opens the recitations and nothing else: it
 * is not a password of Nextcloud's.
 */
class Keys {
	/** Without 0, 1, i, l and o: a key is typed on phones and televisions. */
	private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';
	private const MOST = 50;

	public function __construct(
		private KeyMapper $keys,
		private ICrypto $crypto,
		private ISecureRandom $random,
		private IUserManager $users,
		private IAppManager $apps,
		private ITimeFactory $time,
		private IL10N $l,
	) {
	}

	/** @return list<array{id: int, name: string, created: int, lastUsed: int}> */
	public function list(string $userId): array {
		return array_map(fn (Key $k): array => [
			'id' => (int)$k->getId(),
			'name' => $k->getName(),
			'created' => $k->getCreated(),
			'lastUsed' => $k->getLastUsed(),
		], $this->keys->of($userId));
	}

	/** Makes a key and gives it, the one time it is shown. */
	public function create(string $userId, string $name): string {
		$name = mb_substr(trim($name), 0, 100);
		if ($name === '') {
			throw new MihrabException($this->l->t('Give the key a name, such as the player it is for.'), MihrabException::REFUSED);
		}
		if (count($this->keys->of($userId)) >= self::MOST) {
			throw new MihrabException($this->l->t('There are too many keys. Delete one that is not used.'), MihrabException::REFUSED);
		}
		// 25 of 31 letters: 123 bits.
		$secret = implode('-', str_split($this->random->generate(25, self::LETTERS), 5));
		$key = new Key();
		$key->setUserId($userId);
		$key->setName($name);
		$key->setHash(hash('sha256', $secret));
		$key->setSecret($this->crypto->encrypt($secret));
		$key->setCreated($this->time->getTime());
		$this->keys->insert($key);
		return $secret;
	}

	public function delete(string $userId, int $id): void {
		foreach ($this->keys->of($userId) as $key) {
			if ((int)$key->getId() === $id) {
				$this->keys->delete($key);
			}
		}
	}

	public function forget(string $userId): void {
		$this->keys->deleteOf($userId);
	}

	/**
	 * Who is asking, by what a player sends: `apiKey` alone, or `u` with the
	 * key as its password, plain (`p`) or as an MD5 with a salt (`t`, `s`).
	 *
	 * @param array<string, mixed> $sent
	 */
	public function user(array $sent): IUser {
		$get = fn (string $k): string => is_string($sent[$k] ?? null) ? $sent[$k] : '';
		[$apiKey, $u, $p, $t, $s] = array_map($get, ['apiKey', 'u', 'p', 't', 's']);
		if ($apiKey !== '') {
			if ($u . $p . $t . $s !== '') {
				throw new SubsonicException('Send the API key alone, without a user name or password.', SubsonicException::CONFLICT);
			}
			$key = $this->keys->byHash(hash('sha256', $apiKey))
				?? throw new SubsonicException('Invalid API key.', SubsonicException::BAD_KEY);
			return $this->owner($key);
		}
		if ($u === '' || ($p === '' && ($t === '' || $s === ''))) {
			throw new SubsonicException('Send an API key, or a user name and password.', SubsonicException::MISSING);
		}
		if ($p !== '') {
			$plain = str_starts_with($p, 'enc:') ? (string)@hex2bin(substr($p, 4)) : $p;
			$key = $this->keys->byHash(hash('sha256', $plain));
			if ($key !== null && mb_strtolower($key->getUserId()) === mb_strtolower($u)) {
				return $this->owner($key);
			}
		} else {
			$user = $this->users->get($u);
			foreach ($user === null ? [] : $this->keys->of($user->getUID()) as $key) {
				try {
					$secret = $this->crypto->decrypt($key->getSecret());
				} catch (\Exception) {
					continue; // Nextcloud's own secret was changed: this key is of the old one
				}
				if (hash_equals(md5($secret . $s), strtolower($t))) {
					return $this->owner($key);
				}
			}
		}
		throw new SubsonicException('Wrong user name or key. The password is a key made in Mihrab on Nextcloud, and not your Nextcloud password.', SubsonicException::WRONG);
	}

	private function owner(Key $key): IUser {
		$user = $this->users->get($key->getUserId());
		if ($user === null || !$user->isEnabled() || !$this->apps->isEnabledForUser(Application::APP_ID, $user)) {
			throw new SubsonicException('Wrong user name or key.', SubsonicException::WRONG);
		}
		$now = $this->time->getTime();
		if ($key->getLastUsed() < $now - 600) {
			$key->setLastUsed($now);
			$this->keys->update($key);
		}
		return $user;
	}
}
