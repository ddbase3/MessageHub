<?php declare(strict_types=1);

namespace Base3\MessageHub\Migration;

use Base3\CoreFoundation\Migration\Api\IDatabaseMigrationProvider;
use Base3\MessageHub\Repository\DatabaseMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;

final class MessageHubMigrationProvider implements IDatabaseMigrationProvider {

	public function __construct(private readonly IMessageQueueRepository $queue) {}

	public static function getName(): string { return 'messagehubmigrationprovider'; }

	public function isActive(): bool {
		return $this->queue instanceof DatabaseMessageQueueRepository;
	}

	public function getMigrations(): array {
		return [MessageHubOperationalTables::class, MessageHubTemplateImport::class, MessageHubInbox::class, MessageHubAccountIdentity::class];
	}
}
