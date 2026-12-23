<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Connection;
use OCA\Mihrab\Service\ServerSource;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class ServerSourceTest extends TestCase {
	private function l(): IL10N {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $s, $p = []) => vsprintf($s, (array)$p));
		return $l;
	}

	private function answering(int $status, string $body, ?\Exception $fails = null): ServerSource {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		$fails ? $client->method('get')->willThrowException($fails) : $client->method('get')->willReturn($response);
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		return new ServerSource($http, $this->l(), 'http://mihrab:3847');
	}

	public function testTakesAnAddressAsPeopleWriteIt(): void {
		$this->assertSame('http://mihrab:3847', ServerSource::normaliseUrl(' mihrab:3847/ ', $this->l()));
		$this->assertSame('https://home.lan/mihrab', ServerSource::normaliseUrl('https://home.lan/mihrab/', $this->l()));
	}

	/** @dataProvider notAddresses */
	public function testRefusesWhatIsNotOne(string $url): void {
		$this->expectException(MihrabException::class);
		ServerSource::normaliseUrl($url, $this->l());
	}

	public static function notAddresses(): array {
		return [['ftp://x'], ['file:///etc/passwd'], ['http://'], ['http://a:b@c/'], ['http://a/?q=1'], ['http://a/#x']];
	}

	public function testPassesOnWhatMihrabRefused(): void {
		try {
			$this->answering(400, '{"error":"Place \"x\" was not found."}')->today([]);
			$this->fail();
		} catch (MihrabException $e) {
			$this->assertSame('Place "x" was not found.', $e->getMessage());
			$this->assertSame(MihrabException::REFUSED, $e->getCode());
		}
	}

	public function testKnowsSomethingElseByItsAnswer(): void {
		foreach ([[200, '<html>'], [404, '{"error":"Not found"}'], [200, '{"ok":true}']] as [$status, $body]) {
			try {
				$this->answering($status, $body)->status();
				$this->fail($body);
			} catch (MihrabException $e) {
				$this->assertStringContainsString('not Mihrab', $e->getMessage());
			}
		}
	}

	public function testDoesNotRepeatTheReadersPlaceInAnError(): void {
		$e = new \Exception('cURL error 7: Failed to connect to mihrab port 3847 (see https://curl.haxx.se) for http://mihrab:3847/api/today?lat=59.33&lon=18.07');
		try {
			$this->answering(0, '', $e)->today(['lat' => 59.33, 'lon' => 18.07]);
			$this->fail();
		} catch (MihrabException $e) {
			$this->assertStringContainsString('Failed to connect', $e->getMessage());
			$this->assertStringNotContainsString('59.33', $e->getMessage());
		}
	}

	public function testAServerWithoutACityOfItsOwnIsWell(): void {
		$body = fn (?string $place): string => (string)json_encode(['ok' => true, 'version' => '0.1.0', 'place' => $place]);
		$this->assertSame('0.1.0', $this->answering(200, $body(null))->status()['version']);
		$this->assertFalse($this->answering(200, $body(null))->hasOwnPlace());
		$this->assertTrue($this->answering(200, $body('Stockholm'))->hasOwnPlace());
	}

	public function testTheMachineUnderneathIsFound(): void {
		$routes = ["Iface\tDestination\tGateway \tFlags", "eth0\t000011AC\t00000000\t0001", "eth0\t00000000\t010011AC\t0003"];
		$this->assertSame('172.17.0.1', Connection::gateway($routes));
		$this->assertNull(Connection::gateway([]));
	}
}
