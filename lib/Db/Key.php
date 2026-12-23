<?php

declare(strict_types=1);

namespace OCA\Mihrab\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A key one music player signs in with.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getHash()
 * @method void setHash(string $hash)
 * @method string getSecret()
 * @method void setSecret(string $secret)
 * @method int getCreated()
 * @method void setCreated(int $created)
 * @method int getLastUsed()
 * @method void setLastUsed(int $lastUsed)
 */
class Key extends Entity {
	protected string $userId = '';
	protected string $name = '';
	/** SHA-256 of the key, to find it by. The key is random and long, so nothing slower is needed. */
	protected string $hash = '';
	/** The key, encrypted with this Nextcloud's secret: most players send only an MD5 of it with a salt, which cannot be checked without it. */
	protected string $secret = '';
	protected int $created = 0;
	protected int $lastUsed = 0;

	public function __construct() {
		$this->addType('created', Types::BIGINT);
		$this->addType('lastUsed', Types::BIGINT);
	}
}
