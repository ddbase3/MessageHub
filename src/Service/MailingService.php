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

namespace Base3\MessageHub\Service;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessagingFoundation\Api\IMailingDefinition;
use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Dto\MailingExecutionContext;
use Base3\MessagingFoundation\Dto\Message;

final class MailingService {
	public function __construct(
		private readonly IMessageRenderer $renderer,
		private readonly IMessageService $messages,
		private readonly IAuthorizationService $authorization,
		private readonly MailingRecipients $recipients
	) {}

	/**
	 * @return Message Rendered message without recipients; never queues or sends.
	 */
	public function render(
		IMailingDefinition $definition,
		array $configuration,
		User $recipient,
		string $run,
		int $time,
		string $mode,
		?string $actor = null
	): Message {
		$content = $definition->generate(
			$configuration,
			$recipient,
			new MailingExecutionContext(
				$run,
				$time,
				$mode,
				$this->authorization->getDefaultAuthority(),
				$actor
			)
		);
		return $this->renderer->render($definition::getId(), (string)$recipient->lang, $content->placeholders)
			->withAttachments($content->attachments)
			->withMetadata(['mailing' => ['id' => $definition::getId(), 'run' => $run, 'mode' => $mode]]);
	}

	/**
	 * @return array<string,string> Accepted queue IDs keyed by selected transport; opt-outs produce no entries.
	 */
	public function queue(
		IMailingDefinition $definition,
		array $configuration,
		User $recipient,
		string $run,
		int $time,
		string $mode,
		?string $actor = null
	): array {
		if (!in_array(
			$mode,
			[
				'regular',
				'test'
			],
			true
		)) throw new \InvalidArgumentException('Invalid mailing send mode.');
		if ($this->recipients->reason($definition::getId(), $recipient) !== 'eligible') return [];
		$message = $this->render($definition, $configuration, $recipient, $run, $time, $mode, $actor);
		return $this->messages->notify($message, (string)$recipient->id);
	}
}
