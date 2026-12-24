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

namespace Base3\MessageHub\Service;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\MessagingFoundation\Api\IMessageAttachmentSource;
use Base3\MessagingFoundation\Api\IMessageTransport;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageAttachment;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\MessageDeliveryResult;
use Base3\MessagingFoundation\Dto\QueuedMessage;
use Base3\MessagingFoundation\Event\MessageFailedEvent;
use Base3\MessagingFoundation\Event\MessageSentEvent;

final class MessageDeliveryService {

	public function __construct(
		private readonly NotificationPreferences $preferences,
		private readonly IClassMap $classMap,
		private readonly IMessageTransportRegistry $transportRegistry,
		private readonly IMessageDeliveryRepository $deliveryRepository,
		private readonly IMessageQueueRepository $queueRepository,
		private readonly IEventManager $eventManager,
		private readonly ILogger $logger
	) {}

	public function deliver(QueuedMessage $queuedMessage): string {
		$message = $queuedMessage->getMessage();
		$deliveryId = $this->deliveryRepository->create($queuedMessage, $message);
		$transportName = $queuedMessage->getTransportName() !== '' ? $queuedMessage->getTransportName() : $this->transportRegistry->getDefaultTransportName();
		if (isset($message->getMetadata()['notification_user']) || $transportName === 'inapp') {
			try {
				$allowed = $this->preferences->stillAllowed($message, $transportName);
			} catch (\Throwable) {
				$result = new MessageDeliveryResult(false, 'Recipient verification failed.');
				$this->deliveryRepository->finish($deliveryId, $result);
				$this->queueRepository->markFailed($queuedMessage->getId(), $result->getMessage(), 300);
				$this->eventManager->fire(
					new MessageFailedEvent(
						$queuedMessage->getId(),
						$deliveryId,
						$result->getMessage()
					)
				);
				return $deliveryId;
			}
			if (!$allowed) {
				$this->queueRepository->cancel($queuedMessage->getId());
				$this->deliveryRepository->finish(
					$deliveryId,
					new MessageDeliveryResult(
						false,
						'Destination withdrawn.'
					)
				);
				return $deliveryId;
			}
			$message = $message->withMetadata(['queue_id' => $queuedMessage->getId()]);
		}
		$transport = $this->transportRegistry->getTransport($transportName);

		if($transport === null) {
			$result = new MessageDeliveryResult(false, 'Message transport not found: ' . $transportName);
			$this->deliveryRepository->finish($deliveryId, $result);
			$this->queueRepository->markFailed($queuedMessage->getId(), $result->getMessage(), 300);
			$this->eventManager->fire(
				new MessageFailedEvent(
					$queuedMessage->getId(),
					$deliveryId,
					$result->getMessage()
				)
			);
			return $deliveryId;
		}

		try {
			$settings = $this->transportRegistry->getTransportSettings($transportName);
			$result = $this->send($transport, $message, $settings);
		} catch(\Throwable $exception) {
			$result = new MessageDeliveryResult(
				false,
				$exception->getMessage(),
				'',
				[
					'exception' => get_class($exception)
				]
			);
		}

		$this->deliveryRepository->finish($deliveryId, $result);

		if($result->isSuccess()) {
			$this->queueRepository->markSent($queuedMessage->getId());
			$this->eventManager->fire(new MessageSentEvent($queuedMessage->getId(), $deliveryId));
			$this->logger->info(
				'Message delivery succeeded',
				[
					'scope' => 'messagehub',
					'queue_id' => $queuedMessage->getId(),
					'delivery_id' => $deliveryId
				]
			);
			return $deliveryId;
		}

		$this->queueRepository->markFailed($queuedMessage->getId(), $result->getMessage(), 300);
		$this->eventManager->fire(
			new MessageFailedEvent(
				$queuedMessage->getId(),
				$deliveryId,
				$result->getMessage()
			)
		);
		$this->logger->warning(
			'Message delivery failed',
			[
				'scope' => 'messagehub',
				'queue_id' => $queuedMessage->getId(),
				'delivery_id' => $deliveryId,
				'error' => $result->getMessage()
			]
		);

		return $deliveryId;
	}

	private function send(IMessageTransport $transport, Message $message, array $settings): MessageDeliveryResult {
		$files = [];
		$temporary = [];
		$text = $message->getBodyText();
		$html = $message->getBodyHtml();
		try {
			foreach ($message->getAttachments() as $attachment) {
				if ($attachment->getSource() === '') {
					$files[] = $attachment;
					continue;
				}
				$source = $this->classMap->getInstanceByInterfaceName(
					IMessageAttachmentSource::class,
					$attachment->getSource()
				);
				if (!$source instanceof IMessageAttachmentSource) {
					throw new \RuntimeException('Document source unavailable.');
				}
				$ref = $attachment->getReference();
				$url = $source->viewUrl($ref, $message);
				if (!filter_var(
					$url,
					FILTER_VALIDATE_URL
				) || parse_url(
					$url,
					PHP_URL_SCHEME
				) !== 'https'
					|| parse_url($url, PHP_URL_USER) !== null || str_contains($url, '\\')) {
					throw new \RuntimeException('Invalid document URL.');
				}
				$name = $attachment->getName();
				if (trim($text) === '' && $html !== '') {
					$text = trim(strip_tags($html));
				}
				$text .= "\n\n" . $name . "\n" . $url;
				if ($html !== '') {
					$html .= '<p><a href="' . htmlspecialchars(
						$url,
						ENT_QUOTES | ENT_SUBSTITUTE,
						'UTF-8'
					)
						. '">' . htmlspecialchars(
							$name,
							ENT_QUOTES | ENT_SUBSTITUTE,
							'UTF-8'
						) . '</a></p>';
				}
				if (!$transport->acceptsFiles()) {
					continue;
				}
				$bytes = $source->contents($ref, $message);
				$path = tempnam(sys_get_temp_dir(), 'mh_');
				if ($path === false) {
					throw new \RuntimeException('Cannot stage document.');
				}
				$temporary[] = $path;
				if (file_put_contents($path, $bytes) !== strlen($bytes)) {
					throw new \RuntimeException('Incomplete document.');
				}
				unset($bytes);
				$files[] = new MessageAttachment($path, $name, $attachment->getMimeType());
			}
			if ($text !== $message->getBodyText()) {
				$message = new Message(
					$message->getTypeName(),
					$message->getSubject(),
					$text,
					$html,
					$message->getRecipients(),
					$files,
					$message->getFromAddress(),
					$message->getFromName(),
					$message->getReplyToAddress(),
					$message->getReplyToName(),
					$message->getMetadata()
				);
				if (!$transport->supports($message, $settings)) {
					throw new \RuntimeException('Document delivery unsupported.');
				}
			}
			return $transport->send($message, $settings);
		} finally {
			foreach ($temporary as $path) {
				if (is_file($path)) {
					unlink($path);
				}
			}
		}
	}

	public function processBatch(int $limit = 20): int {
		$count = 0;
		foreach($this->queueRepository->claimNext($limit, 300) as $queuedMessage) {
			$this->deliver($queuedMessage);
			$count++;
		}

		return $count;
	}
}
