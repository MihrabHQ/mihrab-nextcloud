<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Http\SubsonicResponse;
use OCA\Mihrab\Service\Audio;
use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Source;
use OCA\Mihrab\Service\Subsonic;
use OCA\Mihrab\Service\SubsonicException;
use OCA\Mihrab\Service\Surah;
use OCA\Mihrab\Service\Tag;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class RecitationTest extends TestCase {
	private string $dir;
	private array $chosen = ['balilah', 'husary-warsh', 'husary-qalun'];
	private string $language = 'en';
	private ?\Exception $down = null;
	private int $asked = 0;
	private int $space = 5;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mihrab-test-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->dir));
	}

	private function disk(): Disk {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key) => $key === 'datadirectory' ? $this->dir : 'test');
		return new Disk($config);
	}

	private function catalogue(): array {
		$one = fn (string $id, string $who, string $name, string $arabic, string $reading, string $readingArabic): array => [
			'id' => $id, 'reciter' => ['id' => $who, 'name' => $name, 'arabicName' => $arabic],
			'riwayah' => ['name' => $reading, 'fullName' => $reading, 'arabicName' => $readingArabic],
			'url' => "https://source.test/$id/{surah}.mp3",
			'seconds' => array_fill(0, 114, 100.0), 'bytes' => array_fill(0, 114, 1_610_000), 'starts' => array_fill(0, 114, 10_000),
			'notices' => array_fill(0, 114, 'حقوق التسجيل محفوظة'),
		];
		return [
			'surahs' => array_map(fn (int $n): array => ['number' => $n, 'name' => $n === 18 ? 'Al-Kahf' : "Surah $n", 'arabicName' => $n === 18 ? 'الكهف' : "سورة $n", 'ayahs' => 1], range(1, 114)),
			'recitations' => [
				$one('balilah', 'bandar-balilah', 'Bandar Balilah', 'بندر بليلة', 'Hafs an Asim', 'حفص عن عاصم'),
				$one('husary-qalun', 'al-husary', 'Al-Husary', 'الحصري', 'Qalun an Nafi', 'قالون عن نافع'),
				$one('husary-warsh', 'al-husary', 'Al-Husary', 'الحصري', 'Warsh an Nafi', 'ورش عن نافع'),
				$one('zahrani', 'az-zahrani', 'Az-Zahrani', 'الزهراني', 'Hafs an Asim', 'حفص عن عاصم'),
			],
		];
	}

	private function library(): Library {
		$source = $this->createMock(Source::class);
		$source->method('quran')->willReturnCallback(function (): array {
			$this->asked++;
			return $this->down === null ? $this->catalogue() : throw $this->down;
		});
		$times = $this->createMock(Times::class);
		$times->method('source')->willReturn($source);
		$config = $this->createMock(IUserConfig::class);
		$config->method('getValueArray')->willReturnCallback(fn () => $this->chosen);
		$languages = $this->createMock(IFactory::class);
		$languages->method('getUserLanguage')->willReturnCallback(fn () => $this->language);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => time());
		return new Library($times, $this->disk(), $config, $languages, $time, $this->createMock(IL10N::class));
	}

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hassan');
		return $user;
	}

	private function ask(string $question, array $sent = []): array {
		return (new Subsonic($this->library()))->answer($question, $sent, $this->user());
	}

	public function testAPlayerSeesWhatIsChosenAndNothingElse(): void {
		$artists = array_merge(...array_column($this->ask('getArtists')['artists']['index'], 'artist'));
		$this->assertSame([['Bandar Balilah', 1], ['Al-Husary', 2]], array_map(fn (array $a): array => [$a['name'], $a['albumCount']], $artists));
		$this->assertSame(['balilah-018', 'husary-qalun-018', 'husary-warsh-018'], array_column($this->ask('search3', ['query' => 'kahf'])['searchResult3']['song'], 'id'));
		$this->expectExceptionCode(SubsonicException::NOT_FOUND);
		$this->ask('getAlbum', ['id' => 'album-zahrani']);
	}

	public function testNamesAreInTheListenersLanguage(): void {
		$this->language = 'ar';
		$song = $this->ask('getSong', ['id' => 'husary-warsh-018'])['song'];
		$this->assertSame(['الكهف', 'الحصري', 'القرآن الكريم (ورش عن نافع)', 18, 100, 128], [$song['title'], $song['artist'], $song['album'], $song['track'], $song['duration'], $song['bitRate']]);
	}

	/** @dataProvider searches */
	public function testASurahIsFoundInEitherLanguage(string $query, array $songs, int $artists): void {
		foreach (['en', 'ar'] as $this->language) {
			$found = $this->ask('search3', ['query' => $query])['searchResult3'];
			$this->assertSame($songs, array_column($found['song'], 'id'), "$query ($this->language)");
			$this->assertCount($artists, $found['artist'], "$query ($this->language)");
		}
	}

	public static function searches(): array {
		$kahf = ['balilah-018', 'husary-qalun-018', 'husary-warsh-018'];
		return [
			['al kahf', $kahf, 0], ['Kahf*', $kahf, 0], ['الْكَهْف', $kahf, 0], ['18', $kahf, 0], ['018', $kahf, 0],
			['husary', [], 1], ['حصري', [], 1], ['husary kahf', ['husary-qalun-018', 'husary-warsh-018'], 0],
			['بليله الكهف', ['balilah-018'], 0], ['kahf warsh', ['husary-warsh-018'], 0], ['zahrani', [], 0], ['nothing', [], 0],
		];
	}

	/** @dataProvider changes */
	public function testNothingIsChangedFromAPlayer(string $question): void {
		$this->expectExceptionCode(SubsonicException::NOT_ALLOWED);
		$this->ask($question, ['id' => 'balilah-001']);
	}

	public static function changes(): array {
		return array_map(fn (string $q): array => [$q], ['createPlaylist', 'updatePlaylist', 'deletePlaylist', 'star', 'unstar', 'setRating', 'createShare', 'createUser', 'changePassword', 'savePlayQueue', 'createBookmark', 'startScan', 'STAR']);
	}

	public function testOneWhoHasChosenNothingHasNothing(): void {
		$this->chosen = [];
		$this->assertSame([], $this->ask('getArtists')['artists']['index']);
		$this->assertSame([], $this->ask('getRandomSongs')['randomSongs']['song']);
	}

	public function testTheListOutlivesTheProgramItCameFrom(): void {
		$this->assertCount(4, $this->library()->all('en'));
		$this->assertCount(4, $this->library()->all('en'));
		$this->assertSame(1, $this->asked, 'kept for a day');
		touch($this->disk()->dir('mihrab-quran') . '/catalogue.json', time() - 90000);
		$this->down = new MihrabException('gone', MihrabException::NOT_CONNECTED);
		$this->assertCount(4, $this->library()->all('en'));
	}

	private function surah(string $id = 'balilah-018', string $language = 'en'): Surah {
		return Library::surah($this->library()->all($language), $id);
	}

	public function testATagSaysWhatTheServerSays(): void {
		foreach (['en', 'ar'] as $language) {
			$surah = $this->surah('husary-warsh-018', $language);
			$tag = Tag::for($surah);
			$this->assertSame(strlen($tag), Tag::length($surah));
			$this->assertSame("ID3\x03\0\0", substr($tag, 0, 6));
			$n = array_map('ord', str_split(substr($tag, 6, 4)));
			$this->assertSame(strlen($tag) - 10, $n[0] << 21 | $n[1] << 14 | $n[2] << 7 | $n[3]);
			$frames = [];
			for ($p = 10; $p < strlen($tag); $p += 10 + $size) {
				$size = unpack('N', substr($tag, $p + 4, 4))[1];
				$body = substr($tag, $p + 10, $size);
				$frames[substr($tag, $p, 4)] = str_starts_with($body, "\x01\xff\xfe") ? mb_convert_encoding(substr($body, 3), 'UTF-8', 'UTF-16LE') : ltrim($body, "\0");
			}
			$this->assertSame($surah->name, $frames['TIT2']);
			$this->assertSame($surah->recitation->album, $frames['TALB']);
			$this->assertSame('18/114', $frames['TRCK']);
			$this->assertSame('حقوق التسجيل محفوظة', $frames['TCOP'], 'the source’s notice is kept');
			$this->assertStringEndsWith((string)file_get_contents($surah->recitation->cover()), $frames['APIC']);
		}
	}

	private function audio(): Audio {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(fn () => $this->space);
		return new Audio($this->disk(), $config, $this->createMock(IClientService::class), $this->createMock(ICacheFactory::class));
	}

	private function keep(string $id, int $bytes, int $age): string {
		[$album, $number] = [substr($id, 0, -4), substr($id, -3)];
		$file = $this->disk()->dir("mihrab-quran/$album", true) . "/$number.mp3";
		$f = fopen($file, 'wb');
		ftruncate($f, $bytes);
		fclose($f);
		touch($file, time() - $age);
		return $file;
	}

	public function testWhatWasPlayedLongestAgoGoesFirst(): void {
		$old = $this->keep('balilah-001', 900_000_000, 500);
		$new = $this->keep('balilah-002', 900_000_000, 100);
		$this->space = 2;
		$this->assertNotNull($this->audio()->begin($this->surah()));
		$this->assertFileExists($old, 'there is room');
		$this->keep('balilah-003', 300_000_000, 50);
		$this->audio()->begin($this->surah());
		$this->assertFileDoesNotExist($old);
		$this->assertFileExists($new);
		$this->space = 0;
		$this->assertNull($this->audio()->begin($this->surah()));
	}

	public function testOnlyAWholeFileIsKept(): void {
		$audio = $this->audio();
		$surah = $this->surah();
		foreach ([1_610_000 => true, 1_600_000 => false] as $bytes => $whole) {
			$part = $audio->begin($surah);
			file_put_contents($part, str_repeat('x', $bytes));
			$audio->finish($surah, $part);
			$this->assertFileDoesNotExist($part);
			$this->assertSame($whole, $audio->kept($surah) !== null);
			exec('rm -rf ' . escapeshellarg($this->disk()->dir('mihrab-quran/balilah')));
		}
		$this->keep('balilah-018', 999, 0);
		$this->assertNull($audio->kept($surah), 'of a file the source has since replaced');
	}

	public function testAnswersInXmlAndJson(): void {
		$answer = ['genres' => ['genre' => [['songCount' => 114, 'value' => 'A & B']]], 'starred' => [], 'x' => ['list' => [], 'ok' => true]];
		$json = json_decode((new SubsonicResponse($answer, ['f' => 'json'], '1'))->render());
		$this->assertSame('ok', $json->{'subsonic-response'}->status);
		$this->assertEquals(new \stdClass(), $json->{'subsonic-response'}->starred);
		$this->assertSame([], $json->{'subsonic-response'}->x->list);
		$xml = (new SubsonicResponse($answer, [], '1'))->render();
		$this->assertStringContainsString('<genres><genre songCount="114">A &amp; B</genre></genres><starred/><x ok="true"/>', $xml);
		$this->assertNotFalse(simplexml_load_string($xml));
	}
}
