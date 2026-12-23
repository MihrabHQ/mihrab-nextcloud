<?php

declare(strict_types=1);

namespace OCA\Mihrab\Service;

/** Something the reader or the administrator can put right; the message is shown as it is. */
class MihrabException extends \Exception {
	/** The CLI cannot be reached: the administrator's to mend. */
	public const NOT_CONNECTED = 1;
	/** No place is chosen yet. */
	public const NO_PLACE = 2;
	/** The CLI answered, and refused. */
	public const REFUSED = 3;
}
