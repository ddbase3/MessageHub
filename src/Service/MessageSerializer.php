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

use Base3\MessagingFoundation\Dto\Message;
use RuntimeException;

final class MessageSerializer {

	public function encode(Message $message): string {
		$json = json_encode($message->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		if(!is_string($json)) {
			throw new RuntimeException('Message could not be encoded.');
		}

		return $json;
	}

	/**
	 * Project account-addressed communication without internal metadata,
	 * transport responses, local paths or source access references.
	 * @param Message $message Stored message, not client-supplied JSON
	 * @param string $ownerKey Verified recipient owner
	 * @param string $nativeId Exact native account ID
	 * @return array<string,mixed> Rendered communication and attachment descriptors
	 * @throws RuntimeException For contradictory or ambiguous recipient ownership
	 */
	public function privacyProjection(Message $message, string $ownerKey, string $nativeId): array {
		$identity = $message->getMetadata()['notification_user'] ?? null;
		$recipients = $message->getRecipients();
		if (!is_array($identity) || ($identity['owner'] ?? null) !== $ownerKey
			|| ($identity['id'] ?? null) !== $nativeId || count($recipients) !== 1) {
			throw new RuntimeException('Ambiguous personal messaging record.');
		}
		$recipient = $recipients[0];
		return [
			'subject' => $message->getSubject(),
			'body_text' => $message->getBodyText(),
			'body_html' => $message->getBodyHtml(),
			'recipient' => [
				'kind' => $recipient->getType(),
				'address' => $recipient->getAddress(),
				'name' => $recipient->getName()
			],
			'attachments' => array_map(
				static fn($attachment): array => [
					'name' => $attachment->getName(),
					'mime_type' => $attachment->getMimeType(),
					'source' => $attachment->getSource(),
					'inline' => $attachment->isInline()
				],
				$message->getAttachments()
			)
		];
	}

	public function decode(string $json): Message {
		$data = json_decode($json, true);

		if(json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
			throw new RuntimeException('Message JSON could not be decoded: ' . json_last_error_msg());
		}

		return Message::fromArray($data);
	}
}
