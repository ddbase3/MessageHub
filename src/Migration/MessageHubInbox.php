<?php declare(strict_types=1);

namespace Base3\MessageHub\Migration;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;

final class MessageHubInbox implements IDatabaseMigration {

	public function __construct(private readonly IDatabase $database) {}

	public static function getName(): string { return 'messagehubinbox'; }
	public function getVersion(): string { return '003'; }
	public function getDescription(): string { return 'Create personal inbox with unique delivery identifiers'; }

	public function up(): void {
		$this->database->connect();
		$this->database->nonQuery("CREATE TABLE IF NOT EXISTS base3_messaging_inbox (
			queue_id VARCHAR(80) NOT NULL PRIMARY KEY,
			owner_key CHAR(64) NOT NULL,
			type_name VARCHAR(160) NOT NULL,
			subject VARCHAR(255) NOT NULL,
			body_text LONGTEXT NOT NULL,
			received_at DATETIME NOT NULL,
			read_at DATETIME NULL,
			archived TINYINT(1) NOT NULL DEFAULT 0,
			KEY idx_mh_owner (owner_key, archived, received_at, queue_id),
			KEY idx_mh_unread (owner_key, archived, read_at)
		)");
	}
}
