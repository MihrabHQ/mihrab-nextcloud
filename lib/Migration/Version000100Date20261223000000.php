<?php

declare(strict_types=1);

namespace OCA\Mihrab\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** The keys music players sign in with. */
class Version000100Date20261223000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('mihrab_keys')) {
			return null;
		}
		$table = $schema->createTable('mihrab_keys');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 100]);
		$table->addColumn('hash', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('secret', Types::TEXT, ['notnull' => true]);
		$table->addColumn('created', Types::BIGINT, ['notnull' => true]);
		$table->addColumn('last_used', Types::BIGINT, ['notnull' => true, 'default' => 0]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['hash'], 'mihrab_keys_hash');
		$table->addIndex(['user_id'], 'mihrab_keys_user');
		return $schema;
	}
}
