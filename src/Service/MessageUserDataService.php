<?php declare(strict_types=1);

namespace Base3\MessageHub\Service;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageUserDataService;

final class MessageUserDataService implements IMessageUserDataService {

	public function __construct(
		private readonly IDatabase $database,
		private readonly NotificationPreferences $preferences,
		private readonly DatabaseMessageInbox $inbox,
		private readonly IMessageDeliveryRepository $deliveries,
		private readonly IMessageQueueRepository $queue
	) {}

	public function eraseUser(int|string $userId): void {
		$userId = (string)$userId;
		$key = $this->preferences->ownerKey($userId);
		$this->database->connect();
		$this->database->beginTransaction();
		try {
			$this->inbox->eraseForOwner($key);
			$this->deliveries->eraseForOwner($key);
			$this->queue->eraseForOwner($key);
			$this->database->commit();
		} catch (\Throwable $error) {
			$this->database->rollback();
			throw $error;
		}
		// SettingsStore can use a separate backend. Erase it after committing
		// operational data; a failed account deletion must be retried by the host.
		$this->preferences->eraseUser($userId);
	}
}
