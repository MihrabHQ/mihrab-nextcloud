<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\Downloads;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\Recitation;
use OCA\Mihrab\Service\Shelf;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class DownloadsTest extends TestCase {
	private string $dir;
	/** @var array<string, string> what the source has, by address */
	private array $source = [];
	/** @var array<string, list<int>> the surahs of each recitation */
	private array $recitations = ['one' => [1, 2, 3], 'two' => [1]];
	private array $wanted = ['one'];
	/** @var ?\Closure(): void done as somebody asks who wants what */
	private ?\Closure $meanwhile = null;
	/** @var list<string> what was asked for */
	private array $asked = [];
	private int $dropAfter = PHP_INT_MAX;
	private bool $down = false;
	private array $config = [];
	private int $now = 1_800_000_000;
	private int $claimed = 0;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mihrab-test-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
		foreach (['one', 'two'] as $id) {
			foreach ([1, 2, 3] as $n) {
				$this->source["https://source.test/$id/00$n.mp3"] = "ID3\x03\0\0\0\0\0\x05hello" . $this->sound(400, $n);
			}
		}
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->dir));
	}

	/** Frames of 128 kbit/s at 44100 Hz: 417 bytes and 26 ms each. */
	private function sound(int $frames, int $mark, string $head = "\xff\xfb\x90\x00"): string {
		return str_repeat($head . str_repeat("\0", 32) . str_repeat(chr($mark), 381), $frames);
	}

	private function zip(array $files): string {
		$zip = new \ZipArchive();
		$zip->open("$this->dir/make.zip", \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
		foreach ($files as $name => $body) {
			$zip->addFromString($name, $body);
		}
		$zip->close();
		return (string)file_get_contents("$this->dir/make.zip");
	}

	private function shelf(): Shelf {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key) => $key === 'datadirectory' ? $this->dir : 'test');
		return new Shelf(new Disk($config));
	}

	private function downloads(bool $joined = false): Downloads {
		$library = $this->createMock(Library::class);
		$library->method('all')->willReturnCallback(fn () => array_combine(array_keys($this->recitations), array_map(fn (string $id): Recitation => new Recitation(
			$id, $id, $id, 'Hafs', 'Quran', 'source.test', "https://source.test/$id/{surah}." . ($joined ? 'zip' : 'mp3'), $joined, $this->recitations[$id],
			array_fill(0, 114, 'x'), array_fill(0, 114, $this->claimed ?: 166_815), $joined ? null : array_fill(0, 114, 10.45), array_fill(0, 114, ''),
		), array_keys($this->recitations))));
		$library->method('wanted')->willReturnCallback(function (): array {
			$wanted = array_fill_keys($this->wanted, true);
			$this->meanwhile !== null && ($this->meanwhile)();
			return $wanted;
		});
		$library->method('ayahs')->willReturn(3);
		$app = $this->createMock(IAppConfig::class);
		$app->method('getValueInt')->willReturnCallback(fn ($a, string $key, int $default) => $this->config[$key] ?? $default);
		$app->method('getValueArray')->willReturnCallback(fn ($a, string $key, array $default) => $this->config[$key] ?? $default);
		$app->method('setValueArray')->willReturnCallback(function ($a, string $key, array $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $url, array $options): IResponse {
			$body = $this->down ? null : ($this->source[$url] ?? null);
			$this->assertSame(1, preg_match('/^bytes=(\d+)-(\d*)$/', $options['headers']['Range'], $m));
			$this->asked[] = basename(dirname($url)) . '/' . basename($url) . ' ' . $m[1];
			if ($body === null) {
				$options['on_headers'](new Response(503));
				$this->fail('It took an error for sound');
			}
			$to = $m[2] === '' ? strlen($body) - 1 : (int)$m[2];
			$options['on_headers'](new Response(206, ['Content-Range' => "bytes $m[1]-$to/" . strlen($body)]));
			$part = substr($body, (int)$m[1], $to - (int)$m[1] + 1);
			if (isset($options['sink'])) {
				fwrite($options['sink'], substr($part, 0, $this->dropAfter));
				if (strlen($part) > $this->dropAfter) {
					throw new \Exception('it let go');
				}
			}
			return $this->createMock(IResponse::class);
		});
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $text, array $with = []) => vsprintf($text, $with));
		return new Downloads($library, $this->shelf(), $app, $http, $time, $l);
	}

	public function testWhatIsChosenIsBroughtHereWholeAndNothingElse(): void {
		$this->assertFalse($this->downloads()->work(30));
		$this->assertSame(['one'], $this->shelf()->ids());
		foreach ([1, 2, 3] as $n) {
			// The sound alone, without the source's tag, and as long as it is.
			$this->assertSame($this->sound(400, $n), file_get_contents($this->shelf()->path('one', $n)));
			$this->assertSame([10.45, 166_800], $this->shelf()->files('one')[$n]);
		}
		$this->assertSame(['index.json', '001.mp3', '002.mp3', '003.mp3'], array_values(array_map('basename', array_merge(glob($this->shelf()->dir('one') . '/*.json'), glob($this->shelf()->dir('one') . '/0*')))));
		$this->asked = [];
		$this->downloads()->work(30);
		$this->assertSame([], $this->asked, 'and not again');
		$this->assertSame(['ready' => true, 'wanted' => true, 'done' => 3, 'of' => 3, 'note' => ''], $this->downloads()->state()['one']);
	}

	public function testItGoesOnWhereTheSourceLetGo(): void {
		$this->recitations['one'] = [1];
		$this->dropAfter = 60_000;
		$this->assertFalse($this->downloads()->work(30));
		$this->assertSame(['one/001.mp3 0', 'one/001.mp3 0', 'one/001.mp3 60000', 'one/001.mp3 120000'], $this->asked);
		$this->assertSame($this->sound(400, 1), file_get_contents($this->shelf()->path('one', 1)));
	}

	public function testATurnEndsInTheMiddleOfAFileAndTheNextGoesOn(): void {
		$this->recitations['one'] = [1];
		mkdir($this->shelf()->dir('one'), 0750, true);
		$size = strlen($this->source['https://source.test/one/001.mp3']);
		file_put_contents($this->shelf()->dir('one') . "/001.$size.part", substr($this->source['https://source.test/one/001.mp3'], 0, 50_000));
		$this->assertTrue($this->downloads()->work(0), 'no time at all');
		$this->assertFalse($this->downloads()->work(30));
		$this->assertContains('one/001.mp3 50000', $this->asked);
		$this->assertSame($this->sound(400, 1), file_get_contents($this->shelf()->path('one', 1)));
	}

	public function testAFileReplacedMeanwhileIsBegunAgain(): void {
		$this->recitations['one'] = [1];
		mkdir($this->shelf()->dir('one'), 0750, true);
		file_put_contents($this->shelf()->dir('one') . '/001.170000.part', str_repeat('y', 50_000));
		$this->downloads()->work(30);
		$this->assertSame($this->sound(400, 1), file_get_contents($this->shelf()->path('one', 1)));
	}

	public function testASourceThatIsDownIsTriedAgainLater(): void {
		$this->down = true;
		$this->assertFalse($this->downloads()->work(30));
		$this->assertStringContainsString('does not answer', $this->downloads()->state()['one']['note']);
		$this->down = false;
		$this->asked = [];
		$this->downloads()->work(30);
		$this->assertSame([], $this->asked, 'not at once');
		$this->now += 61;
		$this->downloads()->work(30);
		$this->assertTrue($this->downloads()->state()['one']['ready']);
	}

	public function testOneThatFailsDoesNotHoldUpAnother(): void {
		$this->wanted = ['one', 'two'];
		unset($this->source['https://source.test/one/002.mp3']);
		$this->downloads()->work(30);
		$this->assertFalse($this->downloads()->state()['one']['ready']);
		$this->assertTrue($this->downloads()->state()['two']['ready']);
	}

	public function testACutOrAnotherRecordingIsNotTaken(): void {
		$this->source['https://source.test/one/001.mp3'] = $this->sound(200, 1);
		$this->source['https://source.test/one/002.mp3'] = '<html>' . str_repeat('sorry ', 5000);
		$this->recitations = ['one' => [1], 'two' => [2]];
		$this->source['https://source.test/two/002.mp3'] = $this->source['https://source.test/one/002.mp3'];
		$this->wanted = ['one', 'two'];
		$this->downloads()->work(30);
		$this->assertStringContainsString('is not the recording it was', $this->downloads()->state()['one']['note']);
		$this->assertStringContainsString('cannot be read', $this->downloads()->state()['two']['note']);
		$this->assertSame([], glob($this->shelf()->dir() . '/*/0*'));
	}

	public function testAyahsAreJoinedInOrder(): void {
		$this->recitations = ['one' => [2]];
		$note = "\xff\xfb\x90\x00" . str_repeat("\0", 32) . 'Info' . str_repeat("\0", 377);
		$leans = "\xff\xfb\x90\x00\x20" . str_repeat("\0", 31) . str_repeat('z', 381);
		$this->source['https://source.test/one/002.zip'] = $this->zip([
			'002003.mp3' => $this->sound(40, 3), '002001.mp3' => "ID3\x03\0\0\0\0\0\x05hello" . $note . $this->sound(20, 1), 'license.html' => 'x',
			'002002.mp3' => $leans . $this->sound(30, 2) . 'TAG' . str_repeat('t', 125), '002000.mp3' => $this->sound(10, 9), '003001.mp3' => $this->sound(1, 7),
		]);
		$this->downloads(true)->work(30);
		$this->assertSame($this->sound(10, 9) . $this->sound(20, 1) . $this->sound(30, 2) . $this->sound(40, 3), file_get_contents($this->shelf()->path('one', 2)));
	}

	public function testASurahWithoutAnAyahIsNoSurah(): void {
		$this->recitations = ['one' => [1], 'two' => [1]];
		$this->wanted = ['one', 'two'];
		$this->source['https://source.test/one/001.zip'] = $this->zip(['001001.mp3' => $this->sound(9, 1), '001003.mp3' => $this->sound(9, 3)]);
		// A player leaves out what is of another kind than how the file began: that would be an ayah too.
		$this->source['https://source.test/two/001.zip'] = $this->zip(['001001.mp3' => $this->sound(9, 1), '001002.mp3' => str_repeat("\xff\xfb\x94\x00" . str_repeat("\0", 380), 9), '001003.mp3' => $this->sound(9, 3)]);
		$this->downloads(true)->work(30);
		$this->assertStringContainsString('Ayah 2 of surah 1 is not in', $this->downloads(true)->state()['one']['note']);
		$this->assertStringContainsString('cannot be read', $this->downloads(true)->state()['two']['note']);
	}

	public function testWhatNobodyHasChosenGivesWayAndWhatSomebodyHasDoesNot(): void {
		$this->recitations = ['one' => [1], 'two' => [1], 'three' => [1]];
		$this->wanted = ['one', 'two'];
		$this->downloads()->work(30);
		$this->source['https://source.test/three/001.mp3'] = $this->sound(400, 5);
		$this->config['recordings_gb'] = 1;
		$this->claimed = 999_900_000; // a gigabyte, with nothing beside it
		$this->wanted = ['one', 'three'];
		$this->downloads()->work(30);
		$this->assertStringContainsString('not enough space', $this->downloads()->state()['three']['note']);
		$this->assertContains('two', $this->shelf()->ids(), 'nothing is deleted in vain');
		$this->claimed = 999_700_000;
		$this->downloads()->work(30);
		$this->assertTrue($this->downloads()->state()['three']['ready']);
		$this->assertSame(['one', 'three'], array_values(array_intersect(['one', 'two', 'three'], $this->shelf()->ids())));
	}

	public function testWhatIsChosenWhileOthersAreDeletedIsNot(): void {
		$this->recitations = ['one' => [1], 'two' => [1]];
		$this->wanted = ['one', 'two'];
		$this->downloads()->work(30);
		$this->wanted = [];
		$this->meanwhile = function (): void { $this->wanted = ['two']; };
		$this->downloads()->clear();
		$this->assertSame(['two'], array_values(array_intersect(['one', 'two'], $this->shelf()->ids())));
	}

	public function testNoSpaceAtAllIsNoDownloads(): void {
		$this->config['recordings_gb'] = 0;
		$this->downloads()->work(30);
		$this->assertSame([], $this->asked);
	}

	public function testOneTurnAtATime(): void {
		$lock = fopen($this->shelf()->dir('', true) . '/lock', 'cb');
		flock($lock, LOCK_EX);
		$this->assertTrue($this->downloads()->work(30));
		$this->assertSame([], $this->asked);
	}

	public function testClearing(): void {
		$this->wanted = ['one', 'two'];
		$this->downloads()->work(30);
		$this->wanted = ['one'];
		$this->assertSame($this->downloads()->clearable(), $this->downloads()->clear());
		$this->assertSame(['one'], $this->shelf()->ids());
	}
}
