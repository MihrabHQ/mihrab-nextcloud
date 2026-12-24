<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Updates;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class UpdatesTest extends TestCase {
	private string $dir;
	private array $newest = ['mihrab-nextcloud' => '0.3.0', 'mihrab-cli' => '0.2.0'];
	private array $config = [];
	/** What the release's archive holds, by path. */
	private array $archive;
	private ?string $sum = null;
	private ?\Exception $refuses = null;
	private int $upgraded = 0;
	private int $downloads = 0;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mihrab-test-' . bin2hex(random_bytes(6));
		mkdir("$this->dir/apps/mihrab/appinfo", 0755, true);
		file_put_contents("$this->dir/apps/mihrab/appinfo/info.xml", $this->info('0.2.0'));
		file_put_contents("$this->dir/apps/mihrab/gone.php", 'only in the old one');
		$this->archive = ['mihrab/appinfo/info.xml' => $this->info('0.3.0'), 'mihrab/lib/New.php' => 'new'];
	}

	protected function tearDown(): void {
		exec('chmod -R u+w ' . escapeshellarg($this->dir) . '; rm -rf ' . escapeshellarg($this->dir));
	}

	private function info(string $version, string $id = 'mihrab'): string {
		return "<?xml version=\"1.0\"?><info><id>$id</id><version>$version</version></info>";
	}

	private function version(): string {
		return (string)simplexml_load_string((string)file_get_contents("$this->dir/apps/mihrab/appinfo/info.xml"))->version;
	}

	private function updates(): Updates {
		$app = $this->createMock(IAppConfig::class);
		$app->method('getValueArray')->willReturnCallback(fn ($a, string $key) => $this->config[$key] ?? []);
		$app->method('setValueArray')->willReturnCallback(function ($a, string $key, array $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturn("$this->dir/apps/mihrab");
		$apps->method('getAppVersion')->willReturnCallback(fn () => $this->version());
		$apps->method('upgradeApp')->willReturnCallback(function (): bool {
			$this->assertSame('0.3.0', $this->version(), 'the new one is there when Nextcloud takes it');
			$this->upgraded++;
			return $this->refuses === null ? true : throw $this->refuses;
		});
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options): IResponse {
			$response = $this->createMock(IResponse::class);
			if (preg_match('#^https://github\.com/MihrabHQ/([\w-]+)/releases/latest$#', $url, $m) === 1) {
				$this->assertFalse($options['allow_redirects']);
				$response->method('getHeader')->willReturn("https://github.com/MihrabHQ/$m[1]/releases/tag/v{$this->newest[$m[1]]}");
				return $response;
			}
			$base = 'https://github.com/MihrabHQ/mihrab-nextcloud/releases/download/v0.3.0/';
			$this->assertStringStartsWith($base, $url);
			$this->downloads++;
			$tar = "$this->dir/made.tar";
			if (!is_file("$tar.gz")) {
				$made = new \PharData($tar);
				foreach ($this->archive as $name => $body) {
					$made->addFromString($name, $body);
				}
				$made->compress(\Phar::GZ);
			}
			if (isset($options['sink'])) {
				copy("$tar.gz", $options['sink']);
			} else {
				$response->method('getBody')->willReturn(($this->sum ?? hash_file('sha256', "$tar.gz")) . "  mihrab.tar.gz\n");
			}
			return $response;
		});
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key) => $key === 'datadirectory' ? $this->dir : 'test');
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $s, $p = []) => vsprintf($s, (array)$p));
		return new Updates($app, $apps, $http, $time, new Disk($config), $l);
	}

	private function assertAsItWas(): void {
		$this->assertSame('0.2.0', $this->version());
		$this->assertFileExists("$this->dir/apps/mihrab/gone.php");
		$this->assertSame(['.', '..', 'mihrab'], scandir("$this->dir/apps"), 'nothing is left beside it');
	}

	public function testTellsOfWhatIsNewerAndOnlyOnceItWasAsked(): void {
		$updates = $this->updates();
		$this->assertSame([null, null, 0], [$updates->app(), $updates->newerThan('mihrab', '0.1.0'), $updates->lookedAt()]);
		$updates->look();
		$this->assertSame(['0.3.0', '0.2.0', null, null], [$updates->app(), $updates->newerThan('mihrab', '0.1.0'), $updates->newerThan('mihrab', '0.2.0'), $updates->newerThan('mihrab', '0.10.0')]);
		$this->assertSame(1_800_000_000, $updates->lookedAt());
		$this->assertSame(0, $this->downloads);
	}

	public function testTheNewAppIsPutInThePlaceOfTheOldWhole(): void {
		$updates = $this->updates();
		$updates->look();
		$this->assertSame('0.3.0', $updates->updateApp());
		$this->assertSame(['0.3.0', 1, null], [$this->version(), $this->upgraded, $updates->app()]);
		$this->assertFileExists("$this->dir/apps/mihrab/lib/New.php");
		$this->assertFileDoesNotExist("$this->dir/apps/mihrab/gone.php", 'and nothing of the old one stays');
		$this->assertSame(['.', '..', 'mihrab'], scandir("$this->dir/apps"));
	}

	public function testWhenNextcloudDoesNotTakeItTheOldOneIsBack(): void {
		$this->refuses = new \Exception('it needs Nextcloud 40');
		try {
			$this->updates()->updateApp();
			$this->fail();
		} catch (MihrabException $e) {
			$this->assertStringContainsString('it needs Nextcloud 40', $e->getMessage());
		}
		$this->assertAsItWas();
	}

	/** @dataProvider wrong */
	public function testWhatIsNotTheReleaseIsNotTaken(array $archive, ?string $sum): void {
		$this->archive = $archive;
		$this->sum = $sum;
		try {
			$this->updates()->updateApp();
			$this->fail();
		} catch (MihrabException) {
			$this->assertSame(0, $this->upgraded);
		}
		$this->assertAsItWas();
	}

	public static function wrong(): array {
		$info = fn (string $id, string $version): string => "<?xml version=\"1.0\"?><info><id>$id</id><version>$version</version></info>";
		return [
			'another checksum' => [['mihrab/appinfo/info.xml' => $info('mihrab', '0.3.0')], str_repeat('0', 64)],
			'another app' => [['mihrab/appinfo/info.xml' => $info('files', '0.3.0')], null],
			'another version' => [['mihrab/appinfo/info.xml' => $info('mihrab', '0.1.0')], null],
			'no app' => [['readme.txt' => 'hello'], null],
		];
	}

	public function testAnOlderOrTheSameIsNoUpdate(): void {
		foreach (['0.2.0', '0.1.9'] as $this->newest['mihrab-nextcloud']) {
			$this->assertSame('0.2.0', $this->updates()->updateApp());
		}
		$this->assertSame(0, $this->downloads);
		$this->assertAsItWas();
	}

	public function testAnAppFromTheStoreOrACheckoutIsLeftAlone(): void {
		file_put_contents("$this->dir/apps/mihrab/appinfo/signature.json", '{}');
		$updates = $this->updates();
		$updates->look();
		$this->assertNull($updates->app(), 'Nextcloud tells of it itself');
		$this->assertStringContainsString('under Apps', (string)$updates->obstacle());
		unlink("$this->dir/apps/mihrab/appinfo/signature.json");
		$this->assertNull($updates->obstacle());
		mkdir("$this->dir/apps/mihrab/.git");
		$this->assertStringContainsString('checkout', (string)$updates->obstacle());
		$this->expectException(MihrabException::class);
		$updates->updateApp();
	}

	public function testTwoAtOnceIsOne(): void {
		mkdir("$this->dir/appdata_test/mihrab-update", 0750, true);
		$other = fopen("$this->dir/appdata_test/mihrab-update/lock", 'cb');
		flock($other, LOCK_EX);
		$this->expectExceptionMessage('already');
		$this->updates()->updateApp();
	}
}
