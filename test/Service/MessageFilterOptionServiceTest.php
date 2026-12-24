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

namespace Base3\MessageHub\Test\Service;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MessageHub\Service\MessageFilterOptionService;
use PHPUnit\Framework\TestCase;

final class MessageFilterOptionServiceTest extends TestCase {

	public function testEachFilterUsesItsOwningTableAndColumn(): void {
		$queries = [];
		$database = $this->createStub(IDatabase::class);
		$database->method('singleQuery')->willReturn(['Field' => 'fallback_flag']);
		$database->method('multiQuery')->willReturnCallback(
			function(string $sql) use (&$queries): array {
			$queries[] = $sql;
			return [['value' => ' beta '], ['value' => ''], ['value' => 'alpha'], ['invalid' => '']];
		}
		);
		$service = new MessageFilterOptionService($database);
		self::assertSame(
			[
				[
					'value' => 'beta',
					'label' => 'beta'
				],
				[
					'value' => 'alpha',
					'label' => 'alpha'
				]
			],
			$service->getQueueTransportOptions()
		);

		$service->getQueueTypeOptions();
		$service->getDeliveryTransportOptions();
		$service->getDeliveryTypeOptions();
		self::assertCount(4, $queries);
		foreach([
			'base3_messaging_queue|transport_name',
			'base3_messaging_queue|type_name',
			'base3_messaging_deliveries|transport_name',
			'base3_messaging_deliveries|type_name'
		] as $i => $expected) {
			[$table, $column] = explode('|', $expected);
			self::assertStringContainsString(
				'SELECT DISTINCT ' . $column . ' AS value FROM ' . $table,
				$queries[$i]
			);
			self::assertStringContainsString('ORDER BY ' . $column . ' ASC', $queries[$i]);
		}
	}
}
