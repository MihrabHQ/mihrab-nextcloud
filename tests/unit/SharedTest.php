<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\Shelf;
use OCA\Mihrab\Service\Source;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/** One recitation for several people, with Nextcloud's own accounts and settings. */
class SharedTest extends TestCase {
	private string $dir;
	/** @var array<string, IUser> */
	private array $people = [];
	/** Every whole file that was fetched, and nothing of who for. */
	private array $fetched = [];
	private int $gigabytes = 20;
	private int $size = 166_800;
	private Library $library;
	private Shelf $shelf;
	private Downloads $downloads;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mihrab-test-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
		foreach (['amina', 'bilal'] as $name) {
			$this->people[$name] = Server::get(IUserManager::class)->createUser("mihrab-test-$name", bin2hex(random_bytes(20)));
		}
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key) => $key === 'datadirectory' ? $this->dir : 'test');
		$source = $this->createMock(Source::class);
		$source->method('quran')->willReturnCallback(fn (): array => $this->catalogue());
		$times = $this->createMock(Times::class);
		$times->method('source')->willReturn($source);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => time());
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $text, array $with = []) => vsprintf($text, $with));
		$languages = $this->createMock(IFactory::class);
		$languages->method('getUserLanguage')->willReturn('en');
		$app = $this->createMock(IAppConfig::class);
		$app->method('getValueInt')->willReturnCallback(fn () => $this->gigabytes);
		$app->method('getValueArray')->willReturn([]);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options): IResponse {
			$body = str_repeat("\xff\xfb\x90\x00" . str_repeat("\0", 413), 400);
			preg_match('/^bytes=(\d+)-(\d*)$/', $options['headers']['Range'], $m);
			$to = $m[2] === '' ? strlen($body) - 1 : (int)$m[2];
			$options['on_headers'](new Response(206, ['Content-Range' => "bytes $m[1]-$to/" . strlen($body)]));
			if (isset($options['sink'])) {
				fwrite($options['sink'], substr($body, (int)$m[1]));
				$this->fetched[] = basename(dirname($url));
			}
			return $this->createMock(IResponse::class);
		});
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		$disk = new Disk($config);
		$this->shelf = new Shelf($disk);
		$this->library = new Library($times, $disk, Server::get(IUserConfig::class), $languages, $time, $l, $this->shelf);
		$this->downloads = new Downloads($this->library, $this->shelf, $app, $http, $time, $l);
	}

	protected function tearDown(): void {
		foreach ($this->people as $user) {
			Server::get(IUserManager::class)->get($user->getUID())?->delete();
		}
		exec('rm -rf ' . escapeshellarg($this->dir));
	}

	private function catalogue(): array {
		return [
			'surahs' => array_map(fn (int $n): array => ['number' => $n, 'name' => "Surah $n", 'arabicName' => "سورة $n", 'ayahs' => 1], range(1, 114)),
			'recitations' => array_map(fn (string $id): array => [
				'id' => $id, 'reciter' => ['id' => $id, 'name' => $id, 'arabicName' => $id],
				'riwayah' => ['name' => 'Hafs', 'fullName' => 'Hafs an Asim', 'arabicName' => 'حفص عن عاصم'],
				'style' => null, 'source' => ['name' => 'source.test', 'url' => 'https://source.test'], 'files' => 'surah',
				'missing' => range(2, 114), 'url' => "https://source.test/$id/{surah}.mp3",
				'seconds' => array_fill(0, 114, 10.45), 'bytes' => array_fill(0, 114, $this->size), 'notices' => array_fill(0, 114, ''),
			], ['test-husary', 'test-minshawi', 'test-ayyub']),
		];
	}

	private function choose(string $who, string ...$ids): void {
		$this->library->choose("mihrab-test-$who", $ids);
	}

	private function has(string $who): array {
		return array_keys($this->library->of($this->people[$who]));
	}

	public function testOneCopyIsForEverybodyAndGoesWithTheLast(): void {
		$this->choose('amina', 'test-husary');
		$this->downloads->work(30);
		$this->assertSame(['test-husary'], $this->fetched);
		$this->assertSame([['test-husary'], []], [$this->has('amina'), $this->has('bilal')]);

		// The second person has it the moment they choose it, and nothing is fetched.
		$this->choose('bilal', 'test-husary');
		$this->assertSame(['test-husary'], $this->has('bilal'));
		$this->downloads->work(30);
		$this->assertSame(['test-husary'], $this->fetched);
		$this->assertCount(1, glob($this->shelf->dir() . '/*/*.mp3'));

		// The first takes it away: it stays, also when everything unused is deleted.
		$this->choose('amina');
		$this->downloads->clear();
		$this->assertSame([[], ['test-husary']], [$this->has('amina'), $this->has('bilal')]);
		$this->assertFileExists($this->shelf->path('test-husary', 1));

		// And then the other: now it is nobody's.
		$this->choose('bilal');
		$this->assertGreaterThan(0, $this->downloads->clear());
		$this->assertSame([], $this->shelf->ids());
	}

	public function testItOutlivesTheAccountOfWhoeverChoseItFirst(): void {
		$this->choose('amina', 'test-husary', 'test-minshawi');
		$this->choose('bilal', 'test-husary');
		$this->downloads->work(30);
		$this->people['amina']->delete();
		$this->downloads->clear();
		$this->assertSame(['test-husary'], $this->shelf->ids(), 'only what was hers alone is gone');
		$this->assertSame(['test-husary'], $this->has('bilal'));
	}

	public function testRoomIsMadeOfWhatIsNobodysAndNotOfAnothers(): void {
		$this->size = 999_600_000; // of a gigabyte: nearly all of it for one, by what the source says
		$this->gigabytes = 1;
		foreach (['test-husary', 'test-minshawi'] as $id) {
			mkdir($this->shelf->dir($id), 0750, true);
			file_put_contents($this->shelf->path($id, 1), str_repeat('x', 300_000));
			file_put_contents($this->shelf->dir($id) . '/index.json', '{"1":[10.45,300000]}');
		}
		$this->choose('amina', 'test-ayyub');
		$this->choose('bilal', 'test-husary');
		$this->downloads->work(30);
		$this->assertSame(['test-ayyub'], $this->fetched);
		$this->assertSame([['test-ayyub'], ['test-husary']], [$this->has('amina'), $this->has('bilal')]);
		$this->assertNotContains('test-minshawi', $this->shelf->ids());
	}
}
