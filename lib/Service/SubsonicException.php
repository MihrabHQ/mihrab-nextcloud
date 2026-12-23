<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** An answer the Subsonic protocol has a number for. */
class SubsonicException extends \Exception {
	public const GENERIC = 0;
	public const MISSING = 10;
	public const WRONG = 40;
	public const CONFLICT = 43;
	public const BAD_KEY = 44;
	public const NOT_ALLOWED = 50;
	public const NOT_FOUND = 70;
}
