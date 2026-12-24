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

use Base3\MessagingFoundation\Api\IMessageQueueService;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\Message;

final class MessageService implements IMessageService {

	public function __construct(
		private readonly NotificationPreferences $preferences,
		private readonly IMessageQueueService $queueService,
		private readonly MessageDeliveryService $deliveryService,
		private readonly IMessageTransportRegistry $transportRegistry
	) {}

	public function notify(
		Message $message,
		int|string $userId,
		bool $immediate = false,
		?int $notBefore = null
	): array {
		if ($message->getRecipients() !== []) throw new \RuntimeException('Personal messages cannot have explicit addresses.');
		$userId = (string)$userId;
		$user = $this->preferences->recipient($userId);
		$targets = $this->preferences->destinations($user, $message);
		if (!$targets) return [];
		$message = $message->withMetadata(
			[
				'notification_id' => bin2hex(random_bytes(16)),
				'notification_user' => ['id' => $userId, 'owner' => $this->preferences->owner($user)]
			]
		);
		$jobs = [];
		foreach ($targets as $name => $address) {
			$jobs[$name] = $message->withRecipients(
				[
					new \Base3\MessagingFoundation\Dto\MessageAddress(
						$name === 'inapp' ? 'user' : 'to',
						$address,
						(string)$user->name
					)
				]
			);
		}
		$ids = $this->queueService->enqueueBatch($jobs, $immediate ? 1 : 100, $immediate ? time() : $notBefore);
		if ($immediate) {
			foreach ($ids as $id) $this->deliverClaimed($id);
		}
		return $ids;
	}

	public function enqueue(
		Message $message,
		string $transportName = '',
		int $priority = 100,
		?int $notBefore = null
	): string {
		$transportName = $this->selectedTransport($message, $transportName);
		return $this->queueService->enqueue($message, $transportName, $priority, $notBefore);
	}

	public function sendNow(Message $message, string $transportName = ''): string {
		$transportName = $this->selectedTransport($message, $transportName);
		$transportName = $transportName !== '' ? $transportName : $this->transportRegistry->getDefaultTransportName();
		$queueId = $this->queueService->enqueue($message, $transportName, 1, time());
		$this->deliverClaimed($queueId);
		return $queueId;
	}

	private function deliverClaimed(string $queueId): void {
		foreach ($this->queueService->claimNext(1, 300, $queueId) as $claimed) {
			$this->deliveryService->deliver($claimed);
		}
	}

	private function selectedTransport(Message $message, string $explicit): string {
		$selected = $message->getMetadata()['transport_name'] ?? '';
		return $explicit !== '' ? $explicit : (is_string($selected) ? trim($selected) : '');
	}
}
