<?php declare(strict_types=1);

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
		$values = [$id, $meta['notification_user']['owner'], $message->getTypeName(), $message->getSubject(),
			$message->getBodyText() !== '' ? $message->getBodyText() : strip_tags($message->getBodyHtml()), $this->now()];
		$this->database->nonQuery('INSERT INTO base3_messaging_inbox (queue_id, owner_key, type_name, subject, body_text, received_at) VALUES ('
			. implode(',', array_map($this->quote(...), $values)) . ') ON DUPLICATE KEY UPDATE queue_id=queue_id');
		$this->check();
	}

	/** Called by the account erasure operation, not by a user-facing action. */
	public function eraseForOwner(string $ownerKey): void {
		$this->database->connect();
		$this->database->nonQuery('DELETE FROM base3_messaging_inbox WHERE owner_key=' . $this->quote($ownerKey));
		$this->check();
	}

	public function unread(): int {
		$count = $this->database->scalarQuery('SELECT COUNT(*) FROM base3_messaging_inbox WHERE '
			. $this->scope() . ' AND archived=0 AND read_at IS NULL');
		$this->check();
		return (int)$count;
	}

	public function page(array $request): array {
		$where = $this->scope();
		$folder = $request['filters']['folder'] ?? '';
		if (isset($request['ids'])) {
			$where .= ' AND queue_id IN (' . implode(',', array_map($this->quote(...), $request['ids'])) . ')';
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
		$key = in_array($sort['key'] ?? '', ['received_at','type_name','subject','read_at'], true) ? $sort['key'] : 'received_at';
		$direction = ($sort['dir'] ?? '') === 'asc' ? ' ASC' : ' DESC';
		$rows = $this->database->multiQuery('SELECT queue_id AS id,type_name,subject,received_at,read_at,archived FROM base3_messaging_inbox WHERE '
			. $where . ' ORDER BY ' . $key . $direction . ', queue_id DESC LIMIT ' . $offset . ', ' . $limit);
		$this->check();
		return ['total' => (int)$total, 'rows' => $rows];
	}

	public function detail(string $id): array {
		$row = $this->database->singleQuery('SELECT subject,body_text FROM base3_messaging_inbox WHERE '
			. $this->scope() . ' AND queue_id=' . $this->quote($id));
		$this->check();
		if (!$row) throw new RuntimeException('Message unavailable.');
		return $row;
	}

	public function change(string $mode, string $id): void {
		$where = $this->scope();
		if ($mode !== 'read_all') {
			if ($id === '') throw new RuntimeException('Missing message.');
			$where .= ' AND queue_id=' . $this->quote($id);
		} else {
			$where .= ' AND archived=0 AND read_at IS NULL';
		}
		$sql = match ($mode) {
			'read', 'read_all' => 'UPDATE base3_messaging_inbox SET read_at=COALESCE(read_at,' . $this->quote($this->now()) . ')',
			'unread' => 'UPDATE base3_messaging_inbox SET read_at=NULL',
			'archive' => 'UPDATE base3_messaging_inbox SET archived=1',
			'restore' => 'UPDATE base3_messaging_inbox SET archived=0',
			'delete' => 'DELETE FROM base3_messaging_inbox',
			default => throw new RuntimeException('Unknown inbox action.')
		};
		$this->database->nonQuery($sql . ' WHERE ' . $where);
		$this->check();
	}
}
