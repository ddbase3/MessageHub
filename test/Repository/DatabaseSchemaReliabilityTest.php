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
use RuntimeException;

final class DatabaseSchemaReliabilityTest extends TestCase {

	public function testFailedSchemaCreationMayRetryInsteadOfClaimingInitializationSucceeded(): void {
		$attempt = 0;
		$queries = [];
		$database = $this->createStub(IDatabase::class);
		$database->method('singleQuery')->willReturn(['Field' => 'fallback_flag']);
		$database->method('nonQuery')->willReturnCallback(
			static function(string $sql) use (&$attempt, &$queries): void {
			$attempt++;
			$queries[] = $sql;
			if($attempt === 1) {
				throw new RuntimeException('temporary schema failure');
			}
		}
		);
		$schema = new MessageHubOperationalTables($database);
		try {
			$schema->up();
			self::fail('A failed schema creation must throw.');
		} catch(RuntimeException $exception) {
			self::assertSame('temporary schema failure', $exception->getMessage());
		}
		$schema->up();
		self::assertCount(5, $queries);
		self::assertStringContainsString('CREATE TABLE IF NOT EXISTS', $queries[0]);
		self::assertSame($queries[0], $queries[1]);
	}
}
