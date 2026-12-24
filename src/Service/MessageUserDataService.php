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

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Repository\DatabaseMessageDeliveryRepository;
use Base3\MessageHub\Repository\DatabaseMessageQueueRepository;
use RuntimeException;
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

	/**
	 * Export only owner-addressed data from the selected MessageHub repositories.
	 * @param string $id Exact verified native user ID
	 * @param string $dataset Owner-local dataset identifier
	 * @param string $after Exclusive cursor
	 * @param int $limit Maximum records, 1 to 101
	 * @return array<string,array<string,mixed>> Ordered cursor-keyed records
	 * @throws \Throwable If the selected implementation cannot provide coverage
	 */
	public function privacyPage(string $id, string $dataset, string $after, int $limit): array {
		if ($limit < 1 || $limit > 101) {
			throw new \InvalidArgumentException('Invalid privacy batch limit.');
		}
		$key = $this->preferences->ownerKey($id);
		if ($dataset === 'preferences' || $dataset === 'choices') {
			$records = $this->preferences->privacyRecords($id);
			if ($dataset === 'choices') {
				$records = array_filter(
					$records,
					static fn(array $record): bool => $record['kind'] === 'notification_choice'
				);
			}
			return array_slice(
				array_filter(
					$records,
					static fn(string $cursor): bool => strcmp(
						$cursor,
						$after
					) > 0,
					ARRAY_FILTER_USE_KEY
				),
				0,
				$limit,
				true
			);
		}
		if (!$this->queue instanceof DatabaseMessageQueueRepository || !$this->deliveries instanceof DatabaseMessageDeliveryRepository) {
			throw new RuntimeException('Selected messaging repository has no verified privacy projection.');
		}
		$rows = match ($dataset) {
			'inbox' => $this->inbox->privacyPage($key, $after, $limit),
			'queue' => $this->queue->privacyPage($key, $id, $after, $limit),
			'delivery' => $this->deliveries->privacyPage($key, $id, $after, $limit),
			default => throw new RuntimeException('Unknown messaging dataset.')
		};
		$records = [];
		foreach ($rows as $row) {
			$cursor = (string)($dataset === 'inbox' ? $row['queue_id'] : $row['id']);
			$records[$cursor] = ['kind' => $dataset] + $row;
		}
		return $records;
	}

	/**
	 * Change an approved notification choice for a previously verified subject.
	 * @param string $id Exact native account ID
	 * @param string $templateId Existing global notification template
	 * @param array $channels Explicit choices, empty to opt out
	 * @return void
	 * @throws \Throwable If the account, template or selection is invalid
	 */
	public function changeChoice(string $id, string $templateId, array $channels): void {
		$this->preferences->saveForOwner($id, $templateId, $channels);
	}

	/**
	 * Erase only a specifically approved inbox copy.
	 * @param string $id Verified native account ID
	 * @param string $queueId Exact inbox record identifier
	 * @return bool Whether a row was removed
	 * @throws \Throwable On storage failure
	 */
	public function eraseInboxCopy(string $id, string $queueId): bool {
		return $this->inbox->deleteForOwner($this->preferences->ownerKey($id), $queueId);
	}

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
