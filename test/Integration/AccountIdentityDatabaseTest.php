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

namespace Base3\MessageHub\Test\Integration;

use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\Database\Mysql\MysqlDatabase;
use Base3\Core\Settings\Database\DatabaseSettingsStore;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueResolver;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\Migration\MessageHubAccountIdentity;
use Base3\MessageHub\Migration\MessageHubInbox;
use Base3\MessageHub\Migration\MessageHubOperationalTables;
use Base3\MessageHub\Repository\DatabaseMessageDeliveryRepository;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Repository\DatabaseMessageQueueRepository;
use Base3\MessageHub\Service\MessageDeliveryService;
use Base3\MessageHub\Service\MessageIdGenerator;
use Base3\MessageHub\Service\MessageQueueService;
use Base3\MessageHub\Service\MessageService;
use Base3\MessageHub\Service\MessageUserDataService;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessageHub\Transport\InAppMessageTransport;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageAddress;
use Base3\MessagingFoundation\Dto\MessageAttachment;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use Base3\MessagingFoundation\Dto\QueuedMessage;
use PHPUnit\Framework\TestCase;

/**
 * Run against a dedicated, empty base3_test_* MySQL/MariaDB database only.
 */
final class AccountIdentityDatabaseTest extends TestCase {

	public function testMigrationWorkerRenameWithdrawalErasureAndReuse(): void {
		$name = getenv('BASE3_MESSAGEHUB_TEST_DB');
		if (!$name) self::markTestSkipped('Provide an empty BASE3_MESSAGEHUB_TEST_DB.');
		self::assertStringStartsWith('base3_test_', $name);
		$db = new MysqlDatabase(
			new ArrayConfiguration(
				[
					'database' => [
						'host' => getenv('BASE3_TEST_DB_HOST') ?: '127.0.0.1',
						'user' => getenv('BASE3_TEST_DB_USER') ?: 'base3test',
						'pass' => getenv('BASE3_TEST_DB_PASSWORD'),
						'name' => $name
					]
				]
			)
		);
		$db->connect();
		self::assertTrue($db->connected());
		self::assertSame(
			0,
			(int)$db->scalarQuery('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()'),
			'Test database must be empty.'
		);
		(new MessageHubOperationalTables($db))->up();
		(new MessageHubInbox($db))->up();
		$store = new DatabaseSettingsStore($db);
		$accounts = [
			'42' => User::fromArray(
				[
					'id'=>42,
					'userid'=>'renamed-before-migration',
					'email'=>'alice@example.org'
				]
			),
			'43' => User::fromArray(['id'=>43, 'userid'=>'bob', 'email'=>'bob@example.org'])
		];
		$actor = $accounts['42'];
		$allowed = true;
		$users = $this->createStub(IUsermanager::class);
		$users->method('getUser')->willReturnCallback(static function () use (&$actor) { return $actor; });
		$users->method('getUserById')->willReturnCallback(static function ($id) use (&$accounts) { return $accounts[(string)$id] ?? null; });
		$users->method('getAllUsers')->willReturnCallback(static function () use (&$accounts) { return array_values($accounts); });
		$auth = $this->createStub(IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$auth->method('decide')->willReturnCallback(
			static function ($request) use (&$allowed) {
			if ($request->subject !== null) {
				self::assertContains($request->subject->id, ['42', '43']);
			}
			return $allowed ? AuthorizationDecision::allow() : AuthorizationDecision::deny();
		}
		);
		$template = new MessageTemplate(
			'demo',
			'demo',
			'Demo',
			allowedTransports:['inapp'],
			defaultTransports:['inapp']
		);
		$templates = $this->createStub(IMessageTemplateRepository::class);
		$templates->method('getById')->willReturn($template);
		$templates->method('getByType')->willReturn($template);
		$templates->method('listAll')->willReturn([$template]);
		$registry = $this->createStub(IMessageTransportRegistry::class);
		$registry->method('getTransportSettings')->willReturn(['enabled'=>true]);
		$state = $this->createStub(\Base3\CoreFoundation\State\Api\IStateStore::class);
		$runtime = [];
		$state->method('get')->willReturnCallback(
			static function (
				$key,
				$default=null
			) use (&$runtime) { return $runtime[$key] ?? $default; }
		);
		$state->method('set')->willReturnCallback(
			static function (
				$key,
				$value
			) use (&$runtime) { $runtime[$key]=$value; }
		);
		$state->method('delete')->willReturnCallback(static function ($key) use (&$runtime) { unset($runtime[$key]); return true; });
		$definition = new class extends \Base3\MessagingFoundation\Base\AbstractMailingDefinition {
			public static function getName(): string { return 'mailingfixture'; }
			public static function getId(): string { return 'demo'; }
			public function getLabel(): string { return 'Demo'; }
			public function getDescription(): string { return 'Synthetic mailing'; }
			public function getPlaceholders(): array { return []; }
			public function getDefaultVariants(): array { return []; }
			public function generate(
				array $configuration,
				User $recipient,
				\Base3\MessagingFoundation\Dto\MailingExecutionContext $context
			): \Base3\MessagingFoundation\Dto\MailingContent {
				return new \Base3\MessagingFoundation\Dto\MailingContent([]);
			}
		};
		$policy = new \Base3\Core\Worker\Policy\Timing\ManualOnlyJobPolicy($state);
		$classes = $this->createStub(IClassMap::class);
		$classes->method('getInstancesByInterface')->willReturnCallback(
			static fn($interface) => match($interface) {
			\Base3\MessagingFoundation\Api\IMailingDefinition::class => [$definition],
			\Base3\CoreFoundation\Worker\Api\IJobExecutionPolicy::class => [$policy],
			default => []
		}
		);
		$classes->method('getInstanceByInterfaceName')->willReturnCallback(
			static fn(
				$interface,
				$name
			) => $name==='manualonlyjobpolicy' ? $policy : null
		);
		$audiences = $this->createStub(\Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog::class);
		$member = true;
		$audiences->method('matchesAudience')->willReturnCallback(
			static function (
				$user,
				$expression
			) use (&$member) {
			return $member && (string)$user->id === '42' && $expression !== [];
		}
		);
		$mailings = new \Base3\MessageHub\Service\MailingConfiguration(
			$classes,
			$store,
			new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability(),
			$audiences
		);
		$prefs = new NotificationPreferences(
			$users,
			$auth,
			$store,
			$templates,
			$registry,
			$mailings,
			$audiences
		);
		$inbox = new DatabaseMessageInbox($db, $prefs);
		$logger = $this->createStub(ILogger::class);
		$registry->method('getTransport')->willReturn(
			new InAppMessageTransport(
				$this->createStub(IConfigValueResolver::class),
				$logger,
				$this->createStub(ITranslation::class),
				$inbox
			)
		);
		$ids = new MessageIdGenerator();
		$queue = new DatabaseMessageQueueRepository($db, $ids);
		$mailing = new Message(
			'demo',
			'Regular mailing',
			'Body',
			metadata:[
				'mailing'=>['id'=>'demo','run'=>str_repeat('a',32),'mode'=>'regular'],
				'notification_user'=>['id'=>'42','owner'=>$prefs->ownerKey('42')]
			]
		);
		$firstMailing = $queue->insert($mailing,'smtp',100,null);
		$messengerMailing = $queue->insert($mailing,'inapp',100,null);
		self::assertNotSame($firstMailing,$messengerMailing);
		self::assertSame($messengerMailing,$queue->insert($mailing,'inapp',100,null));
		self::assertSame(2,(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue"));
		self::assertSame($firstMailing,$queue->insert($mailing,'smtp',100,null));
		self::assertSame(
			1,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue WHERE id='$firstMailing'")
		);
		// Emulate the accepted queue ID of a prior release while retaining the same semantic identity.
		$oldMailingId = 'que_m_' . hash(
			'sha256',
			json_encode(
				[
					'demo',
					str_repeat(
						'a',
						32
					),
					$prefs->ownerKey('42')
				],
				JSON_THROW_ON_ERROR
			)
		);
		$db->nonQuery("UPDATE base3_messaging_queue SET id='$oldMailingId' WHERE id='$firstMailing'");
		self::assertSame($oldMailingId,$queue->insert($mailing,'smtp',100,null));
		self::assertSame(2,(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue"));
		$db->nonQuery("DELETE FROM base3_messaging_queue WHERE id IN ('$oldMailingId','$messengerMailing')");
		$deliveries = new DatabaseMessageDeliveryRepository($db, $ids);
		$events = $this->createStub(IEventManager::class);
		$worker = new MessageDeliveryService(
			$prefs,
			$this->createStub(IClassMap::class),
			$registry,
			$deliveries,
			$queue,
			$events,
			$logger
		);
		$service = new MessageService($prefs, new MessageQueueService($queue, $events), $worker, $registry);
		// Exercise complete regular mailing generation and inbox delivery without an email address.
		$variants = $this->createStub(\Base3\MessagingFoundation\Api\IMessageVariantRepository::class);
		$variants->method('getForTemplate')->willReturn(
			new \Base3\MessagingFoundation\Dto\MessageVariant(
				'variant',
				'demo',
				'en',
				'Mailing subject',
				'Mailing body'
			)
		);
		$recipients = new \Base3\MessageHub\Service\MailingRecipients($users,$audiences,$prefs);
		$mailingService = new \Base3\MessageHub\Service\MailingService(
			new \Base3\MessageHub\Service\MessageRenderer($templates,$variants),
			$service,
			$auth,
			$recipients
		);
		$mailingWorker = new \Base3\MessageHub\Job\MessageHubMailingWorkerJob(
			$mailings,
			$recipients,
			$mailingService,
			$state,
			new ArrayConfiguration([]),
			$logger
		);
		$requestKey = $mailingWorker::key('demo','requested');
		$mailings->save(
			'demo',
			[
				'enabled'=>false,
				'audience'=>[
					'criterion'=>'base3useridcriterion',
					'config'=>['user_ids'=>['42']]
				],
				'policy'=>$definition->getDefaultPolicy(),
				'configuration'=>[]
			]
		);
		$accounts['42']->email = '';
		$prefs->save('demo',['inapp']);
		$actor = null;
		$runtime[$requestKey] = 'request-1';
		$mailingWorker->go();
		self::assertSame('complete',$runtime[$mailingWorker::key('demo','status')]);
		self::assertGreaterThan(0,$runtime[$mailingWorker::key('demo','last')]);
		self::assertSame(
			1,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue WHERE transport_name='inapp'")
		);
		$mailingWorker->go();
		self::assertSame(1,(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue"));
		$worker->processBatch();
		$actor = $accounts['42'];
		self::assertSame(1,$inbox->unread());
		self::assertSame(
			1,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue WHERE status='sent'")
		);

		$runtime[$requestKey] = 'request-2';
		$actor = null;
		$mailingWorker->go();
		$member = false;
		$worker->processBatch();
		self::assertSame(
			1,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue WHERE status='cancelled'")
		);
		$actor = $accounts['42'];
		self::assertSame(1,$inbox->unread());
		$prefs->save('demo',[]);
		$member = true;
		$runtime[$requestKey] = 'request-3';
		$mailingWorker->go();
		self::assertSame(2,(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_queue"));
		// Restore the empty disposable test database before the independent identity migration scenario.
		foreach ([
			'base3_messaging_attachments',
			'base3_messaging_recipients',
			'base3_messaging_deliveries',
			'base3_messaging_inbox',
			'base3_messaging_queue'
		] as $table) {
			$db->nonQuery('DELETE FROM ' . $table);
		}
		$prefs->save('demo',null);
		$store->remove(\Base3\MessageHub\Service\MailingConfiguration::GROUP,'demo');
		$store->save();
		$accounts['42']->email = 'alice@example.org';
		$old = hash('sha256', json_encode(['test-authority','42','old-alice'], JSON_THROW_ON_ERROR));
		$legacy = new Message(
			'demo',
			'Old',
			'Body',
			recipients:[new MessageAddress('user','42')],
			metadata:['notification_user'=>['id'=>'42','login'=>'old-alice','owner'=>$old]]
		);
		$queuedId = $queue->insert($legacy, 'inapp', 1, null);
		$historicId = $deliveries->create(
			new QueuedMessage($queuedId, $legacy, 'smtp', 'sent', 0, 3),
			$legacy->withAttachments(
				[
					new MessageAttachment(
						'/source/path',
						'document.pdf',
						'application/pdf'
					)
				]
			)
		);
		$db->nonQuery("INSERT INTO base3_messaging_inbox (queue_id,owner_key,type_name,subject,body_text,received_at) VALUES ('old-inbox','$old','demo','Old','Body',NOW())");
		$technicalId = $queue->insert(new Message('demo','Technical','Without account'), 'log', 100, null);
		$oldPreference = hash('sha256', $old . '/demo');
		$store->set('messaging_preferences', $oldPreference, ['channels'=>['inapp']]);
		$store->set(
			'messaging_transports',
			'disabled',
			[
				'enabled'=>false,
				'verified_destinations'=>'{"42":{"login":"old-alice","address":"+49301234567"},"43":{"login":"bob","address":"+49301234568"}}'
			]
		);

		$migration = new MessageHubAccountIdentity($db, $store, $users, $auth, $prefs, $templates);
		$store->set('messaging_preferences', 'unattributable', ['channels'=>[]]);
		try {
			$migration->up();
			self::fail('Unattributable settings must prevent migration.');
		} catch (\Base3\CoreFoundation\Migration\Exception\MigrationException) {
			self::assertSame(
				$old,
				$db->scalarQuery("SELECT owner_key FROM base3_messaging_inbox WHERE queue_id='old-inbox'")
			);
			self::assertTrue($store->has('messaging_preferences', $oldPreference));
		}
		$store->remove('messaging_preferences', 'unattributable');
		$db->nonQuery("CREATE TRIGGER fail_identity_conversion BEFORE UPDATE ON base3_messaging_inbox FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test migration rollback'");
		try {
			$migration->up();
			self::fail('Failed identity conversion must roll back.');
		} catch (\RuntimeException|\mysqli_sql_exception) {
			self::assertSame(
				$old,
				$db->scalarQuery("SELECT owner_key FROM base3_messaging_inbox WHERE queue_id='old-inbox'")
			);
			self::assertSame(
				'old-alice',
				$deliveries->detail($historicId)['message']['metadata']['notification_user']['login']
			);
			self::assertTrue($store->has('messaging_preferences', $oldPreference));
		}
		$db->nonQuery('DROP TRIGGER fail_identity_conversion');
		$migration->up();
		$migration->up();
		self::assertFalse($store->has('messaging_preferences', $oldPreference));
		self::assertSame(['inapp'], $prefs->rows()[0]['selected']);
		self::assertTrue($prefs->rows()[0]['custom']);
		self::assertSame(1, $inbox->unread());
		self::assertArrayNotHasKey(
			'login',
			$deliveries->detail($historicId)['message']['metadata']['notification_user']
		);
		self::assertSame(
			'{"42":{"address":"+49301234567"},"43":{"address":"+49301234568"}}',
			$store->get('messaging_transports','disabled')['verified_destinations']
		);

		// Workers run without a browser session and are independent of login.
		$actor = null;
		$accounts['42']->userid = 'renamed-again';
		$claimed = $queue->claimNext(1, 300, $queuedId);
		self::assertCount(1, $claimed);
		$secondConnection = new MysqlDatabase(
			new ArrayConfiguration(
				[
					'database' => [
						'host' => getenv('BASE3_TEST_DB_HOST') ?: '127.0.0.1',
						'user' => getenv('BASE3_TEST_DB_USER') ?: 'base3test',
						'pass' => getenv('BASE3_TEST_DB_PASSWORD'),
						'name' => $name
					]
				]
			)
		);
		$secondWorkerQueue = new DatabaseMessageQueueRepository($secondConnection, $ids);
		self::assertSame([], $secondWorkerQueue->claimNext(1, 300, $queuedId));
		$secondConnection->disconnect();
		$worker->deliver($claimed[0]);
		$next = $service->notify(new Message('demo','New','Body'), 42)['inapp'];
		$worker->deliver($queue->claimNext(1, 300, $next)[0]);
		$withdrawn = $service->notify(new Message('demo','Withdrawal','Body'), '42')['inapp'];
		$allowed = false;
		$worker->deliver($queue->claimNext(1, 300, $withdrawn)[0]);
		self::assertSame(
			'cancelled',
			$db->scalarQuery("SELECT status FROM base3_messaging_queue WHERE id='$withdrawn'")
		);
		$allowed = true;
		$actor = $accounts['42'];
		self::assertSame(3, $inbox->unread());
		$prefs->save('demo', []);
		self::assertSame([], $service->notify(new Message('demo','Opt out','Body'), 42));
		$actor = $accounts['43'];
		$otherId = $service->notify(new Message('demo','Other account','Body'), 43, true)['inapp'];
		self::assertSame(1, $inbox->unread());

		$erasure = new MessageUserDataService($db,$prefs,$inbox,$deliveries,$queue);
		$inboxProjection = $erasure->privacyPage('42', 'inbox', '', 20);
		self::assertCount(3, $inboxProjection);
		self::assertArrayNotHasKey($otherId, $inboxProjection);
		$queueProjection = $erasure->privacyPage('42', 'queue', '', 20);
		self::assertArrayNotHasKey($otherId, $queueProjection);
		self::assertArrayNotHasKey($technicalId, $queueProjection);
		$deliveryProjection = $erasure->privacyPage('42', 'delivery', '', 20);
		self::assertArrayHasKey($historicId, $deliveryProjection);
		self::assertStringNotContainsString(
			'/source/path',
			json_encode(
				$deliveryProjection,
				JSON_THROW_ON_ERROR
			)
		);
		self::assertFalse($erasure->eraseInboxCopy('42', $otherId));
		self::assertSame(1, $inbox->unread());

		$db->nonQuery("CREATE TRIGGER fail_personal_queue_delete BEFORE DELETE ON base3_messaging_queue FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
		try {
			$erasure->eraseUser(42);
			self::fail('Failed deletion must roll back.');
		} catch (\RuntimeException|\mysqli_sql_exception) {
			$actor = $accounts['42'];
			self::assertSame(3, $inbox->unread());
			self::assertNotNull($deliveries->detail($historicId));
			self::assertTrue($prefs->rows()[0]['custom']);
		}
		$db->nonQuery('DROP TRIGGER fail_personal_queue_delete');
		$erasure->eraseUser(42);
		$erasure->eraseUser(42);
		unset($accounts['42']);
		$accounts['42'] = User::fromArray(['id'=>42, 'userid'=>'new-account']);
		$actor = $accounts['42'];
		self::assertSame(0, $inbox->unread());
		self::assertFalse($prefs->rows()[0]['custom']);
		self::assertNull($deliveries->detail($historicId));
		self::assertSame(
			0,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_attachments WHERE delivery_id='$historicId'")
		);
		self::assertSame(
			0,
			(int)$db->scalarQuery("SELECT COUNT(*) FROM base3_messaging_recipients WHERE delivery_id='$historicId'")
		);
		self::assertSame(2, (int)$db->scalarQuery('SELECT COUNT(*) FROM base3_messaging_queue'));
		self::assertSame(
			'{"43":{"address":"+49301234568"}}',
			$store->get(
				'messaging_transports',
				'disabled'
			)['verified_destinations']
		);
		self::assertSame(
			'queued',
			$db->scalarQuery("SELECT status FROM base3_messaging_queue WHERE id='$technicalId'")
		);
		self::assertSame(
			'sent',
			$db->scalarQuery("SELECT status FROM base3_messaging_queue WHERE id='$otherId'")
		);
		$actor = $accounts['43'];
		self::assertSame(1, $inbox->unread());
		$db->disconnect();
	}
}
