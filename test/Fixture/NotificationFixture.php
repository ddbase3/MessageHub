<?php declare(strict_types=1);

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
