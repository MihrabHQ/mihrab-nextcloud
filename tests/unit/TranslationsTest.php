<?php

declare(strict_types=1);

namespace OCA\Mihrab\Tests\Unit;

use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase {
	/** Every text in the code, as it is written there. */
	private function texts(): array {
		$texts = [];
		$root = dirname(__DIR__, 2);
		foreach (['lib' => "/l->t\\('((?:[^'\\\\]|\\\\.)*)'/", 'templates' => "/l->t\\('((?:[^'\\\\]|\\\\.)*)'/", 'js' => "/\\bt\\('mihrab', '((?:[^'\\\\]|\\\\.)*)'/"] as $dir => $pattern) {
			foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS)) as $file) {
				preg_match_all($pattern, (string)file_get_contents((string)$file), $m);
				array_push($texts, ...$m[1]);
			}
		}
		return array_unique($texts);
	}

	public function testEveryLanguageHasEveryTextWithTheSameParts(): void {
		$texts = $this->texts();
		$this->assertGreaterThan(70, count($texts));
		foreach (glob(dirname(__DIR__, 2) . '/l10n/*.json') as $file) {
			$translations = json_decode((string)file_get_contents($file), true)['translations'];
			$parts = function (string $s): array {
				preg_match_all('/%(?:\d\$)?[sd]|\{\w+\}/', $s, $m);
				sort($m[0]);
				return $m[0];
			};
			foreach ($texts as $text) {
				$this->assertArrayHasKey($text, $translations, basename($file));
				$this->assertSame($parts($text), $parts($translations[$text]), basename($file) . ": $text");
			}
			$this->assertSame(json_decode((string)preg_replace('/^OC\.L10N\.register\(\s*"mihrab",\s*|,\s*"[^"]*"\);\s*$/', '', (string)file_get_contents(substr($file, 0, -2))), true), $translations, 'the .js is the .json');
		}
	}
}
