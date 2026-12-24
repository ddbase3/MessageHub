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

namespace Base3\MessageHub\Test;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MessageHub\MessageHubPlugin;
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
use Base3\MessagingFoundation\Api\IMessageDeliveryRepository;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageQueueRepository;
use Base3\MessagingFoundation\Api\IMessageQueueService;
use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Api\IMessageVariantRepository;
use PHPUnit\Framework\TestCase;

final class MessageHubFactoryCoverageTest extends TestCase {

	public function testEveryRegisteredFactoryConstructsItsOwnedServiceWithFrameworkContracts(): void {
		$definitions = [];
		$services = [
			\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class => $this->createStub(\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class),
			\Base3\CoreFoundation\Usermanager\Api\IUsermanager::class => $this->createStub(\Base3\CoreFoundation\Usermanager\Api\IUsermanager::class),
			\Base3\CoreFoundation\Authorization\Api\IAuthorizationService::class => $this->createStub(\Base3\CoreFoundation\Authorization\Api\IAuthorizationService::class),
			\Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability::class => new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability(),
			IDatabase::class => $this->createStub(IDatabase::class),
			IClassMap::class => $this->createStub(IClassMap::class),
			ISettingsStore::class => $this->createStub(ISettingsStore::class),
			IEventManager::class => $this->createStub(IEventManager::class),
			ILogger::class => $this->createStub(ILogger::class)
		];
		$container = $this->createMock(IContainer::class);
		$container->expects(self::exactly(20))->method('set')->willReturnCallback(
			static function(
				string $key,
				mixed $definition,
				int $flags
			) use (&$definitions, $container): IContainer {
				$definitions[$key] = $definition;
				if ($key === \Base3\MessagingFoundation\Api\IUnreadMessageCount::class) {
					self::assertSame(IContainer::ALIAS | IContainer::NOOVERWRITE, $flags);
					self::assertSame(
						\Base3\MessageHub\Repository\DatabaseMessageInbox::class,
						$definition
					);
					return $container;
				}
				self::assertSame(
					IContainer::SHARED | ($key === MessageHubPlugin::getName() ? 0 : IContainer::NOOVERWRITE),
					$flags
				);
				return $container;
			}
		);
		$container->method('get')->willReturnCallback(
			static function(string $key) use (&$services): mixed {
			self::assertArrayHasKey($key, $services);
			return $services[$key];
		}
		);

		$plugin = new MessageHubPlugin($container);
		$plugin->init();
		self::assertSame($plugin, $definitions[MessageHubPlugin::getName()]);

		$expected = [
			MessageConfiguration::class => MessageConfiguration::class,
			IMessageIdGenerator::class => MessageIdGenerator::class,
			MessageFilterOptionService::class => MessageFilterOptionService::class,
			IMessageTemplateRepository::class => SettingsMessageTemplateRepository::class,
			IMessageVariantRepository::class => SettingsMessageVariantRepository::class,
			IMessageQueueRepository::class => DatabaseMessageQueueRepository::class,
			IMessageDeliveryRepository::class => DatabaseMessageDeliveryRepository::class,
			IMessageRenderer::class => MessageRenderer::class,
			IMessageTransportRegistry::class => MessageTransportRegistry::class,
			\Base3\MessageHub\Service\MailingConfiguration::class => \Base3\MessageHub\Service\MailingConfiguration::class,
			\Base3\MessageHub\Service\NotificationPreferences::class => \Base3\MessageHub\Service\NotificationPreferences::class,
			\Base3\MessageHub\Repository\DatabaseMessageInbox::class => \Base3\MessageHub\Repository\DatabaseMessageInbox::class,
			\Base3\MessagingFoundation\Api\IMessageUserDataService::class => \Base3\MessageHub\Service\MessageUserDataService::class,
			MessageDeliveryService::class => MessageDeliveryService::class,
			IMessageQueueService::class => MessageQueueService::class,
			IMessageService::class => MessageService::class,
			\Base3\MessageHub\Service\MailingRecipients::class => \Base3\MessageHub\Service\MailingRecipients::class,
			\Base3\MessageHub\Service\MailingService::class => \Base3\MessageHub\Service\MailingService::class
		];
		foreach($expected as $key => $class) {
			self::assertIsCallable($definitions[$key]);
			$instance = $definitions[$key]($container);
			self::assertInstanceOf($class, $instance, $key);
			$services[$key] = $instance;
		}
		$count = \Base3\MessagingFoundation\Api\IUnreadMessageCount::class;
		self::assertInstanceOf($count, $services[$definitions[$count]]);
		self::assertCount(20, $definitions);
	}
}
