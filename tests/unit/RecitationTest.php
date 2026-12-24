<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Http\SubsonicResponse;
use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\Library;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Shelf;
use OCA\Mihrab\Service\Source;
use OCA\Mihrab\Service\Subsonic;
use OCA\Mihrab\Service\SubsonicException;
use OCA\Mihrab\Service\Surah;
use OCA\Mihrab\Service\Tag;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class RecitationTest extends TestCase {
	private string $dir;
	private array $chosen = ['balilah', 'husary-warsh', 'husary-qalun'];
	private string $language = 'en';
	private bool $playlists = false;
	private ?\Exception $down = null;
	private int $asked = 0;
	/** On the server, all of it. */
	private array $here = ['balilah', 'husary-warsh', 'husary-qalun', 'zahrani'];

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
			'style' => null, 'source' => ['name' => 'source.test', 'url' => 'https://source.test'], 'files' => 'surah', 'missing' => [],
			'url' => "https://source.test/$id/{surah}.mp3",
			'seconds' => array_fill(0, 114, 101.0), 'bytes' => array_fill(0, 114, 1_610_000),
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

	private function shelf(): Shelf {
		$shelf = new Shelf($this->disk());
		foreach ($this->here as $id) {
			$dir = $shelf->dir($id, true);
			if (!is_file("$dir/index.json")) {
				file_put_contents("$dir/index.json", json_encode(array_fill_keys(range(1, 114), [100.0, 1_600_000])));
			}
		}
		return $shelf;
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
		$config->method('getValueBool')->willReturnCallback(fn (string $user, string $app, string $key, bool $otherwise): bool => $key === 'playlists' ? $this->playlists : $otherwise);
		$languages = $this->createMock(IFactory::class);
		$languages->method('getUserLanguage')->willReturnCallback(fn () => $this->language);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => time());
		return new Library($times, $this->disk(), $config, $languages, $time, $this->createMock(IL10N::class), $this->shelf());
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

	public function testRecitersArePlaylistsAndNoneIsAnArtist(): void {
		$this->playlists = true;
		$lists = $this->ask('getPlaylists')['playlists']['playlist'];
		$this->assertSame(['Bandar Balilah', 'Al-Husary (Qalun an Nafi)', 'Al-Husary (Warsh an Nafi)'], array_column($lists, 'name'), 'the reading only where there are two of his');
		$this->assertSame([[114, 11400, 'cover-balilah', true]], [[$lists[0]['songCount'], $lists[0]['duration'], $lists[0]['coverArt'], $lists[0]['readonly']]]);

		$list = $this->ask('getPlaylist', ['id' => 'playlist-husary-warsh'])['playlist'];
		$this->assertSame(array_map(fn (int $n): string => sprintf('husary-warsh-%03d', $n), range(1, 114)), array_column($list['entry'], 'id'));

		// Wherever a player looks, there is one artist.
		$artists = array_merge(...array_column($this->ask('getArtists')['artists']['index'], 'artist'));
		$this->assertSame([['artist-quran', 'Quran', 3, 'cover-quran']], array_map(fn (array $a): array => [$a['id'], $a['name'], $a['albumCount'], $a['coverArt']], $artists));
		$found = $this->ask('search3', ['query' => '', 'songCount' => 500])['searchResult3'];
		$this->assertCount(342, $found['song']);
		foreach ([...$found['song'], ...$found['album'], ...$list['entry']] as $it) {
			$this->assertSame(['Quran', 'artist-quran', [['id' => 'artist-quran', 'name' => 'Quran']]], [$it['artist'], $it['artistId'], $it['artists']]);
		}
		$this->assertCount(3, $this->ask('getArtist', ['id' => 'artist-quran'])['artist']['album']);
		$this->assertStringEndsWith('/mihrab.jpg', (new Subsonic($this->library()))->cover($this->library()->of($this->user()), 'cover-quran'));

		// The reciter is still found, and still said.
		$found = $this->ask('search3', ['query' => 'husary warsh'])['searchResult3'];
		$this->assertSame([[], ['Al-Husary (Warsh an Nafi)'], ['Al-Husary']], [$found['artist'], array_column($found['album'], 'name'), array_column($found['album'], 'displayArtist')]);

		$this->language = 'ar';
		$this->assertSame(['بندر بليلة', 'القرآن الكريم'], [$this->ask('getPlaylists')['playlists']['playlist'][0]['name'], $this->ask('getSong', ['id' => 'balilah-018'])['song']['artist']]);
	}

	public function testTurnedOffThereIsNoPlaylist(): void {
		$this->assertSame([], $this->ask('getPlaylists')['playlists']['playlist']);
		$this->expectExceptionCode(SubsonicException::NOT_FOUND);
		$this->ask('getPlaylist', ['id' => 'playlist-balilah']);
	}

	/** @dataProvider changes */
	public function testNothingIsChangedFromAPlayer(string $question): void {
		$this->expectExceptionCode(SubsonicException::NOT_ALLOWED);
		$this->ask($question, ['id' => 'balilah-001']);
	}

	public static function changes(): array {
		return array_map(fn (string $q): array => [$q], ['createPlaylist', 'updatePlaylist', 'deletePlaylist', 'star', 'unstar', 'setRating', 'createShare', 'createUser', 'changePassword', 'savePlayQueue', 'createBookmark', 'startScan', 'STAR']);
	}

	public function testARecitationIsThereOnceAllOfItIs(): void {
		$index = $this->shelf()->dir('balilah') . '/index.json';
		$files = json_decode(file_get_contents($index), true);
		unset($files[114]);
		file_put_contents($index, json_encode((object)$files));
		$this->assertSame(['album-husary-qalun', 'album-husary-warsh'], array_column($this->ask('getAlbumList2')['albumList2']['album'], 'id'));
		$this->expectExceptionCode(SubsonicException::NOT_FOUND);
		$this->ask('getSong', ['id' => 'balilah-001']);
	}

	public function testAFileThatIsNotAsItWasIsNotGivenOutAndIsDownloadedAgain(): void {
		$shelf = $this->shelf();
		$surah = $this->surah();
		$f = fopen($shelf->path('balilah', 18), 'wb');
		ftruncate($f, 1_600_000);
		$this->assertSame($shelf->path('balilah', 18), $shelf->file($surah));
		ftruncate($f, 1_000);
		clearstatcache();
		$this->assertNull($shelf->file($surah));
		$this->assertArrayNotHasKey(18, (new Shelf($this->disk()))->files('balilah'));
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
		$this->language = $language;
		return Library::surah($this->library()->of($this->user()), $id);
	}

	public function testATagSaysWhatTheServerSays(): void {
		foreach ([['en', false], ['ar', false], ['en', true], ['ar', true]] as [$language, $this->playlists]) {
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
			$this->assertSame([$surah->recitation->artist(), $surah->recitation->artist(), $surah->recitation->album()], [$frames['TPE1'], $frames['TPE2'], $frames['TALB']]);
			$this->assertSame('18/114', $frames['TRCK']);
			$this->assertSame('حقوق التسجيل محفوظة', $frames['TCOP'], 'the source’s notice is kept');
			$this->assertStringEndsWith((string)file_get_contents($surah->recitation->cover()), $frames['APIC']);
		}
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
