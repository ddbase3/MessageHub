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

namespace Base3\MessageHub\Test\Privacy;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\SubjectReference;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Privacy\Dto\PrivacyOperation;
use Base3\CoreFoundation\Privacy\Dto\PrivacyOutcome;
use Base3\CoreFoundation\Privacy\Dto\PrivacyProviderRequest;
use Base3\CoreFoundation\Privacy\Dto\PrivacyRequest;
use Base3\CoreFoundation\Privacy\Dto\PrivacySubject;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MessageHub\Privacy\MessageHubPrivacyProvider;
use Base3\MessagingFoundation\Api\IMessageUserDataService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MessageHubPrivacyProviderTest extends TestCase {

	private function provider(): MessageHubPrivacyProvider {
		$configuration = $this->createStub(IConfiguration::class);
		$configuration->method('getString')->willReturn('instance');
		$authorization = $this->createStub(IAuthorizationService::class);
		$authorization->method('getDefaultAuthority')->willReturn('native');
		return new MessageHubPrivacyProvider(
			$configuration,
			$authorization,
			$this->createStub(ITranslation::class),
			$this->createStub(IMessageUserDataService::class)
		);
	}

	public function testUnverifiedImplementationDoesNotCertifyAccess(): void {
		$actor = new SubjectReference('native', 'user', '42');
		$subject = new PrivacySubject('native', 'instance', $actor);
		$provider = $this->provider();
		self::assertSame([PrivacyOperation::INFORMATION], $provider->getCapabilities($subject));
		$result = $provider->execute(
			new PrivacyProviderRequest(
				new PrivacyRequest('request', $actor, $subject, PrivacyOperation::ACCESS),
				'owner-operation',
				10
			)
		);
		self::assertSame(PrivacyOutcome::UNAVAILABLE, $result->outcome);
	}

	public function testWrongAuthorityIsRejected(): void {
		$this->expectException(RuntimeException::class);
		$this->provider()->getCapabilities(
			new PrivacySubject(
				'other',
				'instance',
				new SubjectReference('other', 'user', '42')
			)
		);
	}
}
