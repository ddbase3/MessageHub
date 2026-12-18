<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

namespace Base3\MessageHub\Migration;

use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;

use Base3\CoreFoundation\Database\Api\IDatabase;

final class MessageHubOperationalTables implements IDatabaseMigration {

	public static function getName(): string { return 'messagehuboperationaltables'; }
	public function getVersion(): string { return '001'; }
	public function getDescription(): string { return 'Create queue and delivery storage'; }

	public function __construct(
		private readonly IDatabase $database
	) {}

	public function up(): void {
		$this->database->connect();

		$this->database->nonQuery("
			CREATE TABLE IF NOT EXISTS base3_messaging_queue (
				id VARCHAR(80) NOT NULL PRIMARY KEY,
				type_name VARCHAR(160) NOT NULL,
				transport_name VARCHAR(80) NOT NULL DEFAULT '',
				subject VARCHAR(255) NOT NULL,
				status VARCHAR(30) NOT NULL DEFAULT 'queued',
				priority INT NOT NULL DEFAULT 100,
				attempts INT NOT NULL DEFAULT 0,
				max_attempts INT NOT NULL DEFAULT 3,
				not_before DATETIME NOT NULL,
				locked_until DATETIME NULL,
				message_json LONGTEXT NOT NULL,
				last_error TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				processed_at DATETIME NULL,
				KEY idx_base3_msg_queue_ready (status, not_before, priority, created_at),
				KEY idx_base3_msg_queue_type (type_name),
				KEY idx_base3_msg_queue_transport (transport_name)
			)
		");
		if ($this->database->isError()) {
			throw new \Base3\CoreFoundation\Migration\Exception\MigrationException('MessageHub table creation failed.');
		}

		$this->database->nonQuery("
			CREATE TABLE IF NOT EXISTS base3_messaging_deliveries (
				id VARCHAR(80) NOT NULL PRIMARY KEY,
				queue_id VARCHAR(80) NOT NULL DEFAULT '',
				type_name VARCHAR(160) NOT NULL,
				transport_name VARCHAR(80) NOT NULL DEFAULT '',
				subject VARCHAR(255) NOT NULL,
				status VARCHAR(30) NOT NULL DEFAULT 'processing',
				attempts INT NOT NULL DEFAULT 0,
				message_json LONGTEXT NOT NULL,
				error_message TEXT NULL,
				result_json LONGTEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				sent_at DATETIME NULL,
				KEY idx_base3_msg_del_status (status, created_at),
				KEY idx_base3_msg_del_queue (queue_id),
				KEY idx_base3_msg_del_type (type_name)
			)
		");
		if ($this->database->isError()) {
			throw new \Base3\CoreFoundation\Migration\Exception\MigrationException('MessageHub table creation failed.');
		}

		$this->database->nonQuery("
			CREATE TABLE IF NOT EXISTS base3_messaging_recipients (
				id VARCHAR(80) NOT NULL PRIMARY KEY,
				delivery_id VARCHAR(80) NOT NULL,
				kind VARCHAR(10) NOT NULL DEFAULT 'to',
				address VARCHAR(255) NOT NULL,
				label VARCHAR(255) NOT NULL DEFAULT '',
				KEY idx_base3_msg_rcp_delivery (delivery_id),
				KEY idx_base3_msg_rcp_address (address)
			)
		");
		if ($this->database->isError()) {
			throw new \Base3\CoreFoundation\Migration\Exception\MigrationException('MessageHub table creation failed.');
		}

		$this->database->nonQuery("
			CREATE TABLE IF NOT EXISTS base3_messaging_attachments (
				id VARCHAR(80) NOT NULL PRIMARY KEY,
				delivery_id VARCHAR(80) NOT NULL,
				path TEXT NOT NULL,
				filename VARCHAR(255) NOT NULL DEFAULT '',
				mime_type VARCHAR(160) NOT NULL DEFAULT '',
				inline_flag TINYINT(1) NOT NULL DEFAULT 0,
				content_id VARCHAR(160) NOT NULL DEFAULT '',
				KEY idx_base3_msg_att_delivery (delivery_id)
			)
		");
		if ($this->database->isError()) {
			throw new \Base3\CoreFoundation\Migration\Exception\MigrationException('MessageHub table creation failed.');
		}

	}
}
