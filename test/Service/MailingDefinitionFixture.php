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

namespace Base3\MessageHub\Test\Service;

use Base3\MessagingFoundation\Base\AbstractMailingDefinition;

final class MailingDefinitionFixture extends AbstractMailingDefinition {

	public static function getName(): string {
		return 'audiencetestmailing';
	}

	public static function getId(): string {
		return 'audiencetestmailing';
	}

	public function getLabel(): string {
		return 'Test';
	}

	public function getDescription(): string {
		return '';
	}

	public function getDefaultVariants(): array {
		return [];
	}

	public function getPlaceholders(): array {
		return [];
	}

	public function generate(
		array $configuration,
		\Base3\CoreFoundation\Usermanager\User $recipient,
		\Base3\MessagingFoundation\Dto\MailingExecutionContext $context
	): \Base3\MessagingFoundation\Dto\MailingContent {
		return new \Base3\MessagingFoundation\Dto\MailingContent([]);
	}
}
