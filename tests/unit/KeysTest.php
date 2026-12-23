<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Db\Key;
use OCA\Mihrab\Db\KeyMapper;
use OCA\Mihrab\Service\Keys;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\SubsonicException;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use OCP\Server;
use PHPUnit\Framework\TestCase;

class KeysTest extends TestCase {
	/** @var list<Key> */
	private array $rows = [];
	private bool $enabled = true;
	private Keys $keys;

	protected function setUp(): void {
		$mapper = $this->createMock(KeyMapper::class);
		$mapper->method('insert')->willReturnCallback(function (Key $k): Key {
			$k->setId(count($this->rows) + 1);
			return $this->rows[] = $k;
		});
		$mapper->method('of')->willReturnCallback(fn (string $u) => array_values(array_filter($this->rows, fn (Key $k) => $k->getUserId() === $u)));
		$mapper->method('byHash')->willReturnCallback(fn (string $h) => array_values(array_filter($this->rows, fn (Key $k) => $k->getHash() === $h))[0] ?? null);
		$mapper->method('delete')->willReturnCallback(function (Key $gone): Key {
			$this->rows = array_values(array_filter($this->rows, fn (Key $k) => $k !== $gone));
			return $gone;
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if (!in_array(strtolower($uid), ['hassan', 'bob'], true)) {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn(strtolower($uid));
			$user->method('isEnabled')->willReturnCallback(fn () => $this->enabled);
			return $user;
		});
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000);
		$this->keys = new Keys($mapper, Server::get(ICrypto::class), Server::get(ISecureRandom::class), $users, $apps, $time, $l);
	}

	private function refused(array $sent, int $code): void {
		try {
			$this->keys->user($sent);
			$this->fail(json_encode($sent) . ' was let in');
		} catch (SubsonicException $e) {
			$this->assertSame($code, $e->getCode());
		}
	}

	public function testAKeySignsInEveryWayThereIs(): void {
		$key = $this->keys->create('hassan', 'Phone');
		$this->assertMatchesRegularExpression('/^([a-z2-9]{5}-){4}[a-z2-9]{5}$/', $key);
		foreach ([
			['apiKey' => $key],
			['u' => 'hassan', 'p' => $key],
			['u' => 'Hassan', 'p' => 'enc:' . bin2hex($key)],
			['u' => 'hassan', 't' => md5($key . 'salt'), 's' => 'salt'],
		] as $sent) {
			$this->assertSame('hassan', $this->keys->user($sent)->getUID());
		}
		$this->assertSame(1_800_000_000, $this->keys->list('hassan')[0]['lastUsed']);
	}

	public function testItIsNotKeptAsItIs(): void {
		$key = $this->keys->create('hassan', 'Phone');
		$this->assertStringNotContainsString($key, serialize($this->rows));
	}

	public function testNothingElseSignsIn(): void {
		$key = $this->keys->create('hassan', 'Phone');
		$this->refused([], SubsonicException::MISSING);
		$this->refused(['u' => 'hassan'], SubsonicException::MISSING);
		$this->refused(['u' => ['hassan'], 'p' => [$key]], SubsonicException::MISSING);
		$this->refused(['apiKey' => 'x'], SubsonicException::BAD_KEY);
		$this->refused(['apiKey' => $key, 'u' => 'hassan'], SubsonicException::CONFLICT);
		$this->refused(['u' => 'hassan', 'p' => 'wrong'], SubsonicException::WRONG);
		$this->refused(['u' => 'bob', 'p' => $key], SubsonicException::WRONG);
		$this->refused(['u' => 'bob', 't' => md5($key . 'salt'), 's' => 'salt'], SubsonicException::WRONG);
		$this->refused(['u' => 'nobody', 't' => md5('salt'), 's' => 'salt'], SubsonicException::WRONG);
		$this->enabled = false;
		$this->refused(['apiKey' => $key], SubsonicException::WRONG);
	}

	public function testADeletedKeyIsNoKeyAndOnlyItsOwnerDeletesIt(): void {
		$key = $this->keys->create('hassan', 'Phone');
		$this->keys->delete('bob', 1);
		$this->assertSame('hassan', $this->keys->user(['apiKey' => $key])->getUID());
		$this->keys->delete('hassan', 1);
		$this->refused(['apiKey' => $key], SubsonicException::BAD_KEY);
	}

	public function testANameIsNeeded(): void {
		$this->expectException(MihrabException::class);
		$this->keys->create('hassan', '  ');
	}
}
