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
use Base3\MessageHub\Service\MessageSerializer;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\QueuedMessage;

final class DatabaseMessageQueueRepository implements IMessageQueueRepository {

	use DatabaseRepositoryTrait;

	private MessageSerializer $serializer;

	public function __construct(
		private readonly IDatabase $database,
		private readonly IMessageIdGenerator $idGenerator
	) {
		$this->serializer = new MessageSerializer();
	}

	/**
	 * Read a bounded page for an already verified native account owner.
	 * @param string $ownerKey Exact authority-scoped key from NotificationPreferences
	 * @param string $nativeId Verified native recipient ID
	 * @param string $after Exclusive last record identifier, empty for first page
	 * @param int $limit Maximum number of records, 1 to 101
	 * @return list<array<string,mixed>> Owner records ordered by identifier
	 * @throws \Throwable On invalid scope or storage failure; no mutation
	 */
	public function privacyPage(string $ownerKey, string $nativeId, string $after, int $limit): array {
		if (!preg_match('/^[a-f0-9]{64}$/D', $ownerKey) || $limit < 1 || $limit > 101) {
			throw new \InvalidArgumentException('Invalid messaging privacy page.');
		}
		$this->database->connect();
		$where = "BINARY JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.notification_user.owner'))=" . $this->quote($ownerKey);
		$rows = $this->database->multiQuery(
			'SELECT id, type_name, transport_name, status, attempts, priority, not_before, created_at, updated_at, processed_at, message_json FROM base3_messaging_queue WHERE '
			. $where . ' AND id>' . $this->quote($after) . ' ORDER BY id ASC LIMIT ' . $limit
		);
		if ($this->database->isError()) {
			throw new \RuntimeException('Messaging privacy read failed.');
		}
		foreach ($rows as &$row) {
			$message = $this->serializer->decode((string)$row['message_json']);
			unset($row['message_json']);
			$row['message'] = $this->serializer->privacyProjection($message, $ownerKey, $nativeId);
		}
		unset($row);
		return $rows;
	}

	public function eraseForOwner(string $ownerKey): void {
		$this->ensureStorage();
		$this->database->nonQuery("DELETE FROM base3_messaging_queue WHERE JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.notification_user.owner'))=" . $this->quote($ownerKey));
		if ($this->database->isError()) throw new \RuntimeException('Personal queue erasure failed.');
	}

	public function ensureStorage(): void {
		$this->database->connect();
	}

	public function insertBatch(array $messages, int $priority, ?int $notBefore): array {
		if (!$messages) return [];
		$this->database->connect();
		$this->database->beginTransaction();
		try {
			$ids = [];
			foreach ($messages as $name => $message) {
				$ids[$name] = $this->insert($message, $name, $priority, $notBefore);
				if ($this->database->isError()) throw new \RuntimeException('Queue insert failed.');
			}
			$this->database->commit();
			return $ids;
		} catch (\Throwable $error) {
			$this->database->rollback();
			throw $error;
		}
	}

	public function insert(Message $message, string $transportName, int $priority, ?int $notBefore): string {
		$this->ensureStorage();
		$id = $this->idGenerator->createId('que');
		$metadata = $message->getMetadata();
		$mailing = $metadata['mailing'] ?? null;
		$owner = $metadata['notification_user']['owner'] ?? null;
		$idempotent = is_array($mailing) && ($mailing['mode'] ?? null) === 'regular';
		if ($idempotent) {
			if (!is_string($owner) || !preg_match(
				'/^[a-f0-9]{64}$/D',
				$owner
			) || !is_string($mailing['run'] ?? null)
				|| !preg_match(
					'/^[a-f0-9]{32}$/D',
					$mailing['run']
				) || ($mailing['id'] ?? null) !== $message->getTypeName()) {
				throw new \InvalidArgumentException('Invalid mailing queue identity.');
			}
			if ($transportName === '') throw new \InvalidArgumentException('A regular mailing requires an explicit selected transport.');
			// A regular delivery is unique for mailing, run, account and transport.
			// Resolve that identity in the existing queue, retaining already accepted
			// record IDs and their delivery/inbox references.
			$existing = $this->database->multiQuery(
				'SELECT id FROM base3_messaging_queue WHERE type_name=' . $this->quote($mailing['id'])
				. ' AND transport_name=' . $this->quote($transportName)
				. " AND JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.mailing.mode'))='regular'"
				. " AND JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.mailing.id'))=" . $this->quote($mailing['id'])
				. " AND JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.mailing.run'))=" . $this->quote($mailing['run'])
				. " AND JSON_UNQUOTE(JSON_EXTRACT(message_json,'$.metadata.notification_user.owner'))=" . $this->quote($owner)
				. ' LIMIT 2'
			);
			if ($this->database->isError() || count($existing) > 1) throw new \RuntimeException('Mailing queue identity lookup failed.');
			if ($existing) return (string)$existing[0]['id'];
			$id = 'que_m_' . hash(
				'sha256',
				json_encode(
					[
						$mailing['id'],
						$mailing['run'],
						$owner,
						$transportName
					],
					JSON_THROW_ON_ERROR
				)
			);
		}
		$now = $this->now();
		$readyAt = $notBefore !== null ? date('Y-m-d H:i:s', $notBefore) : $now;
		$this->database->nonQuery(
			'INSERT INTO base3_messaging_queue (id, type_name, transport_name, subject, status, priority, attempts, max_attempts, not_before, message_json, created_at, updated_at) VALUES (' . $this->quote($id) . ', ' . $this->quote($message->getTypeName()) . ', ' . $this->quote($transportName) . ', ' . $this->quote($message->getSubject()) . ', ' . $this->quote('queued') . ', ' . (int)$priority . ', 0, 3, ' . $this->quote($readyAt) . ', ' . $this->quote($this->serializer->encode($message)) . ', ' . $this->quote($now) . ', ' . $this->quote($now) . ')' .
			($idempotent ? ' ON DUPLICATE KEY UPDATE id=id' : '')
		);
		if ($this->database->isError()) throw new \RuntimeException('Queue insert failed.');
		return $id;
	}

	public function claimNext(int $limit, int $lockSeconds, ?string $queueId = null): array {
		$this->ensureStorage();
		$limit = max(1, min(100, $limit));
		$now = $this->now();
		$lockedUntil = date('Y-m-d H:i:s', time() + max(60, $lockSeconds));
		$due = "(status='queued' OR status='retry_wait') AND not_before <= " . $this->quote($now);
		$target = $queueId === null ? '' : ' AND id=' . $this->quote($queueId);
		$rows = $this->database->multiQuery(
			'SELECT * FROM base3_messaging_queue WHERE ' . $due . $target
			. ' ORDER BY priority ASC, created_at ASC LIMIT 0, ' . $limit
		);
		$result = [];
		foreach($rows as $row) {
			$id = (string)$row['id'];
			$this->database->nonQuery('UPDATE base3_messaging_queue SET status=\'processing\', locked_until=' . $this->quote($lockedUntil) . ', updated_at=' . $this->quote($now) . ' WHERE id=' . $this->quote($id) . ' AND ' . $due . ' LIMIT 1');
			if ($this->database->isError()) {
				throw new \RuntimeException('Queue claim failed.');
			}
			if ($this->database->affectedRows() !== 1) {
				continue;
			}
			$result[] = $this->fromRow($row, 'processing');
		}
		return $result;
	}

	public function markSent(string $queueId): void {
		$this->ensureStorage();
		$now = $this->now();
		$this->database->nonQuery('UPDATE base3_messaging_queue SET status=\'sent\', processed_at=' . $this->quote($now) . ', updated_at=' . $this->quote($now) . ' WHERE id=' . $this->quote($queueId) . ' LIMIT 1');
	}

	public function markFailed(string $queueId, string $errorMessage, int $retryDelaySeconds): void {
		$this->ensureStorage();
		$row = $this->database->singleQuery('SELECT attempts, max_attempts FROM base3_messaging_queue WHERE id=' . $this->quote($queueId) . ' LIMIT 1');
		$attempts = (int)($row['attempts'] ?? 0) + 1;
		$maxAttempts = (int)($row['max_attempts'] ?? 3);
		$status = $attempts >= $maxAttempts ? 'failed' : 'retry_wait';
		$notBefore = date('Y-m-d H:i:s', time() + max(0, $retryDelaySeconds));
		$now = $this->now();
		$this->database->nonQuery('UPDATE base3_messaging_queue SET status=' . $this->quote($status) . ', attempts=' . $attempts . ', last_error=' . $this->quote($errorMessage) . ', not_before=' . $this->quote($notBefore) . ', locked_until=NULL, updated_at=' . $this->quote($now) . ' WHERE id=' . $this->quote($queueId) . ' LIMIT 1');
	}

	public function cancel(string $queueId): void {
		$this->ensureStorage();
		$this->database->nonQuery('UPDATE base3_messaging_queue SET status=\'cancelled\', updated_at=' . $this->quote($this->now()) . ' WHERE id=' . $this->quote($queueId) . ' LIMIT 1');
	}

	public function page(array $request): array {
		$this->ensureStorage();
		[$page, $pageSize, $offset] = $this->normalizePage($request);
		$where = $this->buildWhere($request);
		$total = (int)($this->database->scalarQuery('SELECT COUNT(*) FROM base3_messaging_queue' . $where) ?? 0);
		$rows = $this->database->multiQuery('SELECT id, type_name, transport_name, subject, status, priority, attempts, max_attempts, not_before, last_error, created_at, updated_at, processed_at FROM base3_messaging_queue' . $where . ' ORDER BY created_at DESC LIMIT ' . $offset . ', ' . $pageSize);
		return ['rows' => array_map(fn(array $row) => $this->adminRow($row), $rows), 'total' => $total];
	}

	private function buildWhere(array $request): string {
		$parts = [];
		$search = $this->readSearch($request);
		$filters = is_array($request['filters'] ?? null) ? $request['filters'] : [];
		if($search !== '') {
			$needle = $this->quote('%' . strtolower($search) . '%');
			$parts[] = '(LOWER(id) LIKE ' . $needle . ' OR LOWER(type_name) LIKE ' . $needle . ' OR LOWER(subject) LIKE ' . $needle . ' OR LOWER(last_error) LIKE ' . $needle . ')';
		}
		foreach(['status', 'transport_name', 'type_name'] as $key) {
			$value = trim((string)($filters[$key] ?? ''));
			if($value !== '') {
				$parts[] = $key . '=' . $this->quote($value);
			}
		}
		return count($parts) > 0 ? ' WHERE ' . implode(' AND ', $parts) : '';
	}

	private function fromRow(array $row, string $status = ''): QueuedMessage {
		$message = $this->serializer->decode((string)$row['message_json']);
		return new QueuedMessage(
			(string)$row['id'],
			$message,
			(string)$row['transport_name'],
			$status !== '' ? $status : (string)$row['status'],
			(int)$row['attempts'],
			(int)$row['max_attempts']
		);
	}

	private function adminRow(array $row): array {
		return [
			'id' => (string)$row['id'],
			'type_name' => (string)$row['type_name'],
			'transport_name' => (string)$row['transport_name'],
			'subject' => (string)$row['subject'],
			'status' => (string)$row['status'],
			'priority' => (int)$row['priority'],
			'attempts' => (int)$row['attempts'],
			'max_attempts' => (int)$row['max_attempts'],
			'not_before' => (string)$row['not_before'],
			'last_error' => (string)($row['last_error'] ?? ''),
			'created_at' => (string)$row['created_at'],
			'updated_at' => (string)$row['updated_at'],
			'processed_at' => (string)($row['processed_at'] ?? '')
		];
	}
}
