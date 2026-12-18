<?php declare(strict_types=1);

namespace Base3\MessageHub\Migration;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;
use Base3\CoreFoundation\Migration\Exception\MigrationException;
use Base3\MessageHub\Service\MessageConfiguration;

/** Read the old tables only in this migration. They remain intact for rollback. */
final class MessageHubTemplateImport implements IDatabaseMigration {

	public function __construct(
		private readonly IDatabase $database,
		private readonly MessageConfiguration $configuration
	) {}

	public static function getName(): string { return 'messagehubtemplateimport'; }
	public function getVersion(): string { return '002'; }
	public function getDescription(): string { return 'Import existing message settings and custom locales'; }

	public function up(): void {
		$this->database->connect();
		$tables = $this->read("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
			AND TABLE_NAME IN ('base3_messaging_templates','base3_messaging_variants')");
		if (!$tables) {
			return;
		}
		if (count($tables) !== 2) {
			throw new MigrationException('Incomplete legacy MessageHub schema.');
		}
		$this->configuration->importLegacy(
			$this->read('SELECT * FROM base3_messaging_templates'),
			$this->read('SELECT * FROM base3_messaging_variants')
		);
	}

	private function read(string $sql): array {
		$rows = $this->database->multiQuery($sql);
		if ($this->database->isError()) {
			throw new MigrationException('Cannot read legacy message configuration.');
		}
		return $rows;
	}
}
