<?php declare(strict_types=1);

namespace Base3\MessageHub\Test\Display;

use Base3\Core\PluginClassMap;
use Base3\CoreFoundation\Api\IContainer;
use Base3\ClientStack\Display\TabControlDisplay;
use Base3\ClientStack\Display\AuthorizationAudienceUserSearchDisplay;
use Base3\MessageHubDemo\Message\DemoReportMailing;
use Base3\Core\Worker\Policy\Timing\DailyWindowJobPolicy;
use Base3\Core\Worker\Policy\Timing\WeeklyJobPolicy;
use Base3\Core\Worker\Policy\Timing\MonthlyJobPolicy;
use Base3\Core\Worker\Policy\Timing\YearlyJobPolicy;

final class PersonalNavigationClassMapFixture extends PluginClassMap {

	// Run the actual scanner in memory without touching the host's caches.
	public function __construct(IContainer $container) {
		parent::__construct($container);
		$this->ctorCache = [];
		$this->map = [];
		$classes = [];
		$this->scanClasses($classes, dirname(__DIR__, 3), 'MessageHub', 'src', 'Base3\\MessageHub');
		$this->fillClassMap('MessageHub', $classes);
		$this->fillClassMap('ClientStack', [
			['class'=>TabControlDisplay::class, 'interfaces'=>class_implements(TabControlDisplay::class)],
			['class'=>AuthorizationAudienceUserSearchDisplay::class, 'interfaces'=>class_implements(AuthorizationAudienceUserSearchDisplay::class)]
		]);
	}
	public function addDemo(): void {
		$this->fillClassMap('MessageHubDemo', [['class'=>DemoReportMailing::class, 'interfaces'=>class_implements(DemoReportMailing::class)]]);
		$this->fillClassMap('Core', array_map(static fn(string $class) => ['class'=>$class,'interfaces'=>class_implements($class)],
			[DailyWindowJobPolicy::class, WeeklyJobPolicy::class, MonthlyJobPolicy::class, YearlyJobPolicy::class]));
	}
	public function generate($regenerate = false): void {}
}
