<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

use OCP\IConfig;

/**
 * The app's own place on this machine's disk. Not IAppData: with object
 * storage that is not a disk, and a program cannot be run from it nor a
 * recording read from its middle.
 */
class Disk {
	public function __construct(
		private IConfig $config,
	) {
	}

	/** The path of a directory of the app's; made when `$make` is true. */
	public function dir(string $name, bool $make = false): string {
		$data = rtrim($this->config->getSystemValueString('datadirectory', \OC::$SERVERROOT . '/data'), '/');
		$dir = $data . '/appdata_' . $this->config->getSystemValueString('instanceid') . '/' . $name;
		if ($make && !is_dir($dir)) {
			@mkdir($dir, 0750, true);
		}
		return $dir;
	}
}
