<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\IUser;

/**
 * What the music server answers, in the Subsonic protocol (1.16.1) with
 * OpenSubsonic's additions. A surah is a track, and a recitation a playlist
 * of them; or, where the listener wants it so (`Library::playlists`), a
 * reciter is an artist and a recitation an album.
 *
 * IT IS ONLY READ. What would change something here (a playlist, a star, a
 * rating, a queue, a password) is refused with the protocol's own "not
 * allowed". One exception is only in the answer: players report each track
 * they play (`scrobble`), and to that they are told yes, and nothing is kept.
 */
class Subsonic {
	/** The protocol asks of each album when it was added; it is the same for all, and nothing is made of it. */
	private const ADDED = '2026-01-01T00:00:00.000Z';

	/** Everything in the protocol that changes something on a server. */
	private const CHANGES = [
		'createplaylist', 'updateplaylist', 'deleteplaylist', 'star', 'unstar', 'setrating',
		'createshare', 'updateshare', 'deleteshare', 'createuser', 'updateuser', 'deleteuser', 'changepassword',
		'createbookmark', 'deletebookmark', 'saveplayqueue', 'saveplayqueuebyindex',
		'createpodcastchannel', 'deletepodcastchannel', 'deletepodcastepisode', 'downloadpodcastepisode', 'refreshpodcasts',
		'createinternetradiostation', 'updateinternetradiostation', 'deleteinternetradiostation',
		'startscan', 'jukeboxcontrol', 'addchatmessage', 'reportplayback',
	];

	/** What a player asks on its way to playing, where there is nothing to tell: an empty answer, and not an error it shows. */
	private const NOTHING = [
		'getstarred' => ['starred' => ['artist' => [], 'album' => [], 'song' => []]],
		'getstarred2' => ['starred2' => ['artist' => [], 'album' => [], 'song' => []]],
		'getnowplaying' => ['nowPlaying' => ['entry' => []]],
		'getbookmarks' => ['bookmarks' => ['bookmark' => []]],
		'getpodcasts' => ['podcasts' => ['channel' => []]],
		'getnewestpodcasts' => ['newestPodcasts' => ['episode' => []]],
		'getinternetradiostations' => ['internetRadioStations' => ['internetRadioStation' => []]],
		'getsimilarsongs' => ['similarSongs' => ['song' => []]],
		'getsimilarsongs2' => ['similarSongs2' => ['song' => []]],
		'getartistinfo' => ['artistInfo' => []],
		'getartistinfo2' => ['artistInfo2' => []],
		'getalbuminfo' => ['albumInfo' => []],
		'getalbuminfo2' => ['albumInfo' => []],
		'getlyrics' => ['lyrics' => []],
		'getlyricsbysongid' => ['lyricsList' => ['structuredLyrics' => []]],
		'getshares' => ['shares' => ['share' => []]],
		'getvideos' => ['videos' => ['video' => []]],
		'getchatmessages' => ['chatMessages' => ['chatMessage' => []]],
	];

	/** What this server can do beyond the protocol. Asked before signing in, as OpenSubsonic has it. */
	public const EXTENSIONS = ['openSubsonicExtensions' => [
		['name' => 'apiKeyAuthentication', 'versions' => [1]],
		['name' => 'formPost', 'versions' => [1]],
	]];

	public function __construct(
		private Library $library,
	) {
	}

	/**
	 * @param array<string, mixed> $sent
	 * @return array the answer, without the envelope around it
	 */
	public function answer(string $endpoint, array $sent, IUser $user): array {
		$name = strtolower($endpoint);
		if (in_array($name, self::CHANGES, true)) {
			throw new SubsonicException('This server is only read: nothing can be changed from a player.', SubsonicException::NOT_ALLOWED);
		}
		if (isset(self::NOTHING[$name])) {
			return self::NOTHING[$name];
		}
		$all = fn (): array => $this->library->of($user);
		$id = is_string($sent['id'] ?? null) ? $sent['id'] : '';
		return match ($name) {
			'ping', 'scrobble' => [],
			'getlicense' => ['license' => ['valid' => true]],
			'tokeninfo' => ['tokenInfo' => ['username' => $user->getUID()]],
			'getopensubsonicextensions' => self::EXTENSIONS,
			'getuser' => ['user' => $this->user($user)],
			'getusers' => ['users' => ['user' => [$this->user($user)]]],
			'getplayqueue' => ['playQueue' => ['username' => $user->getUID(), 'changed' => self::ADDED, 'changedBy' => '', 'entry' => []]],
			'getscanstatus' => ['scanStatus' => ['scanning' => false, 'count' => $this->count($all())]],
			'getmusicfolders' => ['musicFolders' => ['musicFolder' => [['id' => 1, 'name' => 'Quran']]]],
			'getgenres' => ['genres' => ['genre' => $all() === [] ? [] : [['songCount' => $this->count($all()), 'albumCount' => count($all()), 'value' => 'Quran']]]],
			'getartists' => ['artists' => ['ignoredArticles' => '', 'index' => $this->index($all())]],
			'getindexes' => ['indexes' => ['ignoredArticles' => '', 'lastModified' => strtotime(self::ADDED) * 1000, 'index' => $this->index($all())]],
			'getartist' => ['artist' => $this->artistWithAlbums($all(), $id)],
			'getmusicdirectory' => ['directory' => $this->directory($all(), $id)],
			'getalbumlist' => ['albumList' => ['album' => array_map(fn (Recitation $r): array => $this->folder($r), $this->albums($all(), $sent))]],
			'getalbumlist2' => ['albumList2' => ['album' => array_map(fn (Recitation $r): array => $this->album($r), $this->albums($all(), $sent))]],
			'getalbum' => ['album' => $this->albumWithSongs($this->recitation($all(), $id))],
			'getsong' => ['song' => $this->song($this->surah($all(), $id))],
			'getrandomsongs' => ['randomSongs' => ['song' => $this->random($all(), $sent)]],
			'getsongsbygenre' => ['songsByGenre' => ['song' => strtolower((string)($sent['genre'] ?? '')) === 'quran'
				? $this->songs($all(), $this->number($sent, 'count', 10, 500), $this->number($sent, 'offset', 0)) : []]],
			'gettopsongs' => ['topSongs' => ['song' => $this->songs(
				array_filter($all(), fn (Recitation $r): bool => $r->artist() === ($sent['artist'] ?? '')), $this->number($sent, 'count', 50, 500), 0)]],
			'search2' => ['searchResult2' => $this->search($all(), $sent, true)],
			'search3' => ['searchResult3' => $this->search($all(), $sent, false)],
			'getplaylists' => ['playlists' => ['playlist' => array_values(array_map(fn (Recitation $r): array => $this->playlist($r, $user), array_filter($all(), fn (Recitation $r): bool => $r->isPlaylist())))]],
			'getplaylist' => ['playlist' => $this->playlistWithSongs($all(), $id, $user)],
			default => throw new SubsonicException("This server does not have \"$endpoint\".", SubsonicException::GENERIC),
		};
	}

	/** @param array<string, Recitation> $all */
	public function surah(array $all, string $id): Surah {
		return Library::surah($all, $id) ?? throw new SubsonicException('Surah not found.', SubsonicException::NOT_FOUND);
	}

	/** The file of a cover, whatever it is asked for by: a cover, an album, an artist or a track. */
	public function cover(array $all, string $id): string {
		$bare = (string)preg_replace('/^(?:cover|album|artist|playlist)-/', '', $id);
		$r = $all[$bare] ?? Library::surah($all, $bare)?->recitation;
		foreach ($all as $one) {
			$r ??= $one->reciterId === $bare ? $one : null;
		}
		return $r?->cover() ?? dirname(__DIR__, 2) . '/img/covers/mihrab.jpg';
	}

	/** @param array<string, Recitation> $all */
	private function count(array $all): int {
		return array_sum(array_map(fn (Recitation $r): int => count($r->numbers), $all));
	}

	private function number(array $sent, string $key, int $otherwise, int $most = PHP_INT_MAX): int {
		$n = $sent[$key] ?? null;
		return is_numeric($n) && (int)$n >= 0 ? min($most, (int)$n) : min($most, $otherwise);
	}

	/** @param array<string, Recitation> $all */
	private function recitation(array $all, string $id): Recitation {
		return $all[(string)preg_replace('/^album-/', '', $id)] ?? throw new SubsonicException('Recitation not found.', SubsonicException::NOT_FOUND);
	}

	/**
	 * @param array<string, Recitation> $all
	 * @return array<string, non-empty-list<Recitation>> by artist: a reciter who recorded two readings is one with two albums
	 */
	private function artists(array $all): array {
		$artists = [];
		foreach ($all as $r) {
			$artists[$r->artistId()][] = $r;
		}
		return $artists;
	}

	/** @param non-empty-list<Recitation> $theirs */
	private function artist(array $theirs): array {
		return [
			'id' => 'artist-' . $theirs[0]->artistId(),
			'name' => $theirs[0]->artist(),
			'coverArt' => 'cover-' . ($theirs[0]->isPlaylist() ? 'quran' : $theirs[0]->id), // no recitation's: the app's own
			'albumCount' => count($theirs),
			'mediaType' => 'artist',
			'roles' => ['artist', 'albumartist'],
		];
	}

	/** @param array<string, Recitation> $all */
	private function index(array $all): array {
		$letters = [];
		foreach ($this->artists($all) as $theirs) {
			$name = (string)preg_replace('/^(?:Al-|Az-|ال)/u', '', $theirs[0]->artist());
			$letters[mb_strtoupper(mb_substr($name, 0, 1))][] = $this->artist($theirs);
		}
		ksort($letters);
		return array_map(fn (string $letter, array $artists): array => ['name' => $letter, 'artist' => $artists], array_map('strval', array_keys($letters)), $letters);
	}

	/** @param array<string, Recitation> $all */
	private function artistWithAlbums(array $all, string $id): array {
		$theirs = $this->artists($all)[(string)preg_replace('/^artist-/', '', $id)] ?? throw new SubsonicException('Artist not found.', SubsonicException::NOT_FOUND);
		return $this->artist($theirs) + ['album' => array_map(fn (Recitation $r): array => $this->album($r), $theirs)];
	}

	private function album(Recitation $r): array {
		$artist = ['id' => 'artist-' . $r->artistId(), 'name' => $r->artist()];
		return [
			'id' => 'album-' . $r->id,
			'name' => $r->album(),
			'artist' => $r->artist(),
			'artistId' => $artist['id'],
			'coverArt' => 'cover-' . $r->id,
			'songCount' => count($r->numbers),
			'duration' => (int)round($r->seconds()),
			'created' => self::ADDED,
			'genre' => 'Quran',
			'genres' => [['name' => 'Quran']],
			'artists' => [$artist],
			'displayArtist' => $r->reciter, // only shown: a player's artists are those above
			'isCompilation' => false,
			'mediaType' => 'album',
		];
	}

	/** An album as a folder, for players that go by folders. */
	private function folder(Recitation $r, ?string $parent = null): array {
		return ['parent' => $parent ?? 'artist-' . $r->artistId(), 'isDir' => true, 'title' => $r->album(), 'album' => $r->album()] + $this->album($r);
	}

	private function albumWithSongs(Recitation $r): array {
		return $this->album($r) + ['song' => $this->songs([$r], 114, 0)];
	}

	/** To be played, and not to be changed. */
	private function playlist(Recitation $r, IUser $user): array {
		return [
			'id' => 'playlist-' . $r->id,
			'name' => $r->album(),
			'comment' => $r->reading,
			'owner' => $user->getUID(),
			'public' => false,
			'readonly' => true,
			'songCount' => count($r->numbers),
			'duration' => (int)round($r->seconds()),
			'created' => self::ADDED,
			'changed' => self::ADDED,
			'coverArt' => 'cover-' . $r->id,
		];
	}

	/** @param array<string, Recitation> $all */
	private function playlistWithSongs(array $all, string $id, IUser $user): array {
		$r = $all[(string)preg_replace('/^playlist-/', '', $id)] ?? null;
		if ($r === null || !$r->isPlaylist()) {
			throw new SubsonicException('Playlist not found.', SubsonicException::NOT_FOUND);
		}
		return $this->playlist($r, $user) + ['entry' => $this->songs([$r], 114, 0)];
	}

	private function song(Surah $s): array {
		$r = $s->recitation;
		$artist = ['id' => 'artist-' . $r->artistId(), 'name' => $r->artist()];
		return [
			'id' => $s->id(),
			'parent' => 'album-' . $r->id,
			'isDir' => false,
			'title' => $s->name,
			'album' => $r->album(),
			'artist' => $r->artist(),
			'track' => $s->number,
			'genre' => 'Quran',
			'coverArt' => 'cover-' . $r->id,
			'size' => Tag::length($s) + $s->bytes,
			'contentType' => 'audio/mpeg',
			'suffix' => 'mp3',
			'duration' => (int)round($s->seconds),
			'bitRate' => $s->kbps(),
			'path' => sprintf('%s/%s/%03d %s.mp3', $r->artist(), $r->album(), $s->number, $s->name),
			'isVideo' => false,
			'created' => self::ADDED,
			'albumId' => 'album-' . $r->id,
			'artistId' => $artist['id'],
			'type' => 'music',
			'mediaType' => 'song',
			'genres' => [['name' => 'Quran']],
			'artists' => [$artist],
			'displayArtist' => $r->reciter,
			'albumArtists' => [$artist],
			'displayAlbumArtist' => $r->reciter,
			'sortName' => sprintf('%03d', $s->number),
		];
	}

	/** @param iterable<Recitation> $all */
	private function songs(iterable $all, int $count, int $offset): array {
		$songs = [];
		foreach ($all as $r) {
			foreach ($r->numbers as $n) {
				if ($offset-- <= 0 && count($songs) < $count) {
					$songs[] = $this->song($r->surah($n));
				}
			}
		}
		return $songs;
	}

	/** @param array<string, Recitation> $all */
	private function random(array $all, array $sent): array {
		$songs = [];
		for ($i = $all === [] ? 0 : $this->number($sent, 'size', 10, 500); $i > 0; $i--) {
			$r = $all[array_rand($all)];
			$songs[] = $this->song($r->surah($r->numbers[array_rand($r->numbers)]));
		}
		return $songs;
	}

	/**
	 * @param array<string, Recitation> $all
	 * @return list<Recitation>
	 */
	private function albums(array $all, array $sent): array {
		if (($sent['type'] ?? '') === 'starred' || (($sent['type'] ?? '') === 'byGenre' && strtolower((string)($sent['genre'] ?? '')) !== 'quran')) {
			return [];
		}
		$albums = array_values($all);
		if (($sent['type'] ?? '') === 'random') {
			shuffle($albums);
		}
		return array_slice($albums, $this->number($sent, 'offset', 0), $this->number($sent, 'size', 10, 500));
	}

	/** @param array<string, Recitation> $all */
	private function directory(array $all, string $id): array {
		if ($id === '1') {
			return ['id' => '1', 'name' => 'Quran', 'child' => array_values(array_map(fn (Recitation $r): array => $this->folder($r, '1'), $all))];
		}
		if (str_starts_with($id, 'artist-')) {
			$theirs = $this->artistWithAlbums($all, $id);
			return ['id' => $id, 'parent' => '1', 'name' => $theirs['name'], 'child' => array_map(fn (Recitation $r): array => $this->folder($r), $this->artists($all)[substr($id, 7)])];
		}
		$r = $this->recitation($all, $id);
		return ['id' => $id, 'parent' => 'artist-' . $r->artistId(), 'name' => $r->album(), 'child' => $this->songs([$r], 114, 0)];
	}

	/** Letters and digits only, and Arabic as it is typed: without vowel marks, and one alif, ya and ha. */
	private function plain(string $s): string {
		return strtr((string)preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s)), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
	}

	/**
	 * An empty query is how a player reads the whole library, a page at a time.
	 *
	 * @param array<string, Recitation> $all
	 */
	private function search(array $all, array $sent, bool $folders): array {
		$words = array_values(array_filter(array_map([$this, 'plain'], preg_split('/\s+/u', is_string($sent['query'] ?? null) ? $sent['query'] : '') ?: []), fn (string $w): bool => $w !== ''));
		// Every word is somewhere in it.
		$has = fn (string $in): bool => array_filter($words, fn (string $w): bool => !str_contains($in, $w)) === [];
		$page = fn (array $list, string $of): array => array_slice(array_values($list), $this->number($sent, "{$of}Offset", 0), $this->number($sent, "{$of}Count", 20, 500));

		$albums = array_filter($all, fn (Recitation $r): bool => $has($this->plain($r->names())));
		$songs = [];
		foreach ($all as $r) {
			$whose = $this->plain($r->names());
			foreach ($r->numbers as $n) {
				$name = $this->plain($r->surahNames($n));
				// "husary kahf" is one surah of his; "husary" alone is the reciter, and not all he recited.
				if ($has($name) || (!$has($whose) && $has("$whose $name")) || $words === [(string)$n] || $words === [sprintf('%03d', $n)]) {
					$songs[] = $r->surah($n);
				}
			}
		}
		return [
			'artist' => array_map(fn (array $theirs): array => $this->artist($theirs), $page(array_filter($this->artists($all), fn (array $a): bool => $has($this->plain($a[0]->isPlaylist() ? $a[0]->artist() : $a[0]->reciter . ' ' . $a[0]->also))), 'artist')),
			'album' => array_map(fn (Recitation $r): array => $folders ? $this->folder($r) : $this->album($r), $page($albums, 'album')),
			'song' => array_map(fn (Surah $s): array => $this->song($s), $page($songs, 'song')),
		];
	}

	private function user(IUser $user): array {
		$roles = array_fill_keys(['scrobblingEnabled', 'adminRole', 'settingsRole', 'uploadRole', 'playlistRole', 'coverArtRole', 'commentRole', 'podcastRole', 'jukeboxRole', 'shareRole', 'videoConversionRole'], false);
		return ['username' => $user->getUID()] + $roles + ['downloadRole' => true, 'streamRole' => true, 'folder' => [1]];
	}
}
