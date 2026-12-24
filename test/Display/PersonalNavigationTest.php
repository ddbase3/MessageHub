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

namespace Base3\MessageHub\Test\Display;

use Base3\Core\Usermanager\AudienceCatalog;
use Base3\ClientStack\Service\AudienceEditor;
use Base3\ClientStack\Display\AuthorizationAudienceUserSearchDisplay;
use Base3\ClientStack\Display\SettingsDisplay;
use Base3\ClientStack\Display\TabControlDisplay;
use Base3\Core\PluginClassMap;
use Base3\Core\Worker\Policy\Timing\DailyWindowJobPolicy;
use Base3\Core\Worker\Policy\Timing\WeeklyJobPolicy;
use Base3\Core\Worker\Policy\Timing\MonthlyJobPolicy;
use Base3\Core\Worker\Policy\Timing\YearlyJobPolicy;
use Base3\MessageHubDemo\Message\DemoReportMailing;
use Base3\Core\Usermanager\UserCriterionEvaluator;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Service\MailingConfiguration;
use Base3\MessageHub\Service\MailingRecipients;
use Base3\MessageHub\Service\MailingService;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\UiFoundation\Api\IAudienceEditor;
use Base3\UiFoundation\Api\IAudienceEditorView;
use Base3\UiFoundation\Api\IAuthorizationAudienceAdministrationService;
use PHPUnit\Framework\TestCase;

final class PersonalNavigationTest extends TestCase {

	public function testFeatureDiscoveryNavigationAndRevocation(): void {
		if (!defined('DIR_TMP')) define('DIR_TMP', sys_get_temp_dir() . DIRECTORY_SEPARATOR);
		$container = $this->createStub(IContainer::class);
		$map = new PersonalNavigationClassMapFixture($container);
		$modules = $this->createStub(IModuleRegistry::class);
		$modules->method('getModuleNames')->willReturn(
			[
				'Base3Framework',
				'MessageHub',
				'MessageHubDemo',
				'ClientStack',
				'Core',
				'CoreFoundation'
			]
		);
		$modules->method('getModulePath')->willReturnCallback(
			static fn(string $name): string =>
			$name === 'Base3Framework' ? dirname(__DIR__, 4) : dirname(__DIR__, 3) . '/' . $name
		);
		// Use the actual language fixtures without requiring a standalone backend in ILIAS.
		$translation = $this->createStub(ITranslation::class);
		$translation->method('translate')->willReturnCallback(
			static function(
				string $set,
				string $section,
				string $key,
				string $fallback = '',
				array $replacements = []
			) use ($modules): string {
			$value = $fallback !== '' ? $fallback : $key;
			foreach ($modules->getModuleNames() as $name) {
				$path = $modules->getModulePath($name) . '/lang/' . $set . '/de.ini';
				if (is_file($path)) {
					$catalog = parse_ini_file($path, true, INI_SCANNER_RAW);
					$value = $catalog[$section][$key] ?? $value;
				}
			}
			return strtr($value, $replacements);
		}
		);
		$user = $this->createStub(IUsermanager::class);
		$user->method('getAllRoles')->willReturn([]);
		$user->method('getUser')->willReturn(User::fromArray(['userid'=>'alice', 'id'=>42]));
		$directoryCalls = 0;
		$user->method('searchUsers')->willReturnCallback(
			static function (
				$query,
				$limit,
				$offset
			) use (&$directoryCalls) {
			$directoryCalls++;
			self::assertSame(['alice', 3, 0], [$query, $limit, $offset]);
			return [User::fromArray(['userid'=>'alice', 'name'=>'Alice', 'id'=>42])];
		}
		);
		$grants = ['messengersettingstab', 'mynotificationssettingstab', 'messagemailingadminsettingstab'];
		$auth = $this->createStub(IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$auth->method('decide')->willReturnCallback(
			static function ($request) use (&$grants) {
			return in_array($request->permission->permission, $grants, true)
				? AuthorizationDecision::allow() : AuthorizationDecision::deny();
		}
		);
		$store = $this->createStub(ISettingsStore::class);
		$policySelection = ['policy'=>'dailywindowjobpolicy','data'=>['from'=>'10:00','to'=>'12:00']];
		$store->method('get')->willReturnCallback(
			static function (
				string $group,
				string $name,
				array $default = []
			) use (&$policySelection): array {
			if ($group === AudienceCatalog::DEFAULT_SETTINGS_GROUP && $name === 'authorization_groups') {
				return ['groups'=>['demo_group'=>['description'=>'Demo','criteria'=>[]]]];
			}
			if ($group === MailingConfiguration::GROUP && $name === 'demoreportmailing') {
				return [
					'enabled'=>true,
					'audience'=>['group'=>'demo_group'],
					'policy'=>$policySelection
				];
			}
			return $default;
		}
		);
		$preferences = new NotificationPreferences(
			$user,
			$auth,
			$store,
			$this->createStub(IMessageTemplateRepository::class),
			$this->createStub(IMessageTransportRegistry::class)
		);
		$request = $this->createStub(IRequest::class);
		$entry = null;
		$request->method('get')->willReturnCallback(
			static function ($key) use (&$entry) {
			return $key === 'base3_settings_entry' ? $entry : null;
		}
		);
		$method = 'GET';
		$post = [];
		$body = [];
		$request->method('server')->willReturnCallback(
			static function ($key, $default = null) use (&$method) {
			return $key === 'REQUEST_METHOD' ? $method : $default;
		}
		);
		$request->method('post')->willReturnCallback(
			static function ($key, $default = null) use (&$post) {
			return $post[$key] ?? $default;
		}
		);
		$request->method('allGet')->willReturn([]);
		$request->method('getJsonBody')->willReturnCallback(static function () use (&$body) { return $body; });
		$links = $this->createStub(ILinkTargetService::class);
		$links->method('getLink')->willReturnCallback(
			static fn(
				$target,
				$params = []
			) => '?' . http_build_query($target + $params)
		);
		$view = $this->createStub(IMvcView::class);
		$vars = [];
		$view->method('assign')->willReturnCallback(
			static function (
				$key,
				$value
			) use (&$vars) { $vars[$key] = $value; }
		);
		$bricks = parse_ini_file(dirname(__DIR__, 2) . '/lang/Display/de.ini', true);
		self::assertIsArray($bricks);
		$view->method('getBricks')->willReturnCallback(static fn($section) => $bricks[$section] ?? []);
		$view->method('loadTemplate')->willReturnCallback(
			static function () use (&$vars) {
			return $vars['translations']['title'] ?? 'navigation';
		}
		);
		$sessionValues = [];
		$session = $this->createStub(ISession::class);
		$started = true;
		$session->method('started')->willReturnCallback(static function () use (&$started): bool { return $started; });
		$session->method('get')->willReturnCallback(
			static function (
				$key,
				$default = null
			) use (&$sessionValues) {
			return $sessionValues[$key] ?? $default;
		}
		);
		$session->method('set')->willReturnCallback(
			static function (
				$key,
				$value
			) use (&$sessionValues) { $sessionValues[$key] = $value; }
		);
		$evaluator = new UserCriterionEvaluator($map);
		$catalog = new AudienceCatalog($store, $map, $evaluator);
		$editor = new AudienceEditor($map, $evaluator, $user);
		$editorView = $this->createStub(IAudienceEditorView::class);
		$editorView->method('assets')->willReturn('<link rel="stylesheet" href="audience.css">');
		$mailings = new MailingConfiguration($map, $store, new FixedSettingsDefinitionAvailability(), $catalog);
		$recipients = new MailingRecipients($user, $catalog, $preferences);
		$mailingService = new MailingService(
			$this->createStub(IMessageRenderer::class),
			$this->createStub(IMessageService::class),
			$auth,
			$recipients
		);
		$administration = $this->createMock(IAuthorizationAudienceAdministrationService::class);
		$administration->expects(self::never())->method('assertCanAdminister');
		$services = [
			IClassMap::class=>$map,
			ITranslation::class=>$translation,
			IAuthorizationService::class=>$auth,
			IRequest::class=>$request,
			IMvcView::class=>$view,
			ILinkTargetService::class=>$links,
			ISession::class=>$session,
			IAssetResolver::class=>$this->createStub(IAssetResolver::class),
			IAudienceCatalog::class=>$catalog,
			IAudienceEditor::class=>$editor,
			IAudienceEditorView::class=>$editorView,
			IModuleRegistry::class=>$modules,
			IStateStore::class=>$this->createStub(IStateStore::class),
			MailingConfiguration::class=>$mailings,
			MailingRecipients::class=>$recipients,
			MailingService::class=>$mailingService,
			IUsermanager::class=>$user,
			IAuthorizationAudienceAdministrationService::class=>$administration,
			NotificationPreferences::class=>$preferences,
			DatabaseMessageInbox::class=>new DatabaseMessageInbox(
				$this->createStub(IDatabase::class),
				$preferences
			)
		];
		$container->method('has')->willReturnCallback(static fn($key) => isset($services[$key]));
		$resolved = [];
		$container->method('get')->willReturnCallback(
			static function ($key) use ($services, &$resolved) {
			$resolved[$key] = true;
			return $services[$key];
		}
		);
		$features = $catalog->getFeatures();
		foreach ($grants as $name) {
			self::assertSame($name, $features[$name]->getPermissions()[0]->permission);
		}
		$settings = new SettingsDisplay($map, $user, $translation, $request, $links);
		$settings->getOutput();
		self::assertSame('Nachrichten', $vars['tabs'][0]['label']);
		self::assertSame(
			[
				'Messenger',
				'Meine Benachrichtigungen',
				'Mailings'
			],
			array_column(
				$vars['tabs'][0]['displays'],
				'label'
			)
		);
		$entry = 'messengersettingstab';
		self::assertSame('Messenger', $settings->getOutput());
		$entry = 'messagemailingadminsettingstab';
		http_response_code(200);
		self::assertSame('Mailings', $settings->getOutput());
		self::assertSame(200, http_response_code());
		self::assertSame('<link rel="stylesheet" href="audience.css">', $vars['editor_assets']);
		foreach ([IAudienceCatalog::class, IAudienceEditor::class, IAudienceEditorView::class] as $dependency) {
			self::assertArrayHasKey($dependency, $resolved);
		}
		$token = $sessionValues['messagehub.mailings.csrf'];
		self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $token);
		$display = $map->getInstanceByInterfaceName(IDisplay::class, 'messagemailingadmindisplay');
		$list = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertTrue($list['ok']);
		self::assertSame([], $list['data']);
		self::assertSame(200, http_response_code());
		$map->addDemo();
		$list = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertTrue($list['ok']);
		self::assertCount(1, $list['data']);
		self::assertSame('demoreportmailing', $list['data'][0]['id']);
		self::assertSame('MessageHubDemo', $list['data'][0]['plugin']);
		self::assertSame(1, $list['data'][0]['enabled']);
		self::assertSame(['Gruppe: demo_group'], $list['data'][0]['audience']);
		self::assertSame('Tägliches Zeitfenster', $list['data'][0]['policy_label']);
		self::assertSame('Anfang: 10:00; Ende: 12:00', $list['data'][0]['policy_data_text']);
		$policySelection = ['policy'=>'weeklyjobpolicy','data'=>['weekdays'=>[1,5], 'time'=>'10:00']];
		$list = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Wöchentlich', $list['data'][0]['policy_label']);
		self::assertSame('Wochentage: Montag, Freitag; Uhrzeit: 10:00', $list['data'][0]['policy_data_text']);
		$policySelection = [
			'policy'=>'monthlyjobpolicy',
			'data'=>[
				'months'=>[
					1,
					4,
					7,
					10
				],
				'day'=>1,
				'time'=>'10:00'
			]
		];
		$list = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Monatlich', $list['data'][0]['policy_label']);
		self::assertSame(
			'Monate: Januar, April, Juli, Oktober; Tag im Monat: 1; Uhrzeit: 10:00',
			$list['data'][0]['policy_data_text']
		);
		$policySelection = ['policy'=>'yearlyjobpolicy','data'=>['month'=>2, 'day'=>29, 'time'=>'10:00']];
		$list = json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Jährlich', $list['data'][0]['policy_label']);
		self::assertSame(
			'Monat: Februar; Tag im Monat: 29; Uhrzeit: 10:00',
			$list['data'][0]['policy_data_text']
		);

		self::assertArrayNotHasKey('templates', $vars);
		self::assertArrayNotHasKey('variants', $vars);
		$started = false;
		self::assertSame('', $display->getOutput());
		self::assertSame(403, http_response_code());
		$started = true;
		http_response_code(200);
		$method = 'POST';
		$body = ['mode'=>'save', 'csrf'=>'wrong'];
		self::assertSame(
			['ok'=>false],
			json_decode(
				$display->getOutput('json'),
				true,
				512,
				JSON_THROW_ON_ERROR
			)
		);
		self::assertSame(403, http_response_code());
		$search = $map->getInstanceByInterfaceName(IDisplay::class, 'authorizationaudienceusersearchdisplay');
		$post = [
			'scope'=>'mailingaudienceusersearchscope',
			'csrf'=>$token,
			'action'=>'search',
			'query'=>'alice',
			'limit'=>2,
			'offset'=>0
		];
		http_response_code(200);
		self::assertSame(
			['items'=>[['value'=>'42','label'=>'Alice (alice) [ID 42]']], 'hasMore'=>false],
			json_decode($search->getOutput('json'), true, 512, JSON_THROW_ON_ERROR)
		);
		self::assertSame(200, http_response_code());
		self::assertSame(1, $directoryCalls);
		$post['csrf'] = 'wrong';
		$search->getOutput('json');
		self::assertSame(403, http_response_code());
		self::assertSame(1, $directoryCalls);
		$post['csrf'] = $token;
		$grants = ['mynotificationssettingstab'];
		http_response_code(200);
		self::assertSame('', $settings->getOutput());
		self::assertSame(403, http_response_code());
		http_response_code(200);
		self::assertSame('', $display->getOutput('html'));
		self::assertSame(403, http_response_code());
		http_response_code(200);
		$method = 'GET';
		self::assertSame('', $display->getOutput('json'));
		self::assertSame(403, http_response_code());
		http_response_code(200);
		$method = 'POST';
		$search->getOutput('json');
		self::assertSame(403, http_response_code());
		self::assertSame(1, $directoryCalls);
		$entry = 'messengersettingstab';
		self::assertSame('', $settings->getOutput());
		self::assertSame(403, http_response_code());
		self::assertSame(
			'',
			$map->getInstanceByInterfaceName(
				IDisplay::class,
				'messengerdisplay'
			)->getOutput('json')
		);
		http_response_code(200);
		$entry = 'mynotificationssettingstab';
		self::assertSame('Meine Benachrichtigungen', $settings->getOutput());
	}
}
