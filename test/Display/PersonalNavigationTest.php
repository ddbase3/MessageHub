<?php declare(strict_types=1);

namespace Base3\MessageHub\Test\Display;

use Base3\Base3Backend\Authorization\AudienceCatalog;
use Base3\Base3Backend\Translation\ModuleTranslation;
use Base3\ClientStack\Display\SettingsDisplay;
use Base3\ClientStack\Display\TabControlDisplay;
use Base3\Core\PluginClassMap;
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
use Base3\CoreFoundation\Language\Api\ILanguage;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\Repository\DatabaseMessageInbox;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use PHPUnit\Framework\TestCase;

final class PersonalNavigationTest extends TestCase {

	public function testFeatureDiscoveryNavigationAndRevocation(): void {
		$container = $this->createStub(IContainer::class);
		$map = new class($container) extends PluginClassMap {
			// Run the actual scanner in memory without touching the host's caches.
			public function __construct(IContainer $container) {
				$this->container = $container;
				$this->ctorCache = [];
				$this->map = [];
				$classes = [];
				$this->scanClasses($classes, dirname(__DIR__, 3), 'MessageHub', 'src', 'Base3\\MessageHub');
				$this->fillClassMap('MessageHub', $classes);
				$this->fillClassMap('ClientStack', [['class'=>TabControlDisplay::class, 'interfaces'=>class_implements(TabControlDisplay::class)]]);
			}
			public function generate($regenerate = false): void {}
		};
		$language = $this->createStub(ILanguage::class);
		$language->method('getLanguage')->willReturn('de');
		$modules = $this->createStub(IModuleRegistry::class);
		$modules->method('getModuleNames')->willReturn(['MessageHub']);
		$modules->method('getModulePath')->willReturn(dirname(__DIR__, 2));
		$translation = new ModuleTranslation($language, $modules);
		$user = $this->createStub(IUsermanager::class);
		$user->method('getUser')->willReturn(User::fromArray(['userid'=>'alice', 'id'=>42]));
		$grants = ['messengersettingstab', 'mynotificationssettingstab'];
		$auth = $this->createStub(IAuthorizationService::class);
		$auth->method('getDefaultAuthority')->willReturn('test-authority');
		$auth->method('decide')->willReturnCallback(static function ($request) use (&$grants) {
			return in_array($request->permission->permission, $grants, true)
				? AuthorizationDecision::allow() : AuthorizationDecision::deny();
		});
		$store = $this->createStub(ISettingsStore::class);
		$preferences = new NotificationPreferences($user, $auth, $store,
			$this->createStub(IMessageTemplateRepository::class), $this->createStub(IMessageTransportRegistry::class));
		$request = $this->createStub(IRequest::class);
		$entry = null;
		$request->method('get')->willReturnCallback(static function ($key) use (&$entry) {
			return $key === 'base3_settings_entry' ? $entry : null;
		});
		$links = $this->createStub(ILinkTargetService::class);
		$links->method('getLink')->willReturnCallback(static fn($target, $params = []) => '?' . http_build_query($target + $params));
		$view = $this->createStub(IMvcView::class);
		$vars = [];
		$view->method('assign')->willReturnCallback(static function ($key, $value) use (&$vars) { $vars[$key] = $value; });
		$bricks = parse_ini_file(dirname(__DIR__, 2) . '/lang/Display/de.ini', true, INI_SCANNER_RAW);
		$view->method('getBricks')->willReturnCallback(static fn($section) => $bricks[$section] ?? []);
		$view->method('loadTemplate')->willReturnCallback(static function () use (&$vars) {
			return $vars['translations']['title'] ?? 'navigation';
		});
		$services = [IClassMap::class=>$map, ITranslation::class=>$translation, IAuthorizationService::class=>$auth,
			IRequest::class=>$request, IMvcView::class=>$view, ILinkTargetService::class=>$links,
			ISession::class=>$this->createStub(ISession::class), IAssetResolver::class=>$this->createStub(IAssetResolver::class),
			NotificationPreferences::class=>$preferences, DatabaseMessageInbox::class=>new DatabaseMessageInbox($this->createStub(IDatabase::class), $preferences)];
		$container->method('has')->willReturnCallback(static fn($key) => isset($services[$key]));
		$container->method('get')->willReturnCallback(static fn($key) => $services[$key]);
		$catalog = new AudienceCatalog($store, $map, new UserCriterionEvaluator($map));
		$features = $catalog->getFeatures();
		foreach ($grants as $name) {
			self::assertSame($name, $features[$name]->getPermissions()[0]->permission);
		}
		$settings = new SettingsDisplay($map, $user, $translation, $request, $links);
		$settings->getOutput();
		self::assertSame('Nachrichten', $vars['tabs'][0]['label']);
		self::assertSame(['Messenger','Meine Benachrichtigungen'], array_column($vars['tabs'][0]['displays'], 'label'));
		$entry = 'messengersettingstab';
		self::assertSame('Messenger', $settings->getOutput());
		$grants = ['mynotificationssettingstab'];
		self::assertSame('', $settings->getOutput());
		self::assertSame(403, http_response_code());
		self::assertSame('', $map->getInstanceByInterfaceName(IDisplay::class, 'messengerdisplay')->getOutput('json'));
		http_response_code(200);
		$entry = 'mynotificationssettingstab';
		self::assertSame('Meine Benachrichtigungen', $settings->getOutput());
	}
}
