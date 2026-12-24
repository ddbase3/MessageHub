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

use Base3\MessageHub\Service\MessageSerializer;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageAddress;
use Base3\MessagingFoundation\Dto\MessageAttachment;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MessagePrivacyProjectionTest extends TestCase {

	public function testProjectionOmitsPathAndArbitraryMetadata(): void {
		$key = str_repeat('a', 64);
		$message = new Message(
			'test',
			'Subject',
			'Body',
			'',
			[new MessageAddress('to', 'owner@example.test')],
			[new MessageAttachment('/private/document', 'document.pdf', 'application/pdf')],
			metadata: ['notification_user' => ['id' => '42', 'owner' => $key], 'token' => 'do-not-export']
		);
		$record = (new MessageSerializer())->privacyProjection($message, $key, '42');
		self::assertSame('Body', $record['body_text']);
		self::assertSame('document.pdf', $record['attachments'][0]['name']);
		$json = json_encode($record, JSON_THROW_ON_ERROR);
		self::assertStringNotContainsString('/private/document', $json);
		self::assertStringNotContainsString('do-not-export', $json);
	}

	public function testMismatchedRecipientIdentityIsRejected(): void {
		$key = str_repeat('a', 64);
		$message = new Message(
			'test',
			'Subject',
			'Body',
			'',
			[new MessageAddress('to', 'other@example.test')],
			metadata: ['notification_user' => ['id' => 'other', 'owner' => $key]]
		);
		$this->expectException(RuntimeException::class);
		(new MessageSerializer())->privacyProjection($message, $key, '42');
	}
}
