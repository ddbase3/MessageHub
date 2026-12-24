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

namespace Base3\MessageHub\Check;

use Base3\CoreFoundation\Api\ICheck;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;

final class MessageHubCheck implements ICheck {

	public function __construct(
		private readonly \Base3\CoreFoundation\Database\Api\IDatabase $database,
		private readonly IMessageTransportRegistry $transportRegistry
	) {}

	public static function getName(): string { return 'messagehubcheck'; }

	public function checkDependencies() {
		$this->database->connect();
		foreach (['queue', 'deliveries', 'recipients', 'attachments'] as $table) {
			$this->database->singleQuery('SELECT 1 FROM base3_messaging_' . $table . ' LIMIT 1');
			if ($this->database->isError()) {
				throw new \RuntimeException('Missing MessageHub migration.');
			}
		}
		return [
			'messagehub_tables' => 'Ok',
			'messagehub_transports' => implode(', ', array_keys($this->transportRegistry->getTransports()))
		];
	}
}
