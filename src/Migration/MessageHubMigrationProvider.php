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
		return [
			MessageHubOperationalTables::class,
			MessageHubTemplateImport::class,
			MessageHubInbox::class,
			MessageHubAccountIdentity::class
		];
	}
}
