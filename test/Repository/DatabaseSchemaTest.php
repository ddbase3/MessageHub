<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/messagehub
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

namespace Base3\MessageHub\Test\Repository;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MessageHub\Migration\MessageHubOperationalTables;
use PHPUnit\Framework\TestCase;

final class DatabaseSchemaTest extends TestCase {

	public function testAccountIdentityIsTheNextActiveMigration(): void {
		$queue = new \Base3\MessageHub\Repository\DatabaseMessageQueueRepository(
			$this->createStub(IDatabase::class),
			$this->createStub(\Base3\MessagingFoundation\Api\IMessageIdGenerator::class)
		);
		$provider = new \Base3\MessageHub\Migration\MessageHubMigrationProvider($queue);
		self::assertTrue($provider->isActive());
		self::assertSame(
			[
				MessageHubOperationalTables::class,
				\Base3\MessageHub\Migration\MessageHubTemplateImport::class,
				\Base3\MessageHub\Migration\MessageHubInbox::class,
				\Base3\MessageHub\Migration\MessageHubAccountIdentity::class
			],
			$provider->getMigrations()
		);
	}

	public function testCreatesAllTablesOnlyOnceWithoutSeedingConfiguration(): void {
		$queries = [];
		$database = $this->createMock(IDatabase::class);
		$database->expects(self::once())->method('connect');
		$database->expects(self::exactly(4))->method('nonQuery')->willReturnCallback(
			function(string $sql) use (&$queries): void {
			$queries[] = $sql;
		}
		);
		$database->expects(self::never())->method('singleQuery')->willReturn(['Field' => 'fallback_flag']);
		$schema = new MessageHubOperationalTables($database);
		$schema->up();
		self::assertCount(4, $queries);
		foreach(['queue', 'deliveries', 'recipients', 'attachments'] as $table) {
			self::assertNotEmpty(
				array_filter(
					$queries,
					static fn(string $sql): bool => str_contains(
						$sql,
						'CREATE TABLE IF NOT EXISTS base3_messaging_' . $table
					)
				)
			);
		}
	}
}
