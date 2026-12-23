<?php

declare(strict_types=1);

namespace OCA\Mihrab\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/** @template-extends QBMapper<Key> */
class KeyMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'mihrab_keys', Key::class);
	}

	/** @return list<Key> */
	public function of(string $userId): array {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from($this->getTableName())
			->where($q->expr()->eq('user_id', $q->createNamedParameter($userId)))
			->orderBy('id');
		return array_values($this->findEntities($q));
	}

	public function byHash(string $hash): ?Key {
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from($this->getTableName())->where($q->expr()->eq('hash', $q->createNamedParameter($hash)));
		try {
			return $this->findEntity($q);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteOf(string $userId): void {
		$q = $this->db->getQueryBuilder();
		$q->delete($this->getTableName())->where($q->expr()->eq('user_id', $q->createNamedParameter($userId)))->executeStatement();
	}
}
