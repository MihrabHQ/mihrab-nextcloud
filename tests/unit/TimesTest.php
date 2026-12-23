<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Dashboard\TodayWidget;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCA\Mihrab\Service\Settings;
use OCA\Mihrab\Service\Times;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class TimesTest extends TestCase {
	private int $now;
	private string $server = 'http://mihrab:3847';
	private ?array $userPlace = null;
	private ?array $everyone = null;
	private string $asr = 'printed';
	private array $answer = [];
	private array $asked = [];
	private ?string $serversPlace = 'Stockholm';
	private array $kept = [];
	private Settings $settings;
	private ITimeFactory $time;
	private IL10N $l;

	private function times(): Times {
		$this->now ??= strtotime('2026-12-23T12:00:00Z');
		$this->settings = $this->createMock(Settings::class);
		$this->settings->method('server')->willReturnCallback(fn () => $this->server);
		$this->settings->method('userPlace')->willReturnCallback(fn () => $this->userPlace);
		$this->settings->method('defaultPlace')->willReturnCallback(fn () => $this->everyone);
		$this->settings->method('userChoices')->willReturnCallback(fn () => ['asr' => $this->asr, 'clock' => '24h']);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $uri, array $options): IResponse {
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn(200);
			if (str_ends_with($uri, '/health')) {
				$response->method('getBody')->willReturn(json_encode(['ok' => true, 'version' => '1', 'place' => $this->serversPlace]));
				return $response;
			}
			$this->asked[] = $options['query'];
			$response->method('getBody')->willReturn(json_encode($this->answer));
			return $response;
		});
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn ($key) => isset($this->kept[$key]) && $this->kept[$key][1] > $this->now ? $this->kept[$key][0] : null);
		$cache->method('set')->willReturnCallback(function ($key, $value, $ttl) {
			$this->kept[$key] = [$value, $this->now + $ttl];
			return true;
		});
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($cache);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturnCallback(fn () => $this->now);
		$this->l = $this->createMock(IL10N::class);
		$this->l->method('t')->willReturnCallback(fn (string $s, $p = []) => vsprintf($s, (array)$p));
		return new Times($this->settings, $this->createMock(Program::class), $http, $this->time, $this->l, $caches);
	}

	private function day(string $date, array $next): array {
		$printed = ['fajr' => '06:03', 'sunrise' => '08:37', 'dhuhr' => '11:52', 'asr' => '12:47', 'maghrib' => '14:56', 'isha' => '17:14'];
		return [
			'date' => $date,
			'place' => ['name' => 'Stockholm'],
			'source' => ['status' => 'certified', 'label' => 'Sweden'],
			'clock' => ['offsetMinutes' => 60],
			'times' => array_map(fn ($t) => ['printed' => $t, 'iso' => ''], $printed),
			'next' => $next,
		];
	}

	public function testAsksForACityWhereNobodyHasOne(): void {
		$this->serversPlace = null;
		$this->expectExceptionCode(MihrabException::NO_PLACE);
		$this->times()->today('hassan');
	}

	public function testKeepsAnAnswerOnlyUntilTheNextPrayer(): void {
		$times = $this->times();
		$this->answer = $this->day('2026-12-23', ['prayer' => 'maghrib', 'date' => '2026-12-23', 'printed' => '14:56', 'iso' => '2026-12-23T12:20:00Z']);
		$times->today('u');
		$this->now += 19 * 60;
		$times->today('u');
		$this->assertCount(1, $this->asked);
		$this->now += 60;
		$times->today('u');
		$this->assertCount(2, $this->asked, 'the prayer has come, and "next" is another');
	}

	public function testKeepsAnAnswerOnlyUntilMidnightAtThePlace(): void {
		$this->now = strtotime('2026-12-23T22:50:00Z'); // 23:50 there
		$times = $this->times();
		$this->answer = $this->day('2026-12-23', ['prayer' => 'fajr', 'date' => '2026-12-24', 'printed' => '06:03', 'iso' => '2026-12-24T05:03:00Z']);
		$times->today('u');
		$this->now += 10 * 60;
		$times->today('u');
		$this->assertCount(2, $this->asked);
	}

	public function testAsksForTheReadersPlaceThenEveryonesThenTheServersOwn(): void {
		$times = $this->times();
		$this->answer = $this->day('2026-12-23', ['prayer' => 'maghrib', 'date' => '2026-12-23', 'printed' => '14:56', 'iso' => '2026-12-23T13:56:00Z']);
		$times->today('u');
		$this->everyone = ['placeId' => 'norway:NO0301', 'name' => 'Oslo'];
		$times->today('u');
		$this->userPlace = ['lat' => 40.7, 'lon' => -74.0, 'name' => 'New York'];
		$this->asr = 'hanafi';
		$times->today('u');
		$this->assertSame([
			['clock' => '24h'],
			['placeId' => 'norway:NO0301', 'clock' => '24h'],
			['lat' => 40.7, 'lon' => -74.0, 'asr' => 'hanafi', 'clock' => '24h'],
		], $this->asked);
	}

	public function testNeverGuessesAPlace(): void {
		$this->server = '';
		$this->expectException(MihrabException::class);
		$this->times()->today('u');
	}

	public function testRefusesAnAnswerItDoesNotUnderstand(): void {
		$times = $this->times();
		$this->answer = ['date' => '2026-12-23'];
		$this->expectExceptionMessage('does not understand');
		$times->today('u');
	}

	private function rows(array $day): array {
		$times = $this->times();
		$this->answer = $day;
		$widget = new TodayWidget($times, $this->settings, $this->time, $this->createMock(IURLGenerator::class), $this->l);
		return array_map(fn ($i) => $i->getTitle() . ' | ' . $i->getSubtitle(), $widget->getItemsV2('u')->getItems());
	}

	public function testTheWidgetShowsWhatIsNext(): void {
		$rows = $this->rows($this->day('2026-12-23', ['prayer' => 'maghrib', 'date' => '2026-12-23', 'printed' => '14:56', 'iso' => '2026-12-23T13:56:00Z']));
		$this->assertCount(6, $rows);
		$this->assertSame('Maghrib · 14:56 | Next, in 1 h 56 min', $rows[4]);
	}

	public function testTheWidgetShowsTomorrowsFajrAfterIsha(): void {
		$this->now = strtotime('2026-12-23T18:03:00Z');
		$rows = $this->rows($this->day('2026-12-23', ['prayer' => 'fajr', 'date' => '2026-12-24', 'printed' => '06:04', 'iso' => '2026-12-24T05:04:00Z']));
		$this->assertCount(6, $rows);
		$this->assertSame('Fajr · 06:04 | Next, in 11 h 1 min', $rows[0]);
	}

	public function testTheWidgetShowsLastNightsIshaUntilItComes(): void {
		$this->now = strtotime('2026-06-20T22:09:00Z');
		$rows = $this->rows($this->day('2026-06-21', ['prayer' => 'isha', 'date' => '2026-06-20', 'printed' => '00:29', 'iso' => '2026-06-20T22:29:00Z']));
		$this->assertCount(6, $rows);
		$this->assertSame('Isha · 00:29 | Next, in 20 min', $rows[0]);
		$this->assertStringStartsWith('Fajr', $rows[1]);
	}

	public function testCountsToThePrayerAndToWhatComesBeforeIt(): void {
		$mark = fn (string $key, string $kind = 'prayer') => ['key' => $key, 'kind' => $kind, 'date' => '2026-12-23', 'printed' => '01:00', 'iso' => "at $key"];
		$times = $this->times();
		$see = function (?string $from, array $upcoming) use ($times, $mark): ?array {
			$c = $times->countdown(['previous' => $from === null ? null : $mark($from), 'upcoming' => $upcoming], '24h');
			return $c === null ? null : [$c['phase'], $c['prayer']['key'], array_column($c['marks'], 'key')];
		};
		$sunrise = $mark('sunrise', 'mark');
		$this->assertSame(['dawn', 'dhuhr', ['sunrise']], $see('fajr', [$sunrise, $mark('dhuhr'), $mark('asr')]));
		$this->assertSame(['day', 'dhuhr', []], $see('fajr', [$mark('dhuhr'), $mark('asr')]));
		$this->assertSame(['afternoon', 'maghrib', []], $see('asr', [$mark('maghrib')]));
		$this->assertSame(['dusk', 'isha', []], $see('maghrib', [$mark('isha')]));
		$this->assertSame(['night', 'fajr', ['midnight', 'lastThird']], $see('isha', [$mark('midnight', 'mark'), $mark('lastThird', 'mark'), $mark('fajr'), $sunrise]));
		$this->assertNull($see(null, []), 'where the sun does not set there is nothing to count to');
	}

	public function testWritesATimeAsTheReaderReadsIt(): void {
		$plain = fn (string $t) => str_replace(["\u{2068}", "\u{2069}"], '', Times::shown($t, '12h'));
		$this->assertSame(['12:05 AM', '12:30 PM', '1:05 PM', '11:59 AM'], array_map($plain, ['00:05', '12:30', '13:05', '11:59']));
		$this->assertSame('13:05', Times::shown('13:05', '24h'));
		$this->assertSame('14 Rajab 1448 AH', $this->times()->hijri('14 Rajab 1448 AH'));
	}
}
