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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MessageHub\Service\MessageDeliveryService;
use Base3\MessageHub\Service\MessageSerializer;
use Base3\MessagingFoundation\Api\IMessageAttachmentSource;
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageTransport;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageAttachment;
use Base3\MessagingFoundation\Dto\MessageDeliveryResult;
use Base3\MessagingFoundation\Dto\QueuedMessage;
use PHPUnit\Framework\TestCase;

final class DocumentDeliveryTest extends TestCase {

	use \Base3\MessageHub\Test\Fixture\NotificationFixture;

	public function testTextChannelOnlyResolvesView(): void {
		$this->exercise(false, false);
	}

	public function testFileAndViewSurviveSerialization(): void {
		$this->exercise(true, false);
	}

	public function testFailureAlsoRemovesStagedBytes(): void {
		$this->exercise(true, true);
	}

	private function exercise(bool $files, bool $fail): void {
		$source = $this->createMock(IMessageAttachmentSource::class);
		$source->expects(self::once())->method('viewUrl')->with('v1')->willReturn('https://example.org/?id=1&doc=2');
		$source->expects(self::exactly((int)$files))->method('contents')->with('v1')->willReturn("test\0");
		$map = $this->createMock(IClassMap::class);
		$map->expects(self::once())->method('getInstanceByInterfaceName')->with(
			IMessageAttachmentSource::class,
			'sample'
		)->willReturn($source);
		$transport = $this->createMock(IMessageTransport::class);
		$transport->method('acceptsFiles')->willReturn($files);
		$transport->method('supports')->willReturn(true);
		$path = '';
		$sent = null;
		$bytes = null;
		$transport->expects(self::once())->method('send')->willReturnCallback(
			static function(Message $message) use (&$sent, &$path, &$bytes, $files, $fail): MessageDeliveryResult {
				$sent = $message;
				if ($files) {
					$path = $message->getAttachments()[0]->getPath();
					$bytes = file_get_contents($path);
				}
				if ($fail) {
					throw new \RuntimeException('temporary error');
				}
				return new MessageDeliveryResult(true);
			}
		);
		$registry = $this->createStub(IMessageTransportRegistry::class);
		$registry->method('getTransport')->willReturn($transport);
		$queue = $this->createMock(IMessageQueueRepository::class);
		$queue->expects(self::once())->method($fail ? 'markFailed' : 'markSent');
		$service = new MessageDeliveryService(
			$this->preferences(),
			$map,
			$registry,
			$this->createStub(IMessageDeliveryRepository::class),
			$queue,
			$this->createStub(IEventManager::class),
			$this->createStub(ILogger::class)
		);
		$serializer = new MessageSerializer();
		$message = new Message(
			'sample',
			'Example',
			'Text',
			'<p>Text</p>',
			[],
			[
				new MessageAttachment('', 'A&B.pdf', 'application/pdf', false, '', 'sample', 'v1')
			]
		);
		$service->deliver(
			new QueuedMessage(
				'q',
				$serializer->decode($serializer->encode($message)),
				'test',
				'processing',
				0,
				3
			)
		);
		self::assertInstanceOf(Message::class, $sent);
		self::assertStringContainsString('https://example.org/?id=1&doc=2', $sent->getBodyText());
		self::assertStringContainsString('id=1&amp;doc=2">A&amp;B.pdf', $sent->getBodyHtml());
		self::assertCount((int)$files, $sent->getAttachments());
		if ($files) {
			self::assertSame("test\0", $bytes);
			self::assertFileDoesNotExist($path);
		}
	}
}
