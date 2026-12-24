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

namespace Base3\MessageHub\Repository;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessageHub\SettingsTab\MessengerSettingsTab;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Api\IUnreadMessageCount;
use RuntimeException;

final class DatabaseMessageInbox implements IUnreadMessageCount {

	use DatabaseRepositoryTrait;

	public function __construct(
		private readonly IDatabase $database,
		private readonly NotificationPreferences $preferences
	) {}

	private function scope(): string {
		$user = $this->preferences->current(MessengerSettingsTab::getName());
		$this->database->connect();
		return 'owner_key=' . $this->quote($this->preferences->owner($user));
	}

	private function check(): void {
		if ($this->database->isError()) throw new RuntimeException('Inbox operation failed.');
	}

	public function receive(Message $message): void {
		$meta = $message->getMetadata();
		$id = $meta['queue_id'] ?? '';
		if (!is_string($id) || $id === '' || !$this->preferences->stillAllowed($message, 'inapp')
			|| $message->getAttachments() !== []) {
			throw new RuntimeException('Unsupported inbox delivery.');
		}
		$this->database->connect();
		$values = [
			$id,
			$meta['notification_user']['owner'],
			$message->getTypeName(),
			$message->getSubject(),
			$message->getBodyText() !== '' ? $message->getBodyText() : strip_tags($message->getBodyHtml()),
			$this->now()
		];
		$this->database->nonQuery(
			'INSERT INTO base3_messaging_inbox (queue_id, owner_key, type_name, subject, body_text, received_at) VALUES ('
			. implode(
				',',
				array_map(
					$this->quote(...),
					$values
				)
			) . ') ON DUPLICATE KEY UPDATE queue_id=queue_id'
		);
		$this->check();
	}

	/**
	 * Read a bounded page for an already verified native account owner.
	 * @param string $ownerKey Exact authority-scoped key from NotificationPreferences
	 * @param string $after Exclusive last record identifier, empty for first page
	 * @param int $limit Maximum number of records, 1 to 101
	 * @return list<array<string,mixed>> Owner records ordered by identifier
	 * @throws \Throwable On invalid scope or storage failure; no mutation
	 */
	public function privacyPage(string $ownerKey, string $after, int $limit): array {
		if (!preg_match('/^[a-f0-9]{64}$/D', $ownerKey) || $limit < 1 || $limit > 101) {
			throw new \InvalidArgumentException('Invalid messaging privacy page.');
		}
		$this->database->connect();
		$where = 'owner_key=' . $this->quote($ownerKey);
		$rows = $this->database->multiQuery(
			'SELECT queue_id, type_name, subject, body_text, received_at, read_at, archived FROM base3_messaging_inbox WHERE '
			. $where . ' AND queue_id>' . $this->quote($after) . ' ORDER BY queue_id ASC LIMIT ' . $limit
		);
		if ($this->database->isError()) {
			throw new \RuntimeException('Messaging privacy read failed.');
		}
		return $rows;
	}

	/**
	 * Called by the account erasure operation, not by a user-facing action.
	 */
	public function eraseForOwner(string $ownerKey): void {
		$this->database->connect();
		$this->database->nonQuery('DELETE FROM base3_messaging_inbox WHERE owner_key=' . $this->quote($ownerKey));
		$this->check();
	}

	public function unread(): int {
		$count = $this->database->scalarQuery(
			'SELECT COUNT(*) FROM base3_messaging_inbox WHERE '
			. $this->scope() . ' AND archived=0 AND read_at IS NULL'
		);
		$this->check();
		return (int)$count;
	}

	public function page(array $request): array {
		$where = $this->scope();
		$folder = $request['filters']['folder'] ?? '';
		if (isset($request['ids'])) {
			$where .= ' AND queue_id IN (' . implode(
				',',
				array_map(
					$this->quote(...),
					$request['ids']
				)
			) . ')';
		}
		if (empty($request['allFolders'])) $where .= $folder === 'archive' ? ' AND archived=1' : ' AND archived=0';
		if ($folder === 'unread') $where .= ' AND read_at IS NULL';
		foreach (['type_name', 'received_at'] as $field) {
			$value = trim((string)($request['filters'][$field] ?? ''));
			if ($value !== '') $where .= ' AND LOCATE(' . $this->quote($value) . ', ' . $field . ')>0';
		}
		if ($request['search'] !== '') {
			$where .= ' AND LOCATE(' . $this->quote($request['search']) . ", CONCAT_WS(' ',subject,type_name,body_text))>0";
		}
		$total = $this->database->scalarQuery('SELECT COUNT(*) FROM base3_messaging_inbox WHERE ' . $where);
		$this->check();
		[$page, $limit, $offset] = $this->normalizePage($request);
		$sort = $request['sort'][0] ?? [];
		$key = in_array(
			$sort['key'] ?? '',
			[
				'received_at',
				'type_name',
				'subject',
				'read_at'
			],
			true
		) ? $sort['key'] : 'received_at';
		$direction = ($sort['dir'] ?? '') === 'asc' ? ' ASC' : ' DESC';
		$rows = $this->database->multiQuery(
			'SELECT queue_id AS id,type_name,subject,received_at,read_at,archived FROM base3_messaging_inbox WHERE '
			. $where . ' ORDER BY ' . $key . $direction . ', queue_id DESC LIMIT ' . $offset . ', ' . $limit
		);
		$this->check();
		return ['total' => (int)$total, 'rows' => $rows];
	}

	public function detail(string $id): array {
		$row = $this->database->singleQuery(
			'SELECT subject,body_text FROM base3_messaging_inbox WHERE '
			. $this->scope() . ' AND queue_id=' . $this->quote($id)
		);
		$this->check();
		if (!$row) throw new RuntimeException('Message unavailable.');
		return $row;
	}

	/**
	 * Delete precisely one inbox copy for a verified owner. Never deletes the
	 * underlying source document or an unrelated recipient's inbox.
	 * @param string $ownerKey Exact key from NotificationPreferences
	 * @param string $id Queue identifier of the inbox copy
	 * @return bool Whether a row was removed; absent is a safe no-op
	 * @throws \Throwable On invalid input or database failure
	 */
	public function deleteForOwner(string $ownerKey, string $id): bool {
		if (!preg_match('/^[a-f0-9]{64}$/D', $ownerKey) || $id === '' || strlen($id) > 80) {
			throw new \InvalidArgumentException('Invalid inbox erasure scope.');
		}
		$this->database->connect();
		return $this->deleteWhere('owner_key=' . $this->quote($ownerKey) . ' AND queue_id=' . $this->quote($id));
	}

	private function deleteWhere(string $where): bool {
		$this->database->nonQuery('DELETE FROM base3_messaging_inbox WHERE ' . $where);
		$this->check();
		return $this->database->affectedRows() > 0;
	}

	public function change(string $mode, string $id): void {
		$where = $this->scope();
		if ($mode !== 'read_all') {
			if ($id === '') throw new RuntimeException('Missing message.');
			$where .= ' AND queue_id=' . $this->quote($id);
		} else {
			$where .= ' AND archived=0 AND read_at IS NULL';
		}
		if ($mode === 'delete') {
			$this->deleteWhere($where);
			return;
		}
		$sql = match ($mode) {
			'read', 'read_all' => 'UPDATE base3_messaging_inbox SET read_at=COALESCE(read_at,' . $this->quote($this->now()) . ')',
			'unread' => 'UPDATE base3_messaging_inbox SET read_at=NULL',
			'archive' => 'UPDATE base3_messaging_inbox SET archived=1',
			'restore' => 'UPDATE base3_messaging_inbox SET archived=0',
			default => throw new RuntimeException('Unknown inbox action.')
		};
		$this->database->nonQuery($sql . ' WHERE ' . $where);
		$this->check();
	}
}
