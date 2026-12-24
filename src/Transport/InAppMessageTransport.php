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

namespace Base3\MessageHub\Transport;

use Base3\CoreFoundation\ConfigValue\Api\IConfigValueResolver;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Transport\Support\AbstractMessageTransport;
use Base3\MessagingFoundation\Api\IMessageTransport;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageDeliveryResult;

final class InAppMessageTransport extends AbstractMessageTransport implements IMessageTransport {

	public function __construct(
		IConfigValueResolver $resolver,
		ILogger $logger,
		private readonly ITranslation $translation,
		private readonly DatabaseMessageInbox $inbox
	) {
		parent::__construct($resolver, $logger);
	}

	public static function getName(): string { return 'inapp'; }
	public function personalDestination(): string { return 'user'; }
	public function getLabel(): string { return $this->translation->translate(
		'Settings',
		'messengersettingstab',
		'label'
	); }
	public function getSettingsSummary(array $settings = []): string { return $this->getLabel(); }

	public function getSchema(): array {
		return ['type' => 'object', 'properties' => ['enabled' => ['type' => 'boolean', 'default' => false]]];
	}

	public function supports(Message $message, array $settings = []): bool {
		return $this->isEnabled($settings) && count($message->getRecipients()) === 1
			&& $message->getRecipients()[0]->getType() === 'user' && $message->getAttachments() === [];
	}

	public function send(Message $message, array $settings = []): MessageDeliveryResult {
		if (!$this->supports($message, $settings)) return $this->failure('Invalid inbox delivery.');
		$this->inbox->receive($message);
		return new MessageDeliveryResult(true);
	}
}
