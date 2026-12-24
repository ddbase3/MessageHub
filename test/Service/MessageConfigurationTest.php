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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MessageHub\Repository\SettingsMessageTemplateRepository;
use Base3\MessageHub\Repository\SettingsMessageVariantRepository;
use Base3\MessageHub\Service\MessageConfiguration;
use Base3\MessageHub\Service\MessageRenderer;
use Base3\MessagingFoundation\Api\IMessageTypeDefinition;
use Base3\MessagingFoundation\Base\AbstractMessageTypeDefinition;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use Base3\MessagingFoundation\Dto\MessageVariant;
use Base3\MessagingFoundation\Exception\MessageException;
use PHPUnit\Framework\TestCase;

final class NoticeDefinition extends AbstractMessageTypeDefinition {
	public static function getId(): string { return 'notice'; }
	public function getLabel(): string { return 'Notice'; }
	public function getDescription(): string { return 'Demo'; }
	public function getSchema(): array { return []; }
	public function getPlaceholders(): array { return [['name' => 'value', 'description' => 'Value']]; }
	public function getDefaultVariants(): array {
		return [
			'en' => [
				'subject' => 'Hello',
				'body_text' => 'Text',
				'body_html' => '',
				'fallback_flag' => true
			],
			'de' => [
				'subject' => 'Hallo',
				'body_text' => 'Text',
				'body_html' => '',
				'fallback_flag' => false
			]
		];
	}
}

final class MessageConfigurationTest extends TestCase {

	private array $records = [];
	private ISettingsStore $store;
	private int $writes = 0;

	private function configuration(array $overrides = [], int $count = 1): MessageConfiguration {
		$classes = $this->createStub(IClassMap::class);
		$classes->method('getInstancesByInterface')->willReturnCallback(
			static function($interface) use ($count) {
			self::assertSame(IMessageTypeDefinition::class, $interface);
			return array_fill(0, $count, new NoticeDefinition());
		}
		);
		$store = $this->store = $this->createStub(ISettingsStore::class);
		$store->method('getGroup')->willReturnCallback(fn($group) => $this->records[$group] ?? []);
		$store->method('get')->willReturnCallback(fn($group, $id) => $this->records[$group][$id] ?? []);
		$store->method('set')->willReturnCallback(
			function($group, $id, $value) {
			$this->records[$group][$id] = $value;
			$this->writes++;
		}
		);
		$store->method('remove')->willReturnCallback(
			function($group, $id) {
			unset($this->records[$group][$id]);
			$this->writes++;
		}
		);
		$store->method('save')->willReturnCallback(function() { $this->writes++; });
		return new MessageConfiguration($classes, $store, new FixedSettingsDefinitionAvailability($overrides));
	}

	public function testClearingInheritedTransportListsPersistsExplicitEmptyOverrides(): void {
		$definition = new class extends AbstractMessageTypeDefinition {
			public static function getName(): string { return 'noticefixture'; }
			public static function getId(): string { return 'notice'; }
			public function getLabel(): string { return 'Notice'; }
			public function getDescription(): string { return 'Demo'; }
			public function getSchema(): array { return []; }
			public function getPlaceholders(): array { return []; }
			public function getDefaultVariants(): array { return []; }
			public function getDefaultSettings(): array { return [
				'enabled'=>true,
				'default_transport'=>'smtp',
				'allowed_transports'=>['smtp'],
				'default_transports'=>['smtp']
			]; }
		};
		$this->configuration(); // prepare the existing in-memory settings fixture
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstancesByInterface')->willReturn([$definition]);
		$repo = new SettingsMessageTemplateRepository(
			new MessageConfiguration(
				$map,
				$this->store,
				new FixedSettingsDefinitionAvailability()
			)
		);
		self::assertSame(['smtp'],$repo->getById('notice')->getAllowedTransports());
		$repo->save(new MessageTemplate('notice','notice','Notice','Demo'));
		self::assertSame([], $repo->getById('notice')->getAllowedTransports());
		self::assertSame([], $repo->getById('notice')->getDefaultTransports());
		self::assertSame('', $repo->getById('notice')->getDefaultTransport());
		self::assertSame([], $this->records['messaging_templates']['notice']['fields']['allowed_transports']);
		$repo->save(
			new MessageTemplate(
				'notice',
				'notice',
				'Notice',
				'Demo',
				allowedTransports:[
					'inapp',
					'smtp'
				],
				defaultTransports:['inapp']
			)
		);
		self::assertSame(['inapp','smtp'],$repo->page([])['rows'][0]['allowed_transports']);
		self::assertSame(['inapp'],$repo->page([])['rows'][0]['default_transports']);
	}

	public function testReadOnlyDefaultsFallbackAndRealRepositories(): void {
		$config = $this->configuration();
		$renderer = new MessageRenderer(
			new SettingsMessageTemplateRepository($config),
			new SettingsMessageVariantRepository($config)
		);
		self::assertSame('Hallo', $renderer->render('notice', 'DE')->getSubject());
		$message = $renderer->render('notice', 'fr');
		self::assertSame('Hello', $message->getSubject());
		self::assertTrue($message->getMetadata()['fallback_used']);
		self::assertSame('fr', $message->getMetadata()['requested_language']);
		self::assertCount(1, $config->summaries());
		self::assertSame('de, en', $config->summaries()[0]['languages']);
		self::assertSame(0, $this->writes);
	}

	public function testAdminRowsKeepDefinitionMetadataAndManualTemplatesSeparate(): void {
		$repository = new SettingsMessageTemplateRepository($this->configuration());
		$fixed = $repository->page([])['rows'][0];
		self::assertTrue($fixed['fixed']);
		self::assertSame('de, en', $fixed['languages']);
		self::assertSame([['name' => 'value', 'description' => 'Value']], $fixed['placeholders']);
		self::assertSame('value', $fixed['parameters']);
		self::assertSame(0, $this->writes);
		$repository->save(new MessageTemplate('manual', 'manual', 'Manual'));
		$rows = array_column($repository->page([])['rows'], null, 'id');
		self::assertFalse($rows['manual']['fixed']);
		self::assertSame('', $rows['manual']['languages']);
		self::assertSame([], $rows['manual']['placeholders']);
		self::assertSame('de, en', $rows['notice']['languages']);
	}

	public function testSparseOverrideAndReset(): void {
		$variants = new SettingsMessageVariantRepository($this->configuration());
		$base = $variants->getForTemplate('notice', 'de');
		$variants->save(new MessageVariant($base->getId(), 'notice', 'de', 'Guten Tag', 'Text'));
		self::assertSame(
			['variants' => ['de' => ['subject' => 'Guten Tag']]],
			$this->records['messaging_templates']['notice']
		);
		$reloaded = new SettingsMessageVariantRepository($this->configuration());
		self::assertSame('Guten Tag', $reloaded->getById($base->getId())->getSubject());
		$reloaded->save($base);
		self::assertSame([], $this->records['messaging_templates']);
		self::assertSame('Hallo', $reloaded->getById($base->getId())->getSubject());
	}

	public function testManualLocalesShareTheSameEditorDataAndFallback(): void {
		$variants = new SettingsMessageVariantRepository($this->configuration());
		$variants->save(
			new MessageVariant(
				'f',
				'notice',
				'fr',
				'Bonjour',
				'Texte',
				'<b>Texte</b>',
				true,
				true
			)
		);
		$variants->save(new MessageVariant('s', 'notice', 'es', 'Hola', 'Texto'));
		self::assertCount(4, $variants->listByTemplate('notice'));
		self::assertSame('fr', $variants->getFallbackForTemplate('notice')->getLanguage());
		self::assertFalse($variants->getForTemplate('notice', 'en')->isFallback());
		self::assertSame(1, $variants->page(['search' => 'Bonjour'])['total']);
		$variants->delete('s');
		self::assertNull($variants->getById('s'));
		$this->expectException(\LogicException::class);
		$variants->delete('f');
	}

	public function testManualTemplateWithoutActiveFallbackCannotRender(): void {
		$c = $this->configuration();
		$t = new SettingsMessageTemplateRepository($c);
		$v = new SettingsMessageVariantRepository($c);
		$t->save(new MessageTemplate('tpl', 'alert', 'Alert'));
		$v->save(new MessageVariant('var', 'tpl', 'en', 'Hi', 'Test'));
		self::assertSame('Hi', (new MessageRenderer($t, $v))->render('alert', 'en')->getSubject());
		$this->expectException(MessageException::class);
		(new MessageRenderer($t, $v))->render('alert', 'fr');
	}

	public function testExcludedAndUninstalledDefinitionsNeverBecomeManualTemplates(): void {
		$c = $this->configuration();
		$c->saveTemplate(new MessageTemplate('notice', 'notice', 'Notice', 'Demo', 'global', '', 'smtp'));
		foreach ([
			$this->configuration(['noticedefinition' => false]),
			$this->configuration(
				[],
				0
			)
		] as $hidden) {
			self::assertSame([], $hidden->templates());
			self::assertSame([], $hidden->variants());
		}
		self::assertSame('smtp', $this->configuration()->templates()['notice']['default_transport']);
	}

	public function testDuplicateDefinitionIsRejected(): void {
		$this->expectException(\LogicException::class);
		$this->configuration([], 2)->templates();
	}

	public function testFixedIdentityAndVariantDeletionAreProtected(): void {
		$c = $this->configuration();
		$id = array_key_first($c->variants());
		foreach ([
			fn() => $c->deleteTemplate('notice'),
			fn() => $c->deleteVariant($id),
			fn() => $c->saveVariant(new MessageVariant($id, 'notice', 'fr', 'X', 'Y')),
			fn() => $c->saveVariant(new MessageVariant('other', 'notice', 'de', 'X', 'Y')),
			fn() => $c->saveTemplate(new MessageTemplate('notice', 'notice', 'Renamed'))
		] as $operation) {
			try {
				$operation();
				self::fail('Write should have been rejected');
			} catch (\LogicException) {
				self::assertSame(0, $this->writes);
			}
		}
	}
	public function testImportDoesNotSeedDefaultsAndIsSafeToRepeat(): void {
		$c = $this->configuration();
		$template = [
			'id' => 'tpl_1',
			'type_name' => 'notice',
			'scope_type' => 'global',
			'scope_id' => '',
			'default_transport' => '',
			'enabled' => 1
		];
		$row = [
			'template_id' => 'tpl_1',
			'id' => 'var_1',
			'language' => 'en',
			'enabled' => 1,
			'subject' => 'Hello',
			'body_text' => 'Text',
			'body_html' => '',
			'fallback_flag' => 1
		];
		$c->importLegacy([$template], [$row]);
		self::assertSame(0, $this->writes);
		$row['subject'] = 'Edited';
		$fr = array_replace(
			$row,
			[
				'language' => 'fr',
				'id' => 'var_2',
				'subject' => 'Bonjour',
				'fallback_flag' => 0
			]
		);
		$c->importLegacy([$template], [$row, $fr]);
		$c->importLegacy([$template], [$row, $fr]);
		self::assertSame(2, $this->writes);
		self::assertSame(
			'Edited',
			(new SettingsMessageVariantRepository($c))->getForTemplate(
				'notice',
				'en'
			)->getSubject()
		);
		self::assertSame('Bonjour', $c->variants()['var_2']['subject']);
		$row['subject'] = 'Incompatible';
		$this->expectException(\LogicException::class);
		$c->importLegacy([$template], [$row, $fr]);
	}

	public function testOrphanAbortsImportBeforeAnyWrite(): void {
		try {
			$this->configuration()->importLegacy([], [['template_id' => 'orphan', 'language' => 'de']]);
			self::fail('Orphan should be rejected');
		} catch (\LogicException) {
			self::assertSame(0, $this->writes);
		}
	}

	public function testLegacyManualTemplatesAndVariantsArePreserved(): void {
		$c = $this->configuration();
		$c->importLegacy(
			[
				[
					'id' => 'tpl_2',
					'type_name' => 'manual',
					'scope_type' => 'global',
					'scope_id' => '',
					'default_transport' => 'smtp',
					'enabled' => 1,
					'label' => 'Manual'
				]
			],
			[
				[
					'template_id' => 'tpl_2',
					'id' => 'var_1',
					'language' => 'es',
					'enabled' => 1,
					'subject' => 'Hola',
					'body_text' => 'Demo',
					'body_html' => '',
					'fallback_flag' => 1
				]
			]
		);
		$t = new SettingsMessageTemplateRepository($c);
		$v = new SettingsMessageVariantRepository($c);
		self::assertSame('smtp', $t->getByType('manual')->getDefaultTransport());
		self::assertSame('Hola', (new MessageRenderer($t, $v))->render('manual', 'fr')->getSubject());
		$t->delete('tpl_2');
		self::assertNull($v->getById('var_1'));
	}


	public function testHtmlEscapesValuesAndDoesNotInterpretInjectedTokens(): void {
		$c = $this->configuration();
		$v = new SettingsMessageVariantRepository($c);
		$v->save(new MessageVariant('fr', 'notice', 'fr', 'Test', '{{value}}', '<p>{{value}}</p>'));
		$message = (new MessageRenderer(new SettingsMessageTemplateRepository($c), $v))->render(
			'notice',
			'fr',
			['value' => '<b>{{other}}</b>', 'other' => 'secret']
		);
		self::assertSame('<b>{{other}}</b>', $message->getBodyText());
		self::assertSame('<p>&lt;b&gt;{{other}}&lt;/b&gt;</p>', $message->getBodyHtml());
	}

	public function testExportRequiresAuthorizedCompleteSelectionAndKnownFields(): void {
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstanceByInterfaceName')->willReturn(new \Base3\Vizion\Export\JsonReportExporter());
		$request = $this->createStub(\Base3\CoreFoundation\Api\IRequest::class);
		$request->method('server')->willReturn('POST');
		$data = [
			'mode' => 'export',
			'format' => 'json',
			'scope' => 'selected',
			'fields' => [
				'id',
				'placeholders'
			],
			'ids' => [
				'notice',
				'manual'
			],
			'search' => 'not-in-either-row'
		];
		$request->method('getJsonBody')->willReturn(
			$data,
			array_replace($data, ['ids'=>['notice','unknown']]),
			array_replace($data, ['fields'=>['secret']]),
			array_replace($data, ['scope' => 'filtered', 'search' => 'Manual'])
		);
		$auth = $this->createStub(\Base3\CoreFoundation\Authorization\Api\IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$allow = \Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision::allow();
		$auth->method('decide')->willReturn(
			$allow,
			$allow,
			$allow,
			$allow,
			\Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision::deny()
		);
		$repository = new SettingsMessageTemplateRepository($this->configuration());
		$repository->save(new MessageTemplate('manual', 'manual', 'Manual'));
		$writes = $this->writes;
		$display = new \Base3\MessageHub\Display\MessageTemplateAdminDisplay(
			$map,
			$request,
			$this->createStub(\Base3\CoreFoundation\Api\IMvcView::class),
			$this->createStub(\Base3\CoreFoundation\Api\IAssetResolver::class),
			$this->createStub(\Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService::class),
			$repository,
			$this->createStub(\Base3\MessagingFoundation\Api\IMessageIdGenerator::class),
			$this->createStub(\Base3\MessagingFoundation\Api\IMessageTransportRegistry::class),
			$auth
		);
		$result = json_decode($display->getOutput('json'), true);
		self::assertTrue($result['ok']);
		$rows = json_decode($result['content'], true)['rows'];
		self::assertSame(['id','placeholders'], array_keys($rows[0]));
		self::assertSame(['manual', 'notice'], array_column($rows, 'id'));
		self::assertSame([['name' => 'value', 'description' => 'Value']], $rows[1]['placeholders']);
		self::assertSame($writes, $this->writes);
		self::assertFalse(json_decode($display->getOutput('json'), true)['ok']);
		self::assertFalse(json_decode($display->getOutput('json'), true)['ok']);
		$filtered = json_decode($display->getOutput('json'), true);
		self::assertTrue($filtered['ok']);
		self::assertSame(['manual'], array_column(json_decode($filtered['content'], true)['rows'], 'id'));
		self::assertSame('', $display->getOutput('json'));
		http_response_code(200);
	}

	public function testTransportActivationAndTemplatePolicyReachTheAccount(): void {
		$configuration = $this->configuration();
		$templates = new SettingsMessageTemplateRepository($configuration);
		$request = $this->createStub(\Base3\CoreFoundation\Api\IRequest::class);
		$view = $this->createStub(\Base3\CoreFoundation\Api\IMvcView::class);
		$assets = $this->createStub(\Base3\CoreFoundation\Api\IAssetResolver::class);
		$links = $this->createStub(\Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService::class);
		$auth = $this->createStub(\Base3\CoreFoundation\Authorization\Api\IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$auth->method('decide')->willReturn(\Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision::allow());
		$user = \Base3\CoreFoundation\Usermanager\User::fromArray(
			[
				'id' => 42,
				'userid' => 'alice',
				'email' => 'alice@example.org'
			]
		);
		$users = $this->createStub(\Base3\CoreFoundation\Usermanager\Api\IUsermanager::class);
		$users->method('getUser')->willReturn($user);
		$map = $this->createStub(IClassMap::class);
		$resolver = $this->createStub(\Base3\CoreFoundation\ConfigValue\Api\IConfigValueResolver::class);
		$logger = $this->createStub(\Base3\CoreFoundation\Logger\Api\ILogger::class);
		$registry = new \Base3\MessageHub\Service\MessageTransportRegistry($map, $this->store);
		$prefs = new \Base3\MessageHub\Service\NotificationPreferences(
			$users,
			$auth,
			$this->store,
			$templates,
			$registry
		);
		$inbox = new \Base3\MessageHub\Repository\DatabaseMessageInbox(
			$this->createStub(\Base3\CoreFoundation\Database\Api\IDatabase::class),
			$prefs
		);
		$map->method('getInstancesByInterface')->willReturn(
			[
				new \Base3\MessageHub\Transport\SmtpMessageTransport($resolver, $logger),
				new \Base3\MessageHub\Transport\InAppMessageTransport(
					$resolver,
					$logger,
					$this->createStub(\Base3\CoreFoundation\Translation\Api\ITranslation::class),
					$inbox
				)
			]
		);
		$admin = new \Base3\MessageHub\Display\MessageTransportAdminDisplay(
			$request,
			$view,
			$assets,
			$links,
			$registry,
			$this->store,
			$auth
		);
		$editor = new \Base3\MessageHub\Display\MessageTemplateAdminDisplay(
			$map,
			$request,
			$view,
			$assets,
			$links,
			$templates,
			new \Base3\MessageHub\Service\MessageIdGenerator(),
			$registry,
			$auth
		);
		$request->method('getJsonBody')->willReturn(
			['mode' => 'set-enabled', 'name' => 'inapp', 'enabled' => true],
			['mode' => 'set-enabled', 'name' => 'smtp', 'enabled' => true],
			[
				'mode' => 'save',
				'id' => 'notice',
				'label' => 'Notice',
				'description' => 'Demo',
				'enabled' => '1',
				'default_transport' => 'smtp',
				'allowed_transports' => [
					'smtp',
					'inapp'
				],
				'default_transports' => ['inapp']
			],
			['mode' => 'page'],
			['mode' => 'set-enabled', 'name' => 'smtp', 'enabled' => false]
		);
		self::assertSame([], $prefs->rows()[0]['channels']);
		foreach ([$admin, $admin, $editor] as $display) {
			$response = json_decode($display->getOutput('json'), true);
			self::assertTrue($response['ok'], $response['error'] ?? '');
		}
		$row = json_decode($editor->getOutput('json'), true)['data'][0];
		self::assertSame('smtp', $row['default_transport']);
		self::assertSame(['inapp'], $row['default_transports']);
		self::assertSame(['smtp','inapp'], $prefs->rows()[0]['channels']);
		self::assertSame(['inapp'], $prefs->rows()[0]['selected']);
		$prefs->save('notice', ['smtp','inapp']);
		self::assertSame(['smtp','inapp'], $prefs->rows()[0]['selected']);
		self::assertTrue(json_decode($admin->getOutput('json'), true)['ok']);
		self::assertSame(['inapp'], $prefs->rows()[0]['channels']);
		$prefs->save('notice', null);
		self::assertSame(['inapp'], $prefs->rows()[0]['selected']);
	}
}
