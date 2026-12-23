<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use OCA\Mihrab\Service\Disk;
use OCA\Mihrab\Service\MihrabException;
use OCA\Mihrab\Service\Program;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class ProgramTest extends TestCase {
	private string $dir;
	private string $set = '';
	/** @var array<string, string> what the release answers with, by file name */
	private array $release = [];

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/mihrab-test-' . bin2hex(random_bytes(6));
		mkdir($this->dir);
	}

	protected function tearDown(): void {
		exec('rm -rf ' . escapeshellarg($this->dir));
	}

	private function program(): Program {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(fn (string $key, string $default = '') => match ($key) {
			'datadirectory' => $this->dir,
			'instanceid' => 'test',
			'mihrab_program' => $this->set,
			'mihrab_release_url' => 'http://mirror.test',
			default => $default,
		});
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(function (string $uri, array $options): IResponse {
			$body = $this->release[basename($uri)] ?? throw new \Exception('no such file', 404);
			if (isset($options['sink'])) {
				file_put_contents($options['sink'], $body);
			}
			$response = $this->createMock(IResponse::class);
			$response->method('getBody')->willReturn($body);
			return $response;
		});
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(fn (string $s, $p = []) => vsprintf($s, (array)$p));
		return new Program($config, new Disk($config), $http, $l);
	}

	private function script(string $body): void {
		$this->set = $this->dir . '/mihrab';
		file_put_contents($this->set, "#!/bin/sh\n$body\n");
		chmod($this->set, 0755);
	}

	public function testNamesTheReleasedProgramForAMachine(): void {
		$this->assertSame('mihrab-linux-x64', Program::assetFor('Linux', 'x86_64', false));
		$this->assertSame('mihrab-linux-x64-musl', Program::assetFor('Linux', 'x86_64', true));
		$this->assertSame('mihrab-linux-arm64', Program::assetFor('Linux', 'aarch64', false));
		$this->assertSame('mihrab-linux-arm64-musl', Program::assetFor('Linux', 'aarch64', true));
		$this->assertSame('mihrab-darwin-arm64', Program::assetFor('Darwin', 'arm64', false));
		$this->assertNull(Program::assetFor('Linux', 'armv7l', false));
		$this->assertNull(Program::assetFor('FreeBSD', 'amd64', false));
	}

	public function testHandsArgumentsOverWithoutAShell(): void {
		$this->script('for a in "$@"; do printf "[%s]" "$a"; done');
		$nasty = ['$(touch ' . $this->dir . '/pwned)', '; ls', "L'Aquila", '--x=`id`'];
		$this->assertSame('[' . implode('][', $nasty) . ']', $this->program()->run($nasty));
		$this->assertFileDoesNotExist($this->dir . '/pwned');
	}

	public function testDoesNotHandOverThisServersEnvironment(): void {
		putenv('POSTGRES_PASSWORD=hemligt');
		$this->script('env');
		$this->assertStringNotContainsString('hemligt', $this->program()->run([]));
		putenv('POSTGRES_PASSWORD');
	}

	public function testReadsALongAnswerWhole(): void {
		$this->script('i=0; while [ $i -lt 20000 ]; do echo "0123456789"; i=$((i+1)); done; echo "noise" >&2');
		$this->assertSame(220000, strlen($this->program()->run([])));
	}

	public function testStopsAProgramThatHangs(): void {
		$this->script('exec sleep 30');
		$start = microtime(true);
		try {
			$this->program()->run([], 1);
			$this->fail('it waited');
		} catch (MihrabException $e) {
			$this->assertSame(MihrabException::NOT_CONNECTED, $e->getCode());
		}
		$this->assertLessThan(5, microtime(true) - $start);
	}

	public function testTellsMihrabsOwnRefusalFromAProgramThatDoesNotRun(): void {
		$this->script('echo "mihrab: No place matching x." >&2; exit 1');
		try {
			$this->program()->run([]);
			$this->fail();
		} catch (MihrabException $e) {
			$this->assertSame('No place matching x.', $e->getMessage());
			$this->assertSame(MihrabException::REFUSED, $e->getCode());
		}
		$this->script('echo "libstdc++.so.6: not found" >&2; exit 127');
		$this->expectExceptionMessage('libstdc++.so.6');
		$this->program()->run([]);
	}

	public function testInstallsOnlyWhatIsWholeAndRuns(): void {
		$program = $this->program();
		$asset = $program->asset() ?? $this->markTestSkipped('no program for this machine');
		$good = "#!/bin/sh\necho 9.9.9\n";

		foreach ([
			'checksum' => [$good, str_repeat('0', 64)],
			'is not Mihrab' => [$bad = "#!/bin/sh\necho hello\n", hash('sha256', $bad)],
		] as $why => [$body, $sum]) {
			$this->release = [$asset => $body, 'SHA256SUMS.txt' => "$sum  $asset\n"];
			try {
				$program->install();
				$this->fail("$why: it was installed");
			} catch (MihrabException $e) {
				$this->assertStringContainsString($why, $e->getMessage());
			}
			$this->assertSame([], glob($this->dir . '/appdata_test/mihrab-cli/*'), 'nothing is left behind');
		}

		$this->release = [$asset => $good, 'SHA256SUMS.txt' => hash('sha256', $good) . "  $asset\n"];
		$this->assertSame('9.9.9', $program->install());
		$this->assertTrue($program->installedByApp());

		$this->release = [];
		try {
			$program->install();
			$this->fail();
		} catch (MihrabException) {
			$this->assertSame('9.9.9', $program->version(), 'a failed update leaves the one there was');
		}
	}
}
