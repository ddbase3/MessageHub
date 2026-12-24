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

namespace Base3\MessageHub\Test\Fixture;

trait NotificationFixture {

	private function preferences(): \Base3\MessageHub\Service\NotificationPreferences {
		return new \Base3\MessageHub\Service\NotificationPreferences(
			$this->createStub(\Base3\CoreFoundation\Usermanager\Api\IUsermanager::class),
			$this->createStub(\Base3\CoreFoundation\Authorization\Api\IAuthorizationService::class),
			$this->createStub(\Base3\CoreFoundation\Settings\Api\ISettingsStore::class),
			$this->createStub(\Base3\MessagingFoundation\Api\IMessageTemplateRepository::class),
			$this->createStub(\Base3\MessagingFoundation\Api\IMessageTransportRegistry::class)
		);
	}
}
