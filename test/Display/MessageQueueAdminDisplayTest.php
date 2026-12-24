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

namespace Base3\MessageHub\Test\Display;

use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MessageHub\Display\MessageQueueAdminDisplay;
use Base3\MessageHub\Service\MessageDeliveryService;
use Base3\MessageHub\Service\MessageFilterOptionService;
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use PHPUnit\Framework\TestCase;

final class MessageQueueAdminDisplayTest extends TestCase {

	use \Base3\MessageHub\Test\Fixture\NotificationFixture;

	private function display(
		array $payload,
		IMessageQueueRepository $queue,
		bool $allowed = true,
		string $method = 'POST'
	): MessageQueueAdminDisplay {
		$request = $this->createStub(IRequest::class);
		$request->method('getJsonBody')->willReturn($payload);
		$request->method('server')->willReturn($method);
		$authorization = $this->createStub(IAuthorizationService::class);
		$authorization->method('getDefaultAuthority')->willReturn('base3');
		$authorization->method('decide')->willReturn($allowed ? AuthorizationDecision::allow() : AuthorizationDecision::deny());
		$delivery = new MessageDeliveryService(
			$this->preferences(),
			$this->createStub(\Base3\CoreFoundation\Api\IClassMap::class),
			$this->createStub(IMessageTransportRegistry::class),
			$this->createStub(IMessageDeliveryRepository::class),
			$queue,
			$this->createStub(IEventManager::class),
			$this->createStub(ILogger::class)
		);
		$db = $this->createStub(IDatabase::class);
		$filter = new MessageFilterOptionService($db);
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstanceByInterfaceName')->willReturnCallback(
			static fn($interface, $name) => match ($name) {
				'jsonreportexporter' => new \Base3\Vizion\Export\JsonReportExporter(),
				'csvreportexporter' => new \Base3\Vizion\Export\CsvReportExporter(),
				default => null
			}
		);
		return new MessageQueueAdminDisplay(
			$map,
			$request,
			$this->createStub(IMvcView::class),
			$this->createStub(IAssetResolver::class),
			$this->createStub(ILinkTargetService::class),
			$queue,
			$delivery,
			$filter,
			$authorization
		);
	}

	public function testUnauthorizedCancelIsNotExecuted(): void {
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::never())->method('cancel');
		try {
			self::assertSame(
				'',
				$this->display(
					[
						'mode' => 'cancel',
						'id' => 'q1'
					],
					$queue,
					false
				)->getOutput('json')
			);
			self::assertSame(403, http_response_code());
		} finally { http_response_code(200); }
	}

	public function testCancelAndProcessUseRepositoryAndDeliveryService(): void {
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::once())->method('cancel')->with('q1');
		self::assertTrue(
			json_decode(
				$this->display(
					[
						'mode' => 'cancel',
						'id' => 'q1'
					],
					$queue
				)->getOutput('json'),
				true
			)['ok']
		);
		$queueProcess = $this->createMock(IMessageQueueRepository::class);
		$queueProcess->expects(self::once())->method('claimNext')->with(3, 300)->willReturn([]);
		$result = json_decode(
			$this->display(
				[
					'mode' => 'process',
					'limit' => 3
				],
				$queueProcess
			)->getOutput('json'),
			true
		);
		self::assertSame(0, $result['processed']);
	}

	public function testPageNormalizesSearchAndReturnsConsistentMetadata(): void {
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::once())->method('page')->with(
			self::callback(
				function(array $request): bool {
			self::assertSame(1, $request['page']);
			self::assertSame(250, $request['pageSize']);
			self::assertSame('', $request['search']);
			return true;
		}
			)
		)->willReturn(['rows' => [['id' => 'q1', 'subject' => 'Hello', 'status' => 'sent']], 'total' => 1]);
		$result = json_decode(
			$this->display(
				[
					'page' => -10,
					'pageSize' => 999,
					'search' => 'hello'
				],
				$queue
			)->getOutput('json'),
			true
		);
		self::assertSame(1, $result['total']);
		self::assertSame('q1', $result['data'][0]['id']);
		self::assertSame(250, $result['pageSize']);
	}


	public function testQueueRepositoryExceptionIsReturnedAsJsonFailure(): void {
		$queue = $this->createStub(IMessageQueueRepository::class);
		$queue->method('cancel')->willReturnCallback(
			static function(): void {
			throw new \RuntimeException('queue operation failed');
		}
		);
		$result = json_decode(
			$this->display(
				[
					'mode' => 'cancel',
					'id' => 'q1'
				],
				$queue
			)->getOutput('json'),
			true
		);
		self::assertFalse($result['ok']);
		self::assertSame('queue operation failed', $result['error']);
	}

	public function testQueueListAlwaysRunsSearchAndPagingThroughOwner(): void {
		$queue = $this->createStub(IMessageQueueRepository::class);
		$queue->method('page')->willReturn(
			[
				'rows' => [
					['id' => 'a', 'status' => 'queued', 'subject' => 'Example'],
					['id' => 'b', 'status' => 'sent', 'subject' => 'Match']
				],
				'total' => 2
			]
		);
		$result = json_decode(
			$this->display(
				[
					'search' => 'match',
					'pageSize' => 1
				],
				$queue
			)->getOutput('json'),
			true
		);
		self::assertTrue($result['ok']);
		self::assertSame(1, $result['total']);
		self::assertSame('b', $result['data'][0]['id']);
		self::assertSame('match', $result['appliedSearch']);
	}


	public function testExportUsesAuthorizedListAndRejectsUnknownIdsAndFields(): void {
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::never())->method('cancel');
		$queue->expects(self::never())->method('claimNext');
		$queue->method('page')->willReturn(
			[
				'rows' => [
					[
						'id' => 'a',
						'subject' => 'First',
						'last_error' => 'Retry later',
						'message_json' => 'Private'
					],
					['id' => 'b', 'subject' => 'Second']
				],
				'total' => 2
			]
		);
		$data = [
			'mode' => 'export',
			'format' => 'json',
			'scope' => 'selected',
			'fields' => ['id', 'last_error'],
			'ids' => ['a', 'b'],
			'search' => 'no visible match'
		];
		$result = json_decode($this->display($data, $queue)->getOutput('json'), true);
		self::assertTrue($result['ok']);
		$rows = json_decode($result['content'], true)['rows'];
		self::assertSame(['a', 'b'], array_column($rows, 'id'));
		self::assertSame('Retry later', $rows[0]['last_error']);
		self::assertSame(['id', 'last_error'], array_keys($rows[0]));
		self::assertFalse(
			json_decode(
				$this->display(
					array_replace(
						$data,
						['ids' => ['absent']]
					),
					$queue
				)->getOutput('json'),
				true
			)['ok']
		);
		self::assertFalse(
			json_decode(
				$this->display(
					array_replace(
						$data,
						['fields' => ['message_json']]
					),
					$queue
				)->getOutput('json'),
				true
			)['ok']
		);
		$filtered = json_decode(
			$this->display(
				array_replace(
					$data,
					[
						'scope' => 'filtered',
						'search' => 'First'
					]
				),
				$queue
			)->getOutput('json'),
			true
		);
		self::assertTrue($filtered['ok']);
		self::assertSame(['a'], array_column(json_decode($filtered['content'], true)['rows'], 'id'));
		$csv = json_decode(
			$this->display(
				array_replace(
					$data,
					[
						'format' => 'csv',
						'scope' => 'all',
						'fields' => [
							'id',
							'subject'
						]
					]
				),
				$queue
			)->getOutput('json'),
			true
		);
		self::assertTrue($csv['ok']);
		self::assertStringContainsString('a,First', $csv['content']);
		self::assertStringContainsString('b,Second', $csv['content']);
	}

	public function testExportDenialAndWrongRequestMethodDoNotReadRows(): void {
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::never())->method('page');
		$data = ['mode' => 'export', 'format' => 'json', 'scope' => 'all', 'fields' => ['id']];
		try {
			self::assertSame('', $this->display($data, $queue, false)->getOutput('json'));
			self::assertSame(403, http_response_code());
		} finally { http_response_code(200); }
		self::assertFalse(
			json_decode(
				$this->display(
					$data,
					$queue,
					true,
					'GET'
				)->getOutput('json'),
				true
			)['ok']
		);
	}

}
