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

namespace Base3\MessageHub;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IPlugin;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageQueueService;
use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IUnreadMessageCount;
use Base3\MessagingFoundation\Api\IMessageUserDataService;
use Base3\MessageHub\Service\MessageUserDataService;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MessagingFoundation\Api\IMessageVariantRepository;
use Base3\MessageHub\Repository\DatabaseMessageDeliveryRepository;
use Base3\MessageHub\Repository\DatabaseMessageQueueRepository;
use Base3\MessageHub\Repository\SettingsMessageTemplateRepository;
use Base3\MessageHub\Repository\SettingsMessageVariantRepository;
use Base3\MessageHub\Service\MessageDeliveryService;
use Base3\MessageHub\Service\MessageFilterOptionService;
use Base3\MessageHub\Service\MessageIdGenerator;
use Base3\MessageHub\Service\MessageQueueService;
use Base3\MessageHub\Service\MessageRenderer;
use Base3\MessageHub\Service\MessageService;
use Base3\MessageHub\Service\MessageTransportRegistry;
use Base3\MessageHub\Service\MessageConfiguration;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessageHub\Repository\DatabaseMessageInbox;

final class MessageHubPlugin implements IPlugin {

	public function __construct(
		private readonly IContainer $container
	) {}

	public static function getName(): string {
		return 'messagehubplugin';
	}

	public function init() {
		$this->container
			->set(self::getName(), $this, IContainer::SHARED)
			->set(
				IMessageIdGenerator::class,
				fn() => new MessageIdGenerator(),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				MessageFilterOptionService::class,
				fn($c) => new MessageFilterOptionService(
					$c->get(IDatabase::class),
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				MessageConfiguration::class,
				fn($c) => new MessageConfiguration(
					$c->get(IClassMap::class),
					$c->get(ISettingsStore::class),
					$c->get(FixedSettingsDefinitionAvailability::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageTemplateRepository::class,
				fn($c) => new SettingsMessageTemplateRepository(
					$c->get(MessageConfiguration::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageVariantRepository::class,
				fn($c) => new SettingsMessageVariantRepository(
					$c->get(MessageConfiguration::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageQueueRepository::class,
				fn($c) => new DatabaseMessageQueueRepository(
					$c->get(IDatabase::class),
					$c->get(IMessageIdGenerator::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageDeliveryRepository::class,
				fn($c) => new DatabaseMessageDeliveryRepository(
					$c->get(IDatabase::class),
					$c->get(IMessageIdGenerator::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageRenderer::class,
				fn($c) => new MessageRenderer(
					$c->get(IMessageTemplateRepository::class),
					$c->get(IMessageVariantRepository::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageTransportRegistry::class,
				fn($c) => new MessageTransportRegistry(
					$c->get(IClassMap::class),
					$c->get(ISettingsStore::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				\Base3\MessageHub\Service\MailingConfiguration::class,
				fn($c) => new \Base3\MessageHub\Service\MailingConfiguration(
					$c->get(IClassMap::class),
					$c->get(ISettingsStore::class),
					$c->get(FixedSettingsDefinitionAvailability::class),
					$c->get(\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				NotificationPreferences::class,
				fn($c) => new NotificationPreferences(
					$c->get(IUsermanager::class),
					$c->get(IAuthorizationService::class),
					$c->get(ISettingsStore::class),
					$c->get(IMessageTemplateRepository::class),
					$c->get(IMessageTransportRegistry::class),
					$c->get(\Base3\MessageHub\Service\MailingConfiguration::class),
					$c->get(\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				\Base3\MessageHub\Service\MailingRecipients::class,
				fn($c) => new \Base3\MessageHub\Service\MailingRecipients(
					$c->get(IUsermanager::class),
					$c->get(\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class),
					$c->get(NotificationPreferences::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				\Base3\MessageHub\Service\MailingService::class,
				fn($c) => new \Base3\MessageHub\Service\MailingService(
					$c->get(IMessageRenderer::class),
					$c->get(IMessageService::class),
					$c->get(IAuthorizationService::class),
					$c->get(\Base3\MessageHub\Service\MailingRecipients::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				DatabaseMessageInbox::class,
				fn($c) => new DatabaseMessageInbox(
					$c->get(IDatabase::class),
					$c->get(NotificationPreferences::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IUnreadMessageCount::class,
				DatabaseMessageInbox::class,
				IContainer::ALIAS | IContainer::NOOVERWRITE
			)
			->set(
				IMessageUserDataService::class,
				fn($c) => new MessageUserDataService(
					$c->get(IDatabase::class),
					$c->get(NotificationPreferences::class),
					$c->get(DatabaseMessageInbox::class),
					$c->get(IMessageDeliveryRepository::class),
					$c->get(IMessageQueueRepository::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				MessageDeliveryService::class,
				fn($c) => new MessageDeliveryService(
					$c->get(NotificationPreferences::class),
					$c->get(IClassMap::class),
					$c->get(IMessageTransportRegistry::class),
					$c->get(IMessageDeliveryRepository::class),
					$c->get(IMessageQueueRepository::class),
					$c->get(IEventManager::class),
					$c->get(ILogger::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageQueueService::class,
				fn($c) => new MessageQueueService(
					$c->get(IMessageQueueRepository::class),
					$c->get(IEventManager::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			)
			->set(
				IMessageService::class,
				fn($c) => new MessageService(
					$c->get(NotificationPreferences::class),
					$c->get(IMessageQueueService::class),
					$c->get(MessageDeliveryService::class),
					$c->get(IMessageTransportRegistry::class)
				),
				IContainer::SHARED | IContainer::NOOVERWRITE
			);
	}
}
