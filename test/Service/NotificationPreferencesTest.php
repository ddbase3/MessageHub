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

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Repository\DatabaseMessageQueueRepository;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransport;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\Message;
use Base3\MessagingFoundation\Dto\MessageAddress;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NotificationPreferencesTest extends TestCase {

	private bool $enabled = true;
	private MessageTemplate $template;
	private bool $grant = true;
	private array $records = [];
	private NotificationPreferences $preferences;
	private User $user;
	private Message $message;

	protected function setUp(): void {
		$this->user = User::fromArray(['id' => 42, 'userid' => 'alice', 'email' => 'alice@example.org']);
		$users = $this->createStub(IUsermanager::class);
		$users->method('getUser')->willReturn($this->user);
		$users->method('getUserById')->willReturn($this->user);
		$auth = $this->createStub(IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$auth->method('decide')->willReturnCallback(fn() => $this->grant ? AuthorizationDecision::allow() : AuthorizationDecision::deny());
		$store = $this->createStub(ISettingsStore::class);
		$store->method('getGroup')->willReturnCallback(fn($group) => $this->records[$group] ?? []);
		$store->method('get')->willReturnCallback(fn($group, $key) => $this->records[$group][$key] ?? []);
		$store->method('set')->willReturnCallback(
			function (
				$group,
				$key,
				$data
			) { $this->records[$group][$key] = $data; }
		);
		$store->method('remove')->willReturnCallback(
			function (
				$group,
				$key
			) { unset($this->records[$group][$key]); }
		);
		$templates = $this->createStub(IMessageTemplateRepository::class);
		$this->template = new MessageTemplate(
			'demo',
			'demo',
			'Demo',
			allowedTransports: [
				'inapp',
				'smtp',
				'twiliosms'
			],
			defaultTransports: ['inapp']
		);
		$templates->method('getById')->willReturnCallback(fn() => $this->template);
		$templates->method('getByType')->willReturnCallback(fn() => $this->template);
		$templates->method('listAll')->willReturnCallback(fn() => [$this->template]);
		$registry = $this->createStub(IMessageTransportRegistry::class);
		$registry->method('getTransports')->willReturn(
			array_fill_keys(
				[
					'log',
					'inapp',
					'smtp',
					'twiliosms'
				],
				$this->createStub(IMessageTransport::class)
			)
		);
		$registry->method('getDefaultTransportName')->willReturn('log');
		$registry->method('getTransportSettings')->willReturnCallback(
			fn() => [
				'enabled' => $this->enabled,
				'verified_destinations' => '{"42":{"address":"+49301234567"}}'
			]
		);
		$registry->method('getTransport')->willReturnCallback(
			function ($name) {
			$transport = $this->createStub(IMessageTransport::class);
			$transport->method('personalDestination')->willReturn(
				[
					'log'=>'',
					'inapp'=>'user',
					'smtp'=>'email',
					'twiliosms'=>'phone'
				][$name]
			);
			return $transport;
		}
		);
		$this->preferences = new NotificationPreferences($users, $auth, $store, $templates, $registry);
		$this->message = new Message(
			'demo',
			'Test',
			'Text',
			recipients: [new MessageAddress('user', '42')],
			metadata: [
				'notification_user' => [
					'id'=>'42',
					'owner'=>$this->preferences->owner($this->user)
				]
			]
		);
	}

	public function testMailingUsesIdenticalSelectedChannelsEvenWithoutEmail(): void {
		$p = $this->preferences;
		$probe = new Message('demo','Mailing','Body',metadata:['mailing'=>['id'=>'demo']]);
		$users = $this->createStub(IUsermanager::class);
		$recipients = new \Base3\MessageHub\Service\MailingRecipients($users, null, $p);
		$this->user->email = '';
		$p->save('demo', ['inapp']);
		self::assertSame('eligible', $recipients->reason('demo', $this->user));
		self::assertSame(['inapp'=>'42'], $p->destinations($this->user,$probe));
		$p->save('demo', ['twiliosms']);
		self::assertSame('eligible', $recipients->reason('demo', $this->user));
		self::assertSame(['twiliosms'=>'+49301234567'], $p->destinations($this->user,$probe));
		$this->user->email = 'alice@example.org';
		$p->save('demo', ['inapp','smtp','twiliosms']);
		self::assertSame(
			[
				'inapp'=>'42',
				'smtp'=>'alice@example.org',
				'twiliosms'=>'+49301234567'
			],
			$p->destinations(
				$this->user,
				$probe
			)
		);
		$p->save('demo', []);
		self::assertSame('no_destination', $recipients->reason('demo', $this->user));
		self::assertSame([], $p->destinations($this->user,$probe));
		$this->template = new MessageTemplate('demo','demo','Demo',enabled:false);
		self::assertSame('no_destination', $recipients->reason('demo', $this->user));
		$this->expectException(RuntimeException::class);
		$p->destinations($this->user,$probe);
	}

	public function testInheritedChoicesAreIndependentOfTechnicalDefaultAndOtherTemplates(): void {
		$this->template = new MessageTemplate('demo','demo','Demo');
		$p = $this->preferences;
		$first = $p->rows()[0];
		self::assertSame(['inapp','smtp','twiliosms'], $first['channels']);
		self::assertSame([], $first['defaults']);
		self::assertSame([], $this->records);
		$p->save('demo', ['inapp','smtp']);
		self::assertSame(['inapp','smtp'], $p->rows()[0]['selected']);
		self::assertSame(
			[
				'inapp'=>'42',
				'smtp'=>'alice@example.org'
			],
			$p->destinations(
				$this->user,
				$this->message
			)
		);
		$p->save('demo', null);
		self::assertFalse($p->rows()[0]['custom']);
		$this->expectException(RuntimeException::class);
		$p->destinations($this->user, $this->message);
	}

	public function testEmptyAccountStillSeesTypesAndCanOptOut(): void {
		$this->enabled = false;
		$p = $this->preferences;
		self::assertSame('demo', $p->rows()[0]['id']);
		self::assertSame([], $p->rows()[0]['channels']);
		$p->save('demo', []);
		self::assertTrue($p->rows()[0]['custom']);
		self::assertSame([], $p->destinations($this->user, $this->message));
		$this->expectException(RuntimeException::class);
		$p->save('demo', ['smtp']);
	}

	public function testApprovedOwnerObjectionUsesExistingDeliveryCheck(): void {
		self::assertTrue($this->preferences->stillAllowed($this->message, 'inapp'));
		$this->preferences->saveForOwner('42', 'demo', []);
		self::assertFalse($this->preferences->stillAllowed($this->message, 'inapp'));
		self::assertSame([], $this->preferences->privacyRecords('42')['choice:demo']['channels']);
	}

	public function testPrivacyReadIncludesRemovedTemplatesAndDisabledDestinationsWithoutTransportSecrets(): void {
		$owner = $this->preferences->ownerKey('42');
		$this->records['messaging_preferences'][$owner] = ['templates' => ['removed' => ['channels' => ['smtp']]]];
		$this->records['messaging_transports']['disabled'] = [
			'enabled' => false,
			'token' => 'hidden',
			'verified_destinations' => '{"42":{"address":"own"},"43":{"address":"other"}}'
		];
		$records = $this->preferences->privacyRecords('42');
		self::assertSame(['smtp'], $records['choice:removed']['channels']);
		self::assertSame('own', $records['destination:disabled']['address']);
		$json = json_encode($records, JSON_THROW_ON_ERROR);
		self::assertStringNotContainsString('other', $json);
		self::assertStringNotContainsString('hidden', $json);
	}

	public function testAdministrativeRestrictionDoesNotExpandToAllChannels(): void {
		$this->template = new MessageTemplate(
			'demo',
			'demo',
			'Demo',
			allowedTransports:['smtp'],
			defaultTransports:['smtp']
		);
		self::assertSame(['smtp'], $this->preferences->rows()[0]['channels']);
		$this->expectException(RuntimeException::class);
		$this->preferences->save('demo', ['inapp']);
	}

	public function testSelectionResetAndWithdrawal(): void {
		$p = $this->preferences;
		self::assertTrue($p->stillAllowed($this->message, 'inapp'));
		self::assertSame([], $this->records);
		$p->save('demo', ['inapp','smtp','twiliosms']);
		self::assertSame(
			[
				'inapp'=>'42',
				'smtp'=>'alice@example.org',
				'twiliosms'=>'+49301234567'
			],
			$p->destinations(
				$this->user,
				$this->message
			)
		);
		$p->save('demo', []);
		self::assertSame([], $p->destinations($this->user, $this->message));
		self::assertFalse($p->stillAllowed($this->message, 'inapp'));
		$p->save('demo', null);
		self::assertTrue($p->stillAllowed($this->message, 'inapp'));
		$this->grant = false;
		self::assertFalse($p->stillAllowed($this->message, 'inapp'));
		$this->expectException(RuntimeException::class);
		$p->save('demo', ['smtp']);
	}

	public function testLoginChangePreservesOwnerAndDestinations(): void {
		$p = $this->preferences;
		$key = $p->owner($this->user);
		$p->save('demo', ['inapp','twiliosms']);
		$this->user->userid = 'renamed-account';
		self::assertSame($key, $p->owner($this->user));
		self::assertSame($this->user, $p->recipient('42'));
		self::assertSame(['inapp','twiliosms'], $p->rows()[0]['selected']);
		self::assertSame(
			[
				'inapp'=>'42',
				'twiliosms'=>'+49301234567'
			],
			$p->destinations(
				$this->user,
				$this->message
			)
		);
		self::assertTrue($p->stillAllowed($this->message, 'inapp'));
	}

	public function testAccountErasureRemovesAllChoicesAndTargetsWithoutTouchingOtherAccounts(): void {
		$p = $this->preferences;
		$key = $p->owner($this->user);
		$other = $p->ownerKey('43');
		$p->save('demo', []);
		$this->records['messaging_preferences'][$key]['templates']['removed-template'] = ['channels'=>['smtp']];
		$this->records['messaging_preferences'][$other] = ['templates'=>['demo'=>['channels'=>[]]]];
		$this->records['messaging_transports']['disabled'] = [
			'enabled'=>false,
			'verified_destinations'=>'{"42":{"address":"+49301234567"},"43":{"address":"+49301234568"}}'
		];
		$p->eraseUser('42');
		$p->eraseUser('42');
		self::assertArrayNotHasKey($key, $this->records['messaging_preferences']);
		self::assertArrayHasKey($other, $this->records['messaging_preferences']);
		self::assertSame(
			'{"43":{"address":"+49301234568"}}',
			$this->records['messaging_transports']['disabled']['verified_destinations']
		);
		self::assertFalse($p->rows()[0]['custom']);
	}

	public function testMismatchedRecipientFails(): void {
		$this->expectException(RuntimeException::class);
		$this->preferences->recipient('43');
	}

	public function testDeleteScopedAndDeniedAfterRevocation(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->expects(self::once())->method('nonQuery')->with(
			self::stringContains(
				"WHERE owner_key='" . $this->preferences->owner($this->user) . "' AND queue_id='q1'"
			)
		);
		$inbox = new DatabaseMessageInbox($db, $this->preferences);
		$inbox->change('delete', 'q1');
		$this->grant = false;
		$this->expectException(RuntimeException::class);
		$inbox->change('delete', 'q2');
	}

	public function testBatchRollsBackOnSecondInsertFailure(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::exactly(2))->method('nonQuery');
		$db->method('isError')->willReturn(false, true);
		$db->expects(self::once())->method('rollback');
		$db->expects(self::never())->method('commit');
		$repository = new DatabaseMessageQueueRepository($db, $this->createStub(IMessageIdGenerator::class));
		$this->expectException(RuntimeException::class);
		$repository->insertBatch(['inapp'=>$this->message,'smtp'=>$this->message], 100, null);
	}

	public function testPersonalWriteRequiresSessionTokenAndCurrentPermission(): void {
		$token = str_repeat('a', 64);
		$request = $this->createStub(\Base3\CoreFoundation\Api\IRequest::class);
		$request->method('server')->willReturn('POST');
		$data = ['mode'=>'save', 'id'=>'demo', 'channels'=>[]];
		$request->method('getJsonBody')->willReturn($data, $data + ['csrf'=>$token]);
		$session = $this->createStub(\Base3\CoreFoundation\Session\Api\ISession::class);
		$session->method('get')->willReturn($token);
		$display = new \Base3\MessageHub\Display\MyNotificationsDisplay(
			$this->createStub(\Base3\CoreFoundation\Api\IClassMap::class),
			$request,
			$this->createStub(\Base3\CoreFoundation\Api\IMvcView::class),
			$this->createStub(\Base3\CoreFoundation\Api\IAssetResolver::class),
			$this->createStub(\Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService::class),
			$session,
			$this->preferences,
			new DatabaseMessageInbox(
				$this->createStub(IDatabase::class),
				$this->preferences
			)
		);
		self::assertFalse(json_decode($display->getOutput('json'), true)['ok']);
		self::assertSame(403, http_response_code());
		self::assertSame([], $this->records);
		http_response_code(200);
		self::assertTrue(json_decode($display->getOutput('json'), true)['ok']);
		self::assertFalse($this->preferences->stillAllowed($this->message, 'inapp'));
		$this->grant = false;
		self::assertSame('', $display->getOutput('json'));
		self::assertSame(403, http_response_code());
		http_response_code(200);
	}

	public function testInboxUsesOnlyVerifiedOwnerAndRejectsWithdrawnGrant(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->expects(self::once())->method('nonQuery')->with(
			self::stringContains(
				"'q1','" . $this->preferences->owner($this->user) . "','demo','Test','Text'"
			)
		);
		$inbox = new DatabaseMessageInbox($db, $this->preferences);
		$transport = new \Base3\MessageHub\Transport\InAppMessageTransport(
			$this->createStub(\Base3\CoreFoundation\ConfigValue\Api\IConfigValueResolver::class),
			$this->createStub(\Base3\CoreFoundation\Logger\Api\ILogger::class),
			$this->createStub(\Base3\CoreFoundation\Translation\Api\ITranslation::class),
			$inbox
		);
		$message = $this->message->withMetadata(['queue_id'=>'q1']);
		self::assertFalse($transport->send($message, ['enabled'=>false])->isSuccess());
		self::assertTrue($transport->send($message, ['enabled'=>true])->isSuccess());
		$this->grant = false;
		$this->expectException(RuntimeException::class);
		$transport->send($message, ['enabled'=>true]);
	}
}
